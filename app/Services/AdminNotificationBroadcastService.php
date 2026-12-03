<?php

namespace App\Services;

use App\Jobs\SendPushNotificationJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;

class AdminNotificationBroadcastService
{
    public const AUDIENCES = ['customer', 'vendor', 'agent'];

    public function send(string $audience, string $title, string $message, string $category = 'all'): int
    {
        abort_unless(in_array($audience, self::AUDIENCES, true), 422, 'Unsupported notification audience.');

        $users = User::query()->where('user_type', $audience)->where('is_active', true);

        if ($audience === 'customer') {
            match ($category) {
                'new' => $users->where('created_at', '>=', now()->subDays(30)),
                'inactive' => $users->whereDoesntHave('orders', function ($orders) {
                    // A customer has purchased once any amount has been paid,
                    // including the first installment of a running plan.
                    $orders->where('payment_status', 'paid')
                        ->orWhere('amount_paid', '>', 0);
                }),
                // An active installment plan with a wallet balance below its
                // next scheduled deduction is an incomplete budget plan.
                'incomplete_planner' => $users->whereExists(function ($query) {
                    $query->select(DB::raw(1))->from('orders')
                        ->whereColumn('orders.user_id', 'users.id')
                        ->whereIn('orders.payment_type', ['daily', 'weekly', 'monthly'])
                        ->where('orders.remaining_amount', '>', 0)
                        ->whereRaw("users.main_wallet < LEAST(CASE\n                            WHEN orders.custom_amount > 0 THEN orders.custom_amount\n                            WHEN orders.payment_type = 'daily' THEN ROUND(orders.total_amount / 30, 2)\n                            WHEN orders.payment_type = 'weekly' THEN ROUND(orders.total_amount / GREATEST(COALESCE(NULLIF(orders.installment_count, 0), 4), 1), 2)\n                            WHEN orders.payment_type = 'monthly' THEN ROUND(orders.total_amount / GREATEST(COALESCE(NULLIF(orders.installment_count, 0), 2), 1), 2)\n                            ELSE 0\n                        END, orders.remaining_amount)");
                }),
                'all' => null,
                default => abort(422, 'Unsupported customer category.'),
            };
        } elseif ($audience === 'vendor') {
            match ($category) {
                'new' => $users->where('created_at', '>=', now()->subDays(30)),
                'unfulfilled_orders' => $users->whereExists(function ($query) {
                    $query->select(DB::raw(1))->from('vendor_orders')
                        ->join('order_items', 'order_items.id', '=', 'vendor_orders.order_item_id')
                        ->join('orders', 'orders.id', '=', 'order_items.order_id')
                        ->whereColumn('vendor_orders.vendor_id', 'users.id')
                        ->whereIn('orders.status', ['pending', 'ongoing', 'ready'])
                        ->where(function ($paid) {
                            $paid->where('orders.payment_status', 'paid')
                                ->orWhere(function ($installment) {
                                    $installment->where('orders.payment_status', 'installment')
                                        ->where('orders.remaining_amount', '<=', 0);
                                });
                        });
                }),
                'all' => null,
                default => abort(422, 'Unsupported vendor category.'),
            };
        } elseif ($category !== 'all') {
            abort(422, 'Unsupported agent category.');
        }

        return $this->sendToUsers($users, $audience, $title, $message, 'admin_broadcast', $category);
    }

    public function sendToUsers(Builder $users, string $audience, string $title, string $message, string $type = 'admin_broadcast', string $category = 'all'): int
    {
        $count = 0;
        $users
            ->select('id')->orderBy('id')->chunkById(500, function ($users) use ($audience, $title, $message, $type, $category, &$count) {
                foreach ($users as $user) {
                    SendPushNotificationJob::dispatch($user->id, $type, [
                        'title' => $title,
                        'body' => $message,
                        'message' => $message,
                        'type' => $type,
                        'audience' => $audience,
                        'category' => $category,
                    ]);
                    $count++;
                }
            });

        return $count;
    }
}
