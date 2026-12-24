<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminTransactionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'type' => ['nullable', Rule::in(['all', 'deposit', 'deduction', 'transfer'])],
            'status' => ['nullable', 'string', 'max:40'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Transaction::query()
            ->with(['user:id,fullname,email', 'order:id,order_number'])
            ->orderByDesc('created_at');

        if (!empty($validated['search'])) {
            $search = trim($validated['search']);
            $query->where(function ($builder) use ($search) {
                $builder->where('reference', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('fullname', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhereHas('order', fn ($orderQuery) => $orderQuery->where('order_number', 'like', "%{$search}%"));
            });
        }
        if (!empty($validated['type']) && $validated['type'] !== 'all') {
            $query->where('type', $validated['type']);
        }
        if (!empty($validated['status']) && $validated['status'] !== 'all') {
            $query->where('status', $validated['status']);
        }
        if (!empty($validated['start_date'])) {
            $query->whereDate('created_at', '>=', $validated['start_date']);
        }
        if (!empty($validated['end_date'])) {
            $query->whereDate('created_at', '<=', $validated['end_date']);
        }

        $transactions = $query->paginate($validated['per_page'] ?? 25);
        $transactions->getCollection()->transform(function (Transaction $transaction) {
            return [
                'id' => $transaction->id,
                'user_id' => $transaction->user_id,
                'user_name' => $transaction->user?->fullname ?? 'Deleted account',
                'user_email' => $transaction->user?->email,
                'order_id' => $transaction->order_id,
                'order_number' => $transaction->order?->order_number,
                'type' => $transaction->type,
                'source_wallet' => $transaction->source_wallet,
                'destination_wallet' => $transaction->destination_wallet,
                'amount' => (float) $transaction->amount,
                'reference' => $transaction->reference,
                'status' => $transaction->status,
                'description' => $transaction->description,
                'created_at' => $transaction->created_at?->toIso8601String(),
            ];
        });

        return response()->json($transactions);
    }

    public function adjustWallet(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['credit', 'debit'])],
            'wallet' => ['required', Rule::in(['main_wallet', 'food_wallet'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
            'description' => ['required', 'string', 'min:4', 'max:500'],
        ]);

        $amount = round((float) $validated['amount'], 2);
        if ($amount <= 0) {
            return response()->json(['message' => 'Enter an amount greater than zero.'], 422);
        }

        $transaction = DB::transaction(function () use ($id, $validated, $amount, $request) {
            $user = User::query()->lockForUpdate()->findOrFail($id);
            $wallet = $validated['wallet'];
            $currentBalance = round((float) $user->{$wallet}, 2);

            if ($validated['action'] === 'debit' && $currentBalance < $amount) {
                return null;
            }

            $newBalance = round($currentBalance + ($validated['action'] === 'credit' ? $amount : -$amount), 2);
            $user->{$wallet} = $newBalance;
            $user->save();

            $adminId = $request->user()?->id ?? 'unknown';
            return Transaction::create([
                'user_id' => $user->id,
                'order_id' => null,
                'type' => $validated['action'] === 'credit' ? 'deposit' : 'deduction',
                'source_wallet' => $validated['action'] === 'debit' ? $wallet : null,
                'destination_wallet' => $validated['action'] === 'credit' ? $wallet : null,
                'amount' => $amount,
                'reference' => 'ADMIN-' . strtoupper($validated['action']) . '-' . $adminId . '-' . Str::uuid(),
                'status' => 'successful',
                'description' => 'Admin adjustment by #' . $adminId . ': ' . trim($validated['description']),
            ]);
        });

        if (!$transaction) {
            return response()->json(['message' => 'The user does not have enough funds in that wallet for this debit.'], 422);
        }

        $transaction->load('user:id,fullname,email');
        return response()->json([
            'message' => 'Wallet adjusted successfully.',
            'data' => [
                'transaction_id' => $transaction->id,
                'balance' => (float) $transaction->user->{$validated['wallet']},
            ],
        ], 201);
    }
}
