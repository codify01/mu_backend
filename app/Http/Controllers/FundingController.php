<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Transaction;
use App\Models\FundWallet;
use App\Models\User;
use App\Models\Deposit;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use App\Models\ActivityLog;

class FundingController extends Controller
{
     public function initiatePaystackFunding(Request $request)
    {
        $data = $request->validate([
            'user_id'          => ['required', 'exists:users,id'],
            'amount'           => ['required', 'numeric', 'min:100'],
            'email'            => ['required', 'email'],
            // 'pin'              => ['required'],
            'payment_method'   => ['required', 'in:paystack,manual'],
            'proof_of_payment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048']
        ]);

        $user = User::findOrFail($data['user_id']);

        // if ($user->pin !== $data['pin']) {
        //     return response()->json([
        //         'ok'      => false,
        //         'message' => 'Invalid PIN. Transaction not authorized.',
        //     ], 403);
        // }

        $amount = (float) $data['amount'];
        $reference = (string) Str::uuid();

        if ($data['payment_method'] === 'manual') {
            if (!$request->hasFile('proof_of_payment')) {
                return response()->json([
                    'ok'      => false,
                    'message' => 'Proof of payment is required for manual payment.',
                ], 422);
            }

            $filePath = $request->file('proof_of_payment')->store('proofs', 'subdomain');

            DB::transaction(function () use ($user, $amount, $reference, $filePath) {
                $transaction = Transaction::create([
                    'user_id'          => $user->id,
                    'transaction_type' => 'deposit_e_wallet',
                    'amount'           => $amount,
                    'ref_no'           => $reference,
                    'status'           => 'pending_manual',
                    'proof_of_payment' => $filePath,
                ]);

                Deposit::create([
                    'transaction_id'    => $transaction->id,
                    'amount'            => $amount,
                    'proof_of_payment'  => $filePath,
                ]);
            });

            return response()->json([
                'ok'        => true,
                'message'   => 'Manual payment submitted. Awaiting admin confirmation.',
                'reference' => $reference
            ], 201);
        }

        // Paystack Flow
        $amountInKobo = (int) round($amount * 100);

        $response = Http::withToken(config('services.paystack.secretKey'))
            ->post(config('services.paystack.base_url') . '/transaction/initialize', [
                'email'     => $data['email'],
                'amount'    => $amountInKobo,
                'reference' => $reference,
                'currency'  => config('services.paystack.currency', 'NGN'),
            ]);

        if ($response->failed() || ($response->json('status') !== true)) {
            return response()->json([
                'ok'      => false,
                'message' => 'Failed to initialize payment with Paystack.',
                'error'   => $response->json(),
            ], 422);
        }

