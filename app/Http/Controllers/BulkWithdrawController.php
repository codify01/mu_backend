<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Models\User;
use Carbon\Carbon;

class BulkWithdrawController extends Controller
{
    /**
     * Initiate bulk Paystack transfer for friday withdrawals
     */
    public function processThisWeekWithdrawals(Request $request)
    {
        try {
             $data = $request->validate([
            'pin' => 'required|string|min:4|max:10',
        ]);

        // ✅ Step 2: Get logged-in user
        $user = auth()->user();

        $admin = User::where('role', 'admin')
             ->where('pin', $data['pin'])
             ->first();

if (!$admin) {
    return response()->json([
        'success' => false,
        'message' => 'Invalid or unauthorized PIN.'
    ], 401);
}

            $today = Carbon::now('Africa/Lagos'); // ✅ ensure timezone consistency

            // 🔹 Only run on friday
            if (!$today->isFriday()) {
                return response()->json([
                    'success' => false,
                    'message' => "Today is {$today->format('l')}. Bulk payout only runs on Friday."
                ]);
            }

            // 🔹 Fetch withdrawals for today
            $withdraws = DB::table('withdraws')
                ->leftJoin('transactions', 'transactions.id', '=', 'withdraws.transaction_id')
                ->leftJoin('users', 'users.id', '=', 'transactions.user_id')
                ->whereDate('withdraws.created_at', $today->toDateString())
                ->select(
                    'withdraws.id',
                    'withdraws.status',
                    'withdraws.bank_name',
                    'withdraws.account_name',
                    'withdraws.account_number',
                    'withdraws.created_at',
                    'transactions.amount',
                    'transactions.ref_no'
                )
                ->get();

            if ($withdraws->isEmpty()) {
                return response()->json([
                    'success'     => false,
                    'message'     => "No withdrawals found for today ({$today->toDateString()})",
                    'debug_today' => $today->format('Y-m-d H:i:s'),
                ]);
            }

            // 🔹 Prepare transfers
            $transfers = [];
            foreach ($withdraws as $withdraw) {
                $recipientCode = $this->createTransferRecipient($withdraw);

                $transfers[] = [
                    'amount'    => (int) round($withdraw->amount * 100), // Paystack expects kobo
                    'recipient' => $recipientCode,
                    'reference' => $withdraw->ref_no . '-' . $withdraw->id,
                    'reason'    => 'Wellthrix International Weekly withdrawal payout'
                ];
            }

            // 🔹 Call Paystack Bulk Transfer API
            $paystackResponse = Http::withToken(config('services.paystack.secretKey'))
                // ->timeout(60)
                ->post('https://api.paystack.co/transfer/bulk', [
                    'currency'  => 'NGN',
                    'source'    => 'balance',
                    'transfers' => $transfers,
                ]);

            if (!$paystackResponse->successful()) {
                $body = $paystackResponse->body();
                throw new \Exception("Paystack error: " . $body);
            }

            // 🔹 Mark withdrawals as "processing"
            foreach ($withdraws as $withdraw) {
                DB::table('withdraws')
                    ->where('id', $withdraw->id)
                    ->update(['status' => 'processing']);
            }

            return response()->json([
    'success' => true,
    'message' => "Bulk payout initiated successfully for today ({$today->toDateString()})",
    'count'   => count($transfers),
    'data'    => [
        'paystack_response' => $paystackResponse->json(),
        'debug_amounts' => $withdraws->map(function ($w) {
            return [
                'id'     => $w->id,
                'amount' => $w->amount,        // ₦
                'amount_in_kobo' => $w->amount * 100 // Kobo sent to Paystack
            ];
        }),
    ],
]);


        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create Paystack transfer recipient
     */
    private function createTransferRecipient($withdraw)
    {
        try {
            $response = Http::withToken(config('services.paystack.secretKey'))
                // ->timeout(30)
                ->post('https://api.paystack.co/transferrecipient', [
                    'type'           => 'nuban',
                    'name'           => $withdraw->account_name,
                    'account_number' => $withdraw->account_number,
                    'bank_code'      => $this->getBankCode($withdraw->bank_name),
                    'currency'       => 'NGN',
                ]);

            $body = $response->json();

            if ($response->successful() && isset($body['data']['recipient_code'])) {
                return $body['data']['recipient_code'];
            }

            throw new \Exception("Recipient creation failed: " . ($body['message'] ?? $response->body()));

        } catch (\Exception $e) {
            // Include bank name in the error for clarity
            throw new \Exception("Failed to create recipient for {$withdraw->bank_name}: " . $e->getMessage());
        }
    }

    /**
     * Map bank name to Paystack bank code
     */
    private function getBankCode($bankName)
{
    // Call Paystack API to fetch banks
    $response = Http::withToken(env('PAYSTACK_SECRET_KEY'))
        ->get('https://api.paystack.co/bank');

    if (!$response->successful()) {
        throw new \Exception("Failed to fetch banks from Paystack: " . $response->body());
    }

    $banks = $response->json('data'); // Returns array of banks with name & code

    // Search for the bank name in the response
    foreach ($banks as $bank) {
        if (strtolower($bank['name']) === strtolower($bankName)) {
            return $bank['code']; // return code directly from Paystack
        }
    }

    throw new \Exception("Unknown bank: {$bankName}. Please check the name or update mapping.");
}

    
    
    public function testPaystack()
{
    try {
        $test = Http::withToken(config('services.paystack.secretKey'))
            // ->timeout(20)
            ->get('https://api.paystack.co/bank');

        return $test->json(); // ✅ if this works, Paystack is reachable
    } catch (\Exception $e) {
        return ['error' => $e->getMessage()]; // ❌ show exact error
    }
}

}
