<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use App\Models\User;
use App\Models\Plan;
use App\Models\StockistRequest;
use App\Models\Transaction;

class StockistRequestController extends Controller
{
    public function requestStockist(Request $request)
    {
        // ✅ Authenticate user
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // ✅ Validate input
        $validator = Validator::make($request->all(), [
            'stockist_plan' => 'required|in:mini_owner,max_owner',
            'stockist_location' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // ✅ Check if user is on Legend plan
        $plan = Plan::find($user->plan_id ?? $user->plan);
        if (!$plan || strtolower($plan->name) !== 'legend') {
            return response()->json([
                'message' => 'You must be on the Legend plan to request stockist.'
            ], 400);
        }

        // ✅ Determine amount
        $stockistPlans = [
            'mini_owner' => 250,   // ₦2,500,000
            'max_owner'  => 100,  // ₦10,000,000
        ];

        $selectedPlan = $request->stockist_plan;
        $amount = $stockistPlans[$selectedPlan] ?? 0;

        // ✅ Check for existing pending request
        $existingRequest = StockistRequest::where('user_id', $user->id)
            ->where('status', 'pending')
            ->first();

        if ($existingRequest) {
            return response()->json([
                'message' => 'You already have a pending stockist request.'
            ], 400);
        }

        // ✅ Create Stockist Request record
        $stockistRequest = StockistRequest::create([
            'user_id' => $user->id,
            'stockist_plan' => $selectedPlan,
            'stockist_location' => $request->stockist_location,
            'amount' => $amount,
            'status' => 'pending',
        ]);
        
          $user->stockist_active = 'pending';
            $user->save();
        
        // ✅ Generate Paystack reference
        $reference = 'STO-' . strtoupper(Str::random(12));
        $amountInKobo = $amount * 100; // Paystack uses kobo

        // ✅ Initialize Paystack Payment
        $paystackSecret = config('services.paystack.secretKey');
        $paystackBaseUrl = config('services.paystack.base_url', 'https://api.paystack.co');

        $response = Http::withToken($paystackSecret)
            ->post("{$paystackBaseUrl}/transaction/initialize", [
                'email'     => $user->email,
                'amount'    => $amountInKobo,
                'reference' => $reference,
                'currency'  => 'NGN',
                // 'callback_url' => route('stockist.payment.callback'),
            ]);

        if ($response->failed() || $response->json('status') !== true) {
            return response()->json([
                'ok'      => false,
                'message' => 'Failed to initialize payment with Paystack.',
                'error'   => $response->json(),
            ], 422);
        }

        $authorizationUrl = $response->json('data.authorization_url');

        // ✅ Record transaction
        Transaction::create([
            'user_id' => $user->id,
            'amount' => $amount,
            'transaction_type' => 'stockist_registration',
            'status' => 'pending',
            'ref_no' => $reference,
        ]);

        return response()->json([
            'message' => 'Stockist request created. Proceed to payment.',
            'authorization_url' => $authorizationUrl,
            'reference' => $reference,
        ]);
    }
    
    
 public function getAllStockistRequests(Request $request)
{
    // ✅ Fetch only stockist requests where the linked user is NOT approved
    $requests = \App\Models\StockistRequest::whereHas('user', function ($query) {
            $query->where('stockist_enabled', 0); // only users not yet approved
        })
        ->with('user') // include user details
        ->orderBy('created_at', 'asc')
        ->paginate(10);

    return response()->json([
        'message' => 'Unapproved stockist requests fetched successfully.',
        'data' => $requests
    ]);
}


}