        DB::transaction(function () use ($user, $amount, $reference) {
            $transaction = Transaction::create([
                'user_id'          => $user->id,
                'transaction_type' => 'deposit_e_wallet',
                'amount'           => $amount,
                'ref_no'           => $reference,
                'status'           => 'pending',
            ]);

            Deposit::create([
                'transaction_id' => $transaction->id,
                'amount'         => $amount,
            ]);
        });
    // logActivity('Deposit', "User sucessfully deposit");
        return response()->json([
            'ok'                => true,
            'message'           => 'Payment initialized.',
            'authorization_url' => $response->json('data.authorization_url'),
            'reference'         => $reference,
            'paystack'          => $response->json('data'),
        ], 201);
    }

    public function forUser(Request $request, User $user)
    {
        $perPage = (int) $request->get('per_page', 15);

        $transactions = $user->transactions()
            ->where('transaction_type', 'fund_purchased_wallet')
            ->with('fundWallets')
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'ok' => true,
            'data' => $transactions,
        ]);
    }
    public function forUserEwallet(Request $request, User $user)
    {
        $perPage = (int) $request->get('per_page', 15);

        $transactions = $user->transactions()
            ->whereIn('transaction_type', ['deposit_e_wallet',
            'upgrade_debit'
            ])
            ->with('deposits')
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'ok' => true,
            'data' => $transactions,
        ]);
    }

    public function UserTransactions(Request $request, User $user)
    {
        $perPage = (int) $request->get('per_page', 15);

        $transactions = $user->transactions()
            ->latest()
            ->paginate($perPage);
        return response()->json([
            'ok' => true,
            'data' => $transactions,
        ]);
    }

       public function moveFromEarnings(Request $request)
        {
            $data = $request->validate([
                'user_id' => ['required', 'exists:users,id'],
                'amount'  => ['required', 'numeric', 'min:0.01'],
                'from'    => ['required', 'in:earning_wallet'],
                'to'      => ['required', 'in:purchased_wallet'],
                'pin'     => ['required']
            ]);

            $user         = User::findOrFail($data['user_id']);
                if ($user->pin !== $data['pin']) {
                return response()->json([
                    'ok'      => false,
                    'message' => 'Invalid PIN. Transaction not authorized.',
                ], 403);
            }

            $amount = (float) $data['amount'];

            $result = DB::transaction(function () use ($data, $amount) {
                $user = User::where('id', $data['user_id'])->lockForUpdate()->first();

                if ($user->earning_wallet < $amount) {
                    throw ValidationException::withMessages([
                        'amount' => 'Insufficient earning_wallet balance.',
                    ]);
                }

                $user->earning_wallet        = round($user->earning_wallet - $amount, 2);
                $user->purchased_wallet = round($user->purchased_wallet + $amount, 2);
                $user->save();

                $transaction = \App\Models\Transaction::create([
                    'user_id'          => $user->id,
                    'transaction_type' => 'fund_purchased_wallet',
                    'amount'           => $amount,
                    'ref_no'           => (string) \Illuminate\Support\Str::uuid(),
                    'status'           => 'success',
                ]);

                $fund = FundWallet::create([
                    'transaction_id' => $transaction->id,
                    'from'           => $data['from'],
                    'to'             => $data['to'],
                    'amount'         => $amount,
                ]);

                return [
                    'user'        => $user->only(['id', 'earning_wallet', 'purchased_wallet']),
                    'transaction' => $transaction,
                    'fund'        => $fund,
                ];
            });
            // logActivity('E-wallet', "User sucessfully move from earning-wallet to purchased wallet");
            return response()->json([
                'ok'      => true,
                'message' => 'Wallet funded successfully.',
                'data'    => $result,
            ]);
        }
     public function moveToPurchased(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'amount'  => ['required', 'numeric', 'min:0.01'],
            'from'    => ['required', 'in:e_wallet'],
            'to'      => ['required', 'in:purchased_wallet'],
            'pin'     => ['required']
        ]);

        $user         = User::findOrFail($data['user_id']);
        if ($user->pin !== $data['pin']) {
        return response()->json([
            'ok'      => false,
            'message' => 'Invalid PIN. Transaction not authorized.',
        ], 403);
    }

    $amount = (float) $data['amount'];
        $result = DB::transaction(function () use ($data, $amount) {
            $user = \App\Models\User::where('id', $data['user_id'])->lockForUpdate()->first();

            if ($user->e_wallet < $amount) {
                throw ValidationException::withMessages([
                    'amount' => 'Insufficient e-wallet balance.',
                ]);
            }

            $user->e_wallet        = round($user->e_wallet - $amount, 2);
            $user->purchased_wallet = round($user->purchased_wallet + $amount, 2);
            $user->save();

            $transaction = \App\Models\Transaction::create([
                'user_id'          => $user->id,
                'transaction_type' => 'fund_purchased_wallet',
                'amount'           => $amount,
                'ref_no'           => (string) \Illuminate\Support\Str::uuid(),
                'status'           => 'success',
            ]);

            $fund = FundWallet::create([
                'transaction_id' => $transaction->id,
                'from'           => $data['from'],
                'to'             => $data['to'],
                'amount'         => $amount,
            ]);
            // logActivity('E-wallet', "User sucessfully move from e-wallet tp purchased wallet");
            return [
                'user'        => $user->only(['id', 'e_wallet', 'purchased_wallet']),
                'transaction' => $transaction,
                'fund'        => $fund,
            ];
        });

        return response()->json([
            'ok'      => true,
            'message' => 'Wallet funded successfully.',
            'data'    => $result,
        ]);
    }  
    
    public function moveP2P(Request $request)
{
    $data = $request->validate([
        'user_id'     => ['required', 'exists:users,id'],
        'receiver_id' => ['required', 'exists:users,id', 'different:user_id'],
        'amount'      => ['required', 'numeric', 'min:0.01'],
        'wallet'      => ['required', 'in:earning_wallet,e_wallet'],
        'pin'         => ['required']
    ]);

    $sender = User::findOrFail($data['user_id']);

    // PIN validation
    if ($sender->pin !== $data['pin']) {
        return response()->json([
            'ok'      => false,
            'message' => 'Invalid PIN. Transaction not authorized.',
        ], 403);
    }

    $receiver = User::findOrFail($data['receiver_id']);
    $amount = round((float) $data['amount'], 2);

    $result = DB::transaction(function () use ($sender, $receiver, $data, $amount) {
        // Lock rows for both sender and receiver
        $sender->lockForUpdate();
        $receiver->lockForUpdate();

        // Check sufficient balance
        if ($sender->{$data['wallet']} < $amount) {
            throw ValidationException::withMessages([
                'amount' => 'Insufficient balance in ' . $data['wallet'] . '.',
            ]);
        }

        // Deduct from sender
        $sender->{$data['wallet']} = round($sender->{$data['wallet']} - $amount, 2);
        $sender->save();

        // Credit to receiver
        $receiver->{$data['wallet']} = round($receiver->{$data['wallet']} + $amount, 2);
        $receiver->save();

        // Log sender transaction
        $senderTransaction = \App\Models\Transaction::create([
            'user_id'          => $sender->id,
            'transaction_type' => 'e_wallet_transfer_sent',
            'amount'           => $amount,
            'ref_no'           => (string) \Illuminate\Support\Str::uuid(),
            'status'           => 'success',
            'meta'             => json_encode(['to' => $receiver->id, 'wallet' => $data['wallet']]),
        ]);

        // Log receiver transaction
        $receiverTransaction = \App\Models\Transaction::create([
            'user_id'          => $receiver->id,
            'transaction_type' => 'e_wallet_transfer_received',
            'amount'           => $amount,
            'ref_no'           => (string) \Illuminate\Support\Str::uuid(),
            'status'           => 'success',
            'meta'             => json_encode(['from' => $sender->id, 'wallet' => $data['wallet']]),
        ]);

        return [
            'sender'             => $sender->only(['id', 'earning_wallet', 'e_wallet']),
            'receiver'           => $receiver->only(['id', 'earning_wallet', 'e_wallet']),
            'sender_transaction' => $senderTransaction,
            'receiver_transaction' => $receiverTransaction,
        ];
    });
    // logActivity('e_wallet_transfer', "User sucessfully move from e-wallet to another user e_wallet");
    return response()->json([
        'ok'      => true,
        'message' => 'e_wallet_transfer transfer completed successfully.',
        'data'    => $result,
    ]);

}

