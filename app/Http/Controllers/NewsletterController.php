<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\NewsletterSubscription;
use Illuminate\Support\Facades\Log;

class NewsletterController extends Controller
{
        public function subscribe(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|unique:newsletter_subscriptions,email',
        ]);

        $subscription = NewsletterSubscription::create($validated);

        // Log::info('New Newsletter Subscription', ['email' => $subscription->email]);

        // logActivity('Newsletter Subscription', 'User Successfully Subscribe');


        return response()->json([
            'status' => 'success',
            'message' => 'Subscribed successfully!',
            'data' => $subscription
        ], 201);
    }

    // Admin: Get all subscriptions with pagination
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 50);

        $subscriptions = NewsletterSubscription::latest() // same as orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $subscriptions
        ]);
    }


    // Admin: Delete a subscription
    public function destroy($id)
    {
        $subscription = NewsletterSubscription::find($id);

        if (!$subscription) {
            return response()->json([
                'status' => 'error',
                'message' => 'Subscription not found!'
            ], 404);
        }

        $subscription->delete();

        // logActivity('Newsletter Subscription Deleted', 'Email: ' . $subscription->email);

        return response()->json([
            'status' => 'success',
            'message' => 'Subscription deleted successfully!'
        ]);
    }


}
