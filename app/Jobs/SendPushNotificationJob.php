<?php

namespace App\Jobs;

use App\Constants\PushNotificationType;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\PushNotificationFallback;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class SendPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The backoff intervals between retries (seconds).
     * 5-minute intervals for each retry.
     */
    public array $backoff = [300, 300, 300];

    /** Stable notification ID keeps queue retries from creating duplicate rows. */
    public string $notificationId;

    public function __construct(
        public int $userId,
        public string $type,
        public array $payload
    ) {
        $this->notificationId = (string) Str::uuid();
    }

    /**
     * Execute the job: send push notification to all active subscriptions for the user.
     */
    public function handle(): void
    {
        // 0. For deduction reminders, check if the plan is still active before sending (Requirement 5.4)
        if ($this->type === PushNotificationType::DEDUCTION_REMINDER && isset($this->payload['plan_id'])) {
            $plan = Order::find($this->payload['plan_id']);

            if (!$plan || $plan->payment_status === 'paid' || (float) $plan->remaining_amount <= 0) {
                Log::info('Deduction reminder suppressed: plan is no longer active', [
                    'user_id' => $this->userId,
                    'plan_id' => $this->payload['plan_id'],
                    'payment_status' => $plan?->payment_status,
                    'remaining_amount' => $plan?->remaining_amount,
                ]);
                return;
            }
        }

        // Persist every push so it appears in the user's in-app notification
        // history even when delivery succeeds on a device/browser.
        $this->storeAsDatabaseNotification();

        // 1. Fetch all active (non-expired) subscriptions for the user
        $subscriptions = PushSubscription::where('user_id', $this->userId)
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->get();

        // 2. With no push subscriptions, the persisted in-app notification is
        //    still available in notification history.
        if ($subscriptions->isEmpty()) {
            return;
        }

        // 3. Split subscriptions into native (Expo) and web-push channels.
        //    Expo tokens are stored in the endpoint column and have no keys.
        $expoTokens = [];
        $webSubscriptions = [];

        foreach ($subscriptions as $pushSubscription) {
            if ($this->isExpoEndpoint($pushSubscription->endpoint)) {
                $expoTokens[] = $pushSubscription->endpoint;
            } else {
                $webSubscriptions[] = $pushSubscription;
            }
        }

        // 4. Deliver to native mobile devices via the Expo Push API.
        if (!empty($expoTokens)) {
            $expoResult = app(\App\Services\ExpoPushService::class)->send($expoTokens, $this->payload);

            // Prune tokens Expo reported as no longer registered.
            foreach ($expoResult['invalid_tokens'] as $deadToken) {
                PushSubscription::where('user_id', $this->userId)
                    ->where('endpoint', $deadToken)
                    ->delete();

                Log::info('Expo push token removed (device not registered)', [
                    'user_id' => $this->userId,
                    'endpoint' => $deadToken,
                ]);
            }
        }

        // 5. Deliver to browsers via web-push (VAPID).
        if (!empty($webSubscriptions)) {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => config('webpush.vapid_subject'),
                    'publicKey' => config('webpush.vapid_public_key'),
                    'privateKey' => config('webpush.vapid_private_key'),
                ],
            ]);

            foreach ($webSubscriptions as $pushSubscription) {
                $subscription = Subscription::create([
                    'endpoint' => $pushSubscription->endpoint,
                    'publicKey' => $pushSubscription->p256dh_key,
                    'authToken' => $pushSubscription->auth_secret,
                ]);

                $webPush->queueNotification($subscription, json_encode($this->payload));
            }

            /** @var MessageSentReport $report */
            foreach ($webPush->flush() as $report) {
                $endpoint = $report->getEndpoint();

                if ($report->isSuccess()) {
                    continue;
                } elseif ($report->getResponse() && in_array($report->getResponse()->getStatusCode(), [404, 410])) {
                    // On 404/410: subscription is expired/invalid, remove from database
                    PushSubscription::where('user_id', $this->userId)
                        ->where('endpoint', $endpoint)
                        ->delete();

                    Log::info('Push subscription removed (expired/invalid)', [
                        'user_id' => $this->userId,
                        'endpoint' => $endpoint,
                        'status_code' => $report->getResponse()->getStatusCode(),
                    ]);
                } else {
                    // On network/server error: log failure, continue to next
                    Log::warning('Push notification delivery failed', [
                        'user_id' => $this->userId,
                        'type' => $this->type,
                        'endpoint' => $endpoint,
                        'reason' => $report->getReason(),
                    ]);
                }
            }
        }

        // The in-app notification was saved before attempting push delivery.
    }

    /**
     * Whether the endpoint is an Expo push token (native mobile) rather than a
     * web-push browser endpoint URL.
     */
    private function isExpoEndpoint(string $endpoint): bool
    {
        return str_starts_with($endpoint, 'ExponentPushToken[')
            || str_starts_with($endpoint, 'ExpoPushToken[');
    }

    /**
     * Handle a job failure after all retries are exhausted.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('SendPushNotificationJob failed permanently', [
            'user_id' => $this->userId,
            'type' => $this->type,
            'exception' => $exception->getMessage(),
        ]);

        $this->storeAsDatabaseNotification();
    }

    /**
     * Store the notification as an unread database notification.
     */
    private function storeAsDatabaseNotification(): void
    {
        $user = User::find($this->userId);

        if (!$user) {
            Log::warning('Cannot store fallback notification: user not found', [
                'user_id' => $this->userId,
            ]);
            return;
        }

        $user->notifications()->firstOrCreate(
            ['id' => $this->notificationId],
            [
                'type' => PushNotificationFallback::class,
                'data' => (new PushNotificationFallback($this->type, $this->payload))->toArray($user),
                'read_at' => null,
            ]
        );

        Log::info('Push notification stored as database fallback', [
            'user_id' => $this->userId,
            'type' => $this->type,
        ]);
    }
}
