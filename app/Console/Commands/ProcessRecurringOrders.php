<?php

namespace App\Console\Commands;

use App\Constants\PushNotificationType;
use App\Models\Order;
use App\Models\Transaction;
use App\Services\PushDispatchService;
use App\Services\VendorOrderPayoutNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProcessRecurringOrders extends Command
{
    protected $signature = 'orders:process-recurring';
    protected $description = 'Deduct installment payments for recurring orders';

    public function handle()
    {
        $orders = Order::with(['user', 'items'])
            ->whereHas('user')
            // Only unpaid installment plans with actual order lines can be
            // charged. A stale balance on a cancelled/paid/empty order must
            // never trigger another wallet deduction.
            ->where('payment_status', 'installment')
            ->where(function ($query) {
                $query->whereNull('status')
                    ->orWhere('status', '!=', 'cancelled');
            })
            ->whereHas('items')
            ->whereIn('payment_type', ['daily', 'weekly', 'monthly'])
            ->where('remaining_amount', '>', 0)
            // A customer can have only one active installment plan. Process
            // the oldest one and leave any duplicate legacy rows untouched
            // until an admin resolves them, rather than charging every plan.
            ->whereNotExists(function ($olderPlan) {
                $olderPlan->selectRaw('1')
                    ->from('orders as older_installment_plans')
                    ->whereColumn('older_installment_plans.user_id', 'orders.user_id')
                    ->whereColumn('older_installment_plans.id', '<', 'orders.id')
                    ->whereIn('older_installment_plans.payment_type', ['daily', 'weekly', 'monthly'])
                    ->where('older_installment_plans.payment_status', 'installment')
                    ->where('older_installment_plans.remaining_amount', '>', 0)
                    ->where(function ($query) {
                        $query->whereNull('older_installment_plans.status')
                            ->orWhere('older_installment_plans.status', '!=', 'cancelled');
                    })
                    ->whereExists(function ($items) {
                        $items->selectRaw('1')
                            ->from('order_items as older_plan_items')
                            ->whereColumn('older_plan_items.order_id', 'older_installment_plans.id');
                    });
            })
            ->where(function ($query) {
                $query->where('next_due_date', '<=', now())
                    // Older versions advanced next_due_date after a failed
                    // attempt. Pick up those unpaid plans after this fix too.
                    ->orWhereExists(function ($failed) {
                        $failed->selectRaw('1')
                            ->from('transactions as failed_deductions')
                            ->whereColumn('failed_deductions.order_id', 'orders.id')
                            ->where('failed_deductions.type', 'deduction')
                            ->where('failed_deductions.status', 'failed')
                            ->whereNotExists(function ($successful) {
                                $successful->selectRaw('1')
                                    ->from('transactions as successful_deductions')
                                    ->whereColumn('successful_deductions.order_id', 'failed_deductions.order_id')
                                    ->where('successful_deductions.type', 'deduction')
                                    ->where('successful_deductions.status', 'successful')
                                    ->whereColumn('successful_deductions.created_at', '>', 'failed_deductions.created_at');
                            });
                    });
            })
            ->get();
    
        foreach ($orders as $order) {
            $user = $order->user;
    
            if (!$user) {
                $this->error("Skipping order #{$order->id}: no user assigned.");
                continue;
            }
    
            $total = (float) $order->total_amount;
            $remaining = (float) $order->remaining_amount;
            $customAmount = (float) ($order->custom_amount ?? 0);
    
            $deduction = 0;
    
            if ($order->payment_type === 'daily') {
                $baseAmount = $customAmount > 0
                    ? $customAmount
                    : round($total / 30, 2);
    
                $deduction = min($baseAmount, $remaining);
            } elseif ($order->payment_type === 'weekly') {
                $n = max(1, (int) ($order->installment_count ?: 4));
    
                $baseAmount = $customAmount > 0
                    ? $customAmount
                    : round($total / $n, 2);
    
                $deduction = min($baseAmount, $remaining);
            } elseif ($order->payment_type === 'monthly') {
                $n = max(1, (int) ($order->installment_count ?: 2));
    
                $baseAmount = $customAmount > 0
                    ? $customAmount
                    : round($total / $n, 2);
    
                $deduction = min($baseAmount, $remaining);
            }
    
            if ($user->main_wallet >= $deduction) {
    
                DB::beginTransaction();
    
                $becameFullyPaid = false;
    
                try {
    
                    $user->main_wallet -= $deduction;
    
                    $order->amount_paid += $deduction;
                    $order->remaining_amount -= $deduction;

                    // Advance the schedule only after a successful deduction.
                    // If the wallet is short, leave the order due so the next
                    // scheduler run can retry after the user tops up.
                    $order->next_due_date = match ($order->payment_type) {
                        'daily' => now()->addDay(),
                        'weekly' => now()->addWeek(),
                        'monthly' => now()->addMonth(),
                    };
    
                    if ($order->remaining_amount <= 0) {
    
                        $becameFullyPaid = true;
                        $order->payment_status = 'paid';
                        $order->status = 'ongoing';
                        $order->next_due_date = null;
    
                        if (!$order->vendor_order_code) {
    
                            $code = 'VC-' . strtoupper(Str::random(8));
    
                            $order->vendor_order_code = $code;
    
                            foreach ($order->items as $item) {
    
                                DB::table('vendor_orders')
                                    ->where('order_item_id', $item->id)
                                    ->update([
                                        'vendor_order_code' => $code
                                    ]);
                            }
                        }
                    }
    
                    $user->save();
                    $order->save();
    
                    Transaction::create([
                        'user_id' => $user->id,
                        'order_id' => $order->id,
                        'type' => 'deduction',
                        'source_wallet' => 'main_wallet',
                        'destination_wallet' => 'main_wallet',
                        'amount' => $deduction,
                        'reference' => $order->order_number,
                        'status' => 'successful',
                        'description' => ucfirst($order->payment_type) . " installment for Order #{$order->id}",
                    ]);
    
                    DB::commit();
    
                    $this->info("Processed order #{$order->id} for user {$user->id}");
    
                    if ($becameFullyPaid) {
    
                        try {
    
                            app(VendorOrderPayoutNotifier::class)
                                ->notifyIfEligible(
                                    $order->fresh()->load('items')
                                );
    
                        } catch (\Throwable $e) {
    
                            $this->warn(
                                "Vendor payout notification failed for order #{$order->id}: "
                                . $e->getMessage()
                            );
                        }

                        // Send savings plan completion push notification to the customer
                        try {
                            $totalSaved = (float) $order->total_amount;

                            app(PushDispatchService::class)->dispatch(
                                $user->id,
                                PushNotificationType::SAVINGS_COMPLETED,
                                [
                                    'title' => 'Savings Plan Completed! 🎉',
                                    'body' => "Your savings plan '{$order->order_number}' is now complete! Total saved: ₦" . number_format($totalSaved, 2),
                                    'url' => "/savings/{$order->id}",
                                    'type' => PushNotificationType::SAVINGS_COMPLETED,
                                    'plan_name' => $order->order_number,
                                    'total_amount' => number_format($totalSaved, 2),
                                    'order_number' => $order->order_number,
                                ]
                            );
                        } catch (\Throwable $e) {
                            $this->warn(
                                "Savings completion notification failed for order #{$order->id}: "
                                . $e->getMessage()
                            );
                        }
                    }
    
                } catch (\Throwable $e) {
    
                    DB::rollBack();
    
                    $this->error(
                        "Error processing order #{$order->id}: "
                        . $e->getMessage()
                    );
                }
    
            } else {

                // Keep one failure entry for the current unpaid streak. The
                // due order is retried on the next minute without filling the
                // wallet history with duplicate failures.
                $lastSuccessfulDeduction = Transaction::where('user_id', $user->id)
                    ->where('order_id', $order->id)
                    ->where('type', 'deduction')
                    ->where('status', 'successful')
                    ->latest('created_at')
                    ->value('created_at');

                $failedAttemptsInCurrentStreak = Transaction::where('user_id', $user->id)
                    ->where('order_id', $order->id)
                    ->where('type', 'deduction')
                    ->where('status', 'failed')
                    ->when($lastSuccessfulDeduction, fn ($query) => $query->where('created_at', '>', $lastSuccessfulDeduction))
                    ->count();

                if ($failedAttemptsInCurrentStreak === 0) {
                    Transaction::create([
                        'user_id' => $user->id,
                        'order_id' => $order->id,
                        'type' => 'deduction',
                        'source_wallet' => 'main_wallet',
                        'destination_wallet' => 'main_wallet',
                        'amount' => $deduction,
                        'reference' => $order->order_number,
                        'status' => 'failed',
                        'description' => "Failed {$order->payment_type} deduction due to insufficient funds",
                    ]);
                }
    
                // Insufficient-wallet reminders for recurring plans are delivered
                // through push notifications, so do not send a duplicate email here.
    
                $this->warn(
                    "Insufficient funds for user {$user->id}, order #{$order->id}"
                );
            }
        }
    }
}