public function getP2PTransactions($user_id)
{
    // Fetch transactions directly using the route parameter
    $transactions = \App\Models\Transaction::where('user_id', $user_id)
        ->whereIn('transaction_type', ['e_wallet_transfer_sent', 'e_wallet_transfer_received'])
        ->orderBy('created_at', 'desc')
        ->get();

    return response()->json([
        'ok'           => true,
        'user_id'      => $user_id,
        'total'        => $transactions->count(),
        'transactions' => $transactions
    ]);
}


 public function moveStockistBalanceToEarnings(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'amount'  => ['required', 'numeric', 'min:0.01'],
            'from'    => ['required', 'in:stockist_balance'],
            'to'      => ['required', 'in:earning_wallet'],
            'pin'     => ['required']
        ]);

        $user         = User::findOrFail($data['user_id']);
        if ($user->pin !== $data['pin']) {
        return response()->json([
            'ok'      => false,
            'message' => 'Invalid PIN. Transaction not authorized.',
        ], 403);
    }

    $amount = (float) $data['amount'];
        $result = DB::transaction(function () use ($data, $amount) {
            $user = \App\Models\User::where('id', $data['user_id'])->lockForUpdate()->first();

            if ($user->stockist_balance < $amount) {
                throw ValidationException::withMessages([
                    'amount' => 'Insufficient stockist balance.',
                ]);
            }

            $user->stockist_balance        = round($user->stockist_balance - $amount, 2);
            $user->earning_wallet = round($user->earning_wallet + $amount, 2);
            $user->save();

            $transaction = \App\Models\Transaction::create([
                'user_id'          => $user->id,
                'transaction_type' => 'stockist_withdraw',
                'amount'           => $amount,
                'ref_no'           => (string) \Illuminate\Support\Str::uuid(),
                'status'           => 'success',
            ]);

            $fund = FundWallet::create([
                'transaction_id' => $transaction->id,
                'from'           => $data['from'],
                'to'             => $data['to'],
                'amount'         => $amount,
            ]);
            return [
                'user'        => $user->only(['id', 'stockist_balance', 'earning_wallet']),
                'transaction' => $transaction,
                'fund'        => $fund,
            ];
        });

        return response()->json([
            'ok'      => true,
            'message' => 'stockist balance successfully funded earnings wallet.',
            'data'    => $result,
        ]);
    }
}
