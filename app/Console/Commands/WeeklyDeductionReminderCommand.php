<?php

namespace App\Console\Commands;

use App\Constants\PushNotificationType;
use App\Models\Order;
use App\Services\PushDispatchService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class WeeklyDeductionReminderCommand extends Command
{
    protected $signature = 'push:weekly-deduction-reminders';
    protected $description = 'Send Monday morning reminders for active weekly budget plans';

    public function handle(PushDispatchService $pushService): int
    {
        $plans = Order::with('user')
            ->whereHas('user')
            ->whereIn('payment_type', ['daily', 'weekly'])
            ->where('remaining_amount', '>', 0)
            ->where('payment_status', '!=', 'paid')
            ->get();

        $sent = 0;
        $skipped = 0;

        foreach ($plans as $plan) {
            if (!$plan->user || $plan->payment_status === 'paid' || (float) $plan->remaining_amount <= 0) {
                $skipped++;
                continue;
            }

            $installments = max(1, (int) ($plan->installment_count ?: 4));
            $baseAmount = (float) ($plan->custom_amount ?? 0) > 0
                ? (float) $plan->custom_amount
                : round((float) $plan->total_amount / ($plan->payment_type === 'daily' ? 30 : $installments), 2);
            $amount = number_format(min($baseAmount, (float) $plan->remaining_amount), 2);
            $orderNumber = (string) ($plan->order_number ?: $plan->id);
            $isDailyPlan = $plan->payment_type === 'daily';
            $title = $isDailyPlan ? 'Your Daily Food Plan Reminder' : "Monday's Deduction Reminder";
            $body = $isDailyPlan
                ? 'Remember to stay consistent with your daily food plan. Keep your Food-Bank Wallet funded and your food budget on track with ChopEasy.'
                : "Good morning! Your weekly budget plan deduction of ₦{$amount} for order #{$orderNumber} is due this week. Please make sure your wallet has enough funds.";

            $payload = [
                'title' => $title,
                'type' => PushNotificationType::DEDUCTION_REMINDER,
                'category' => 'incomplete_planner',
                'body' => $body,
                'amount' => "₦{$amount}",
                'plan_name' => $orderNumber,
                'plan_id' => $plan->id,
                'order_id' => $plan->id,
                'reminder_week' => now('Africa/Lagos')->startOfWeek()->toDateString(),
            ];

            try {
                if ($pushService->dispatch($plan->user->id, PushNotificationType::DEDUCTION_REMINDER, $payload)) {
                    $sent++;
                } else {
                    $skipped++;
                }
            } catch (\Throwable $e) {
                $skipped++;
                Log::error('Failed to send weekly deduction reminder', [
                    'user_id' => $plan->user->id,
                    'order_id' => $plan->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Weekly deduction reminders complete: {$sent} queued, {$skipped} skipped.");
        return self::SUCCESS;
    }
}
