<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\Deposit;
use App\Models\Order;
use App\Models\StockistRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;


class PaystackWebhookController extends Controller
{
    public function handle(Request $request)
    {
        $signature = $request->header('x-paystack-signature');
        $secret    = config('services.paystack.secretKey');

        $computed = hash_hmac('sha512', $request->getContent(), $secret);

        if (! hash_equals($signature ?? '', $computed)) {
            Log::warning('Paystack webhook: invalid signature', ['sig' => $signature]);
            return response()->json(['message' => 'Invalid signature'], 401);
        }

        $payload = $request->all();

        if (($payload['event'] ?? null) !== 'charge.success') {
            return response()->json(['message' => 'Event ignored'], 200);
        }

        $data           = $payload['data'] ?? [];
        $reference      = $data['reference'] ?? null;
        $amountPaidKobo = $data['amount'] ?? 0;
        $amountPaid     = $amountPaidKobo / 100;

        if (! $reference) {
            return response()->json(['message' => 'Missing reference'], 422);
        }

        $transaction = Transaction::where('ref_no', $reference)->first();

        if (! $transaction) {
            Log::warning('Paystack webhook: transaction not found', ['reference' => $reference]);
            return response()->json(['message' => 'Transaction not found'], 404);
        }

        if ($transaction->status === 'success') {
            return response()->json(['message' => 'Already processed'], 200);
        }

        if ((float) $transaction->amount != (float) $amountPaid) {
            Log::warning('Paystack webhook: amount mismatch', [
                'reference' => $reference,
                'expected'  => $transaction->amount,
                'paid'      => $amountPaid,
            ]);

            return response()->json(['message' => 'Amount mismatch'], 422);
        }

        DB::transaction(function () use ($transaction, $amountPaid) {

            $transaction->update(['status' => 'success']);

            if ($transaction->transaction_type === 'deposit_e_wallet') {
                $deposit = Deposit::where('transaction_id', $transaction->id)->first();
                if ($deposit) {
                    $deposit->update(['amount' => $amountPaid]);
                }

                $user = $transaction->user()->lockForUpdate()->first();
                $user->e_wallet     = round(((float) $user->e_wallet) + $amountPaid, 2);
                $user->total_credit = round(((float) $user->total_credit) + $amountPaid, 2);
                $user->save();
            }

elseif ($transaction->transaction_type === 'paystack_purchase') {

    $transaction->load(['order.product', 'user']);

    if (!$transaction->order || !$transaction->order->product) {
        throw new \Exception('Order or Product not found for transaction.');
    }

    $order   = $transaction->order;
    $product = $order->product;
    $user    = $transaction->user;

    $pvBonus = (($product->product_pv * $order->quantity) * 0.10) * 600;
    $user->earning_wallet += $pvBonus;
    $user->save();

    $transaction->status = 'success';
    $transaction->save();

    $order->status = 'success';
    $order->save();
    $product->total_sold += $order->quantity;
    $product->save();

    $plan = \App\Models\Plan::find($user->plan);
    $planName = $plan ? strtolower($plan->name) : null;

    $referrals = \App\Models\Referral::where('sponsor_id', $user->id)->get();

    foreach ($referrals as $referral) {
        $sponsor = \App\Models\User::find($referral->user_id);
        if (!$sponsor) continue;

        $bonusPercentage = 0;

        // Plan-based bonus rules
        if ($planName === 'star') {
            $bonusPercentage = match ($referral->level) {
                1 => 0.05, 2 => 0.04, default => 0
            };
        } elseif ($planName === 'super') {
            $bonusPercentage = match ($referral->level) {
                1 => 0.05, 2 => 0.04, 3 => 0.03, 4 => 0.02, default => 0
            };
        } elseif ($planName === 'thrive') {
            $bonusPercentage = match ($referral->level) {
                1 => 0.05, 2 => 0.04, 3 => 0.03, 4 => 0.02, 5, 6 => 0.01, default => 0
            };
        } elseif ($planName === 'thrix') {
            $bonusPercentage = match ($referral->level) {
                1 => 0.05, 2 => 0.04, 3 => 0.03, 4 => 0.02,
                5, 6, 7, 8 => 0.01, default => 0
            };
        } elseif ($planName === 'crown') {
            $bonusPercentage = match ($referral->level) {
                1 => 0.05, 2 => 0.04, 3 => 0.03, 4 => 0.02,
                5, 6, 7, 9, 10 => 0.01, default => 0
            };
        }

        if ($bonusPercentage > 0) {
            $bonusAmount = (($product->product_pv * $order->quantity) * $bonusPercentage) * 600;
            $sponsor->earning_wallet += $bonusAmount;
            $sponsor->save();
        }
    }
}

elseif ($transaction->transaction_type === 'stockist_registration') {

                $user = $transaction->user()->lockForUpdate()->first();
                if (!$user) {
                    throw new \Exception('User not found for stockist registration');
                }

                // Find the user's stockist request
                $stockistRequest = StockistRequest::where('user_id', $user->id)
                    ->where('status', 'pending')
                    ->first();

                if ($stockistRequest) {
                    // ✅ Update stockist request status
                    $stockistRequest->update(['status' => 'success']);

                    // ✅ Calculate cashback based on plan
                    $cashbackAmount = $stockistRequest->stockist_plan === 'max_owner' ? 500000 : 125000;

                    // ✅ Update user's stockist balance
                    $user->stockist_balance = round(((float) $user->stockist_balance) + $cashbackAmount, 2);
                    $user->save();

                    // ✅ Record cashback transaction
                    Transaction::create([
                        'user_id' => $user->id,
                        'amount' => $cashbackAmount,
                        'transaction_type' => 'stockist_cashback',
                        'status' => 'success',
                        'ref_no' => 'CB-' . strtoupper(uniqid())
                    ]);

                    // ✅ Add ₦150,000 to earning_wallet of username "bamitale"
                    $bamitale = User::where('username', 'bamitale')->lockForUpdate()->first();
                    if ($bamitale) {
                         $bamitaleBonus = $stockistRequest->stockist_plan === 'max_owner' ? 150000 : 75000;

                        $bamitale->earning_wallet = round(((float) $bamitale->earning_wallet) + $bamitaleBonus, 2);
                        $bamitale->save();
                        // ✅ Create transaction record for Bamitale (not the requesting user)
                        Transaction::create([
                            'user_id' => $bamitale->id,  // ✅ use bamitale's user ID
                            'amount' => 150000,
                            'transaction_type' => 'stockist_maintenance',
                            'status' => 'success',
                            'ref_no' => 'MAIN-' . strtoupper(Str::random(10)),
                        ]);
                    }
                }
            }

        });

        return response()->json(['message' => 'ok'], 200);
    }
}
