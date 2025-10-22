<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use App\Models\Plan;
use App\Models\Referral;
use App\Models\Stockist;
use App\Models\User;
use App\Models\Transaction;
use Illuminate\Support\Facades\Storage;
use App\Models\ActivityLog;

class ProductController extends Controller
{
    public function createProduct(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_name' => 'required|string|max:255',
            'product_description' => 'nullable|string',
            'product_image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'product_pv' => 'required|integer|min:0',
            'price' => 'required|numeric|min:0',
            'in_stock' => 'required|integer|min:0',
            'repurchase'          => 'required|integer|in:0,1',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $imagePath = null;
        if ($request->hasFile('product_image')) {
            $imagePath = $request->file('product_image')->store('products', 'subdomain');
        }

        $product = Product::create([
            'product_name' => $request->product_name,
            'product_description' => $request->product_description,
            'product_image' => $imagePath,
            'product_pv' => $request->product_pv,
            'price' => $request->price,
            'in_stock' => $request->in_stock,
            'repurchase'          => $request->repurchase,
        ]);

        return response()->json([
            'message' => 'Product created successfully',
            'product' => $product
        ], 201);
    }

    public function getAllProducts()
    {
        $products = Product::all();
        return response()->json($products);
    }


    public function getProduct($id)
    {
        $product = Product::find($id);
        if (!$product) {
            return response()->json(['message' => 'Product not found'], 404);
        }
        return response()->json($product);
    }


    public function updateProduct(Request $request, $id)
    {
        $product = Product::find($id);
        if (!$product) {
            return response()->json(['message' => 'Product not found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'product_name'        => 'required|string|max:255',
            'product_description' => 'nullable|string',
            'product_image'       => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'product_pv'          => 'required|integer|min:0',
            'price'               => 'required|numeric|min:0',
            'in_stock'            => 'required|integer|min:0',
            'repurchase'          => 'required|integer|in:0,1',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Overwrite existing fields
        $product->product_name = $request->input('product_name', '');
        $product->product_description = $request->input('product_description', '');
        $product->product_pv = $request->input('product_pv', 0);
        $product->price = $request->input('price', 0);
        $product->in_stock = $request->input('in_stock', 0);
        $product->repurchase = $request->input('repurchase', 0);

        // Handle image upload
        if ($request->hasFile('product_image')) {
            // Delete old image if exists
            if (!empty($product->product_image) && Storage::disk('subdomain')->exists($product->product_image)) {
                Storage::disk('subdomain')->delete($product->product_image);
            }
            // Store new image
            $product->product_image = $request->file('product_image')->store('products', 'subdomain');
        }

        $product->save();
        $product->refresh();

        return response()->json([
            'message' => 'Product updated successfully',
            'product' => $product
        ]);
    }


    public function deleteProduct($id)
    {
        $product = Product::find($id);
        if (!$product) {
            return response()->json(['message' => 'Product not found'], 404);
        }

        $product->delete();
        return response()->json(['message' => 'Product deleted successfully']);
    }


    public function buyProducts(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id'     => 'required|exists:users,id',
            'stockist_id' => 'required',
            'products'    => 'required|array|min:1',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity'   => 'required|integer|min:1',
            'method'      => 'required|in:manual',
            'pin'              => ['required'],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = User::find($request->user_id);
        if (!$user) {
            return response()->json([
                'message' => 'User not found.'
            ], 404);
        }

        if ($user->pin !== $request['pin']) {
            return response()->json([
                'ok'      => false,
                'message' => 'Invalid PIN. Transaction not authorized.',
            ], 403);
        }

        $totalAmount = 0;
        $orderItems = [];

        foreach ($request->products as $item) {
            $product = Product::find($item['product_id']);
            if (!$product) {
                return response()->json([
                    'message' => "Product with ID {$item['product_id']} not found."
                ], 404);
            }
            if ($product->in_stock < $item['quantity']) {
                return response()->json([
                    'message' => "Insufficient stock for product {$product->product_name}."
                ], 400);
            }
            $totalAmount += $product->price * $item['quantity'];
            $orderItems[] = [
                'product'  => $product,
                'quantity' => $item['quantity']
            ];
        }

        if ($user->purchased_wallet < $totalAmount) {
            return response()->json(['message' => 'Insufficient purchased wallet balance.'], 400);
        }

        // Deduct user wallet
        $user->purchased_wallet -= $totalAmount;
        $user->save();

        $refNo = 'ORD-' . strtoupper(Str::random(10));

        // Create one transaction for all products
        $transaction = Transaction::create([
            'user_id' => $user->id,
            'stockist_id' =>  $request->stockist_id,
            'amount' => $totalAmount,
            'transaction_type' => $request->method === 'manual' ? 'manual_purchase' : 'paystack_purchase',
            'status' => 'pending',
            'ref_no' => $refNo,
        ]);

        // Create orders for each product
        foreach ($orderItems as $item) {
            Order::create([
                'user_id'        => $user->id,
                'stockist_id'    => $request->stockist_id,
                'product_id'     => $item['product']->id,
                'quantity'       => $item['quantity'],
                'total_amount'   => $item['product']->price * $item['quantity'],
                'status'         => 'pending',
                'delivery'       => 'pending',
                'transaction_id' => $transaction->id
            ]);

            $item['product']->in_stock -= $item['quantity'];
            $item['product']->save();
        }

        if ($request->method === 'manual') {

            $transaction->status = 'success';
            $transaction->save();

            // ✅ Loop through all orders in this transaction
            $orders = Order::where('transaction_id', $transaction->id)->get();

            foreach ($orders as $order) {
                $order->status = 'success';
                $order->save();

                $product = Product::find($order->product_id);

                // --- Repurchase PV & Bonus for user ---
                $pvOriginal = ($product->product_pv * $order->quantity);
                $pv = $pvOriginal * 0.10;
                $pvBonus = $pv * 600;

                $user->earning_wallet += $pvBonus;
                $user->repurchase_pv += $pvOriginal;
                $user->save();

                $refNo = 'Earn-' . strtoupper(Str::random(10));
                Transaction::create([
                    'user_id' => $user->id,
                    'stockist_id' => $request->stockist_id,
                    'amount' => $pvBonus,
                    'transaction_type' => 'repurchase_bonus',
                    'status' => 'success',
                    'ref_no' => $refNo,
                ]);

                $product->total_sold += $order->quantity;
                $product->save();

                // --- Referral Bonus Distribution ---
                $referrals = Referral::where('user_id', $user->id)->get();

                foreach ($referrals as $ref) {
                    $sponsor = User::find($ref->sponsor_id);

                    if ($sponsor) {
                        $enabled = $sponsor->enabled;
                        $plan = Plan::find($sponsor->plan);
                        $planName = $plan ? strtolower($plan->name) : null;

                        $bonusPercentage = 0;
                        if ($enabled == 1) {
                            if ($planName === 'lunch') {
                                if ($ref->level == 1) $bonusPercentage = 0.06;
                                elseif ($ref->level == 2) $bonusPercentage = 0.04;
                                elseif ($ref->level == 3) $bonusPercentage = 0.03;
                                elseif ($ref->level == 4) $bonusPercentage = 0.02;
                                elseif ($ref->level == 5) $bonusPercentage = 0.01;
                                elseif ($ref->level == 6) $bonusPercentage = 0.01;
                                elseif ($ref->level == 7) $bonusPercentage = 0.01;
                                elseif ($ref->level == 8) $bonusPercentage = 0.01;
                                elseif ($ref->level == 9) $bonusPercentage = 0.01;
                                elseif ($ref->level == 10) $bonusPercentage = 0.01;
                                elseif ($ref->level == 11) $bonusPercentage = 0.01;
                                elseif ($ref->level == 12) $bonusPercentage = 0.01;
                                elseif ($ref->level == 13) $bonusPercentage = 0.01;
                                elseif ($ref->level == 14) $bonusPercentage = 0.01;
                                elseif ($ref->level == 15) $bonusPercentage = 0.01;
                            } elseif ($planName === 'ignite') {
                                if ($ref->level == 1) $bonusPercentage = 0.06;
                                elseif ($ref->level == 2) $bonusPercentage = 0.04;
                                elseif ($ref->level == 3) $bonusPercentage = 0.03;
                                elseif ($ref->level == 4) $bonusPercentage = 0.02;
                                elseif ($ref->level == 5) $bonusPercentage = 0.01;
                                elseif ($ref->level == 6) $bonusPercentage = 0.01;
                                elseif ($ref->level == 7) $bonusPercentage = 0.01;
                                elseif ($ref->level == 8) $bonusPercentage = 0.01;
                                elseif ($ref->level == 9) $bonusPercentage = 0.01;
                                elseif ($ref->level == 10) $bonusPercentage = 0.01;
                                elseif ($ref->level == 11) $bonusPercentage = 0.01;
                                elseif ($ref->level == 12) $bonusPercentage = 0.01;
                                elseif ($ref->level == 13) $bonusPercentage = 0.01;
                                elseif ($ref->level == 14) $bonusPercentage = 0.01;
                                elseif ($ref->level == 15) $bonusPercentage = 0.01;
                            } elseif ($planName === 'momentum') {
                                if ($ref->level == 1) $bonusPercentage = 0.06;
                                elseif ($ref->level == 2) $bonusPercentage = 0.04;
                                elseif ($ref->level == 3) $bonusPercentage = 0.03;
                                elseif ($ref->level == 4) $bonusPercentage = 0.02;
                                elseif ($ref->level == 5) $bonusPercentage = 0.01;
                                elseif ($ref->level == 6) $bonusPercentage = 0.01;
                                elseif ($ref->level == 7) $bonusPercentage = 0.01;
                                elseif ($ref->level == 8) $bonusPercentage = 0.01;
                                elseif ($ref->level == 9) $bonusPercentage = 0.01;
                                elseif ($ref->level == 10) $bonusPercentage = 0.01;
                                elseif ($ref->level == 11) $bonusPercentage = 0.01;
                                elseif ($ref->level == 12) $bonusPercentage = 0.01;
                                elseif ($ref->level == 13) $bonusPercentage = 0.01;
                                elseif ($ref->level == 14) $bonusPercentage = 0.01;
                                elseif ($ref->level == 15) $bonusPercentage = 0.01;
                            } elseif ($planName === 'power') {
                                if ($ref->level == 1) $bonusPercentage = 0.06;
                                elseif ($ref->level == 2) $bonusPercentage = 0.04;
                                elseif ($ref->level == 3) $bonusPercentage = 0.03;
                                elseif ($ref->level == 4) $bonusPercentage = 0.02;
                                elseif ($ref->level == 5) $bonusPercentage = 0.01;
                                elseif ($ref->level == 6) $bonusPercentage = 0.01;
                                elseif ($ref->level == 7) $bonusPercentage = 0.01;
                                elseif ($ref->level == 8) $bonusPercentage = 0.01;
                                elseif ($ref->level == 9) $bonusPercentage = 0.01;
                                elseif ($ref->level == 10) $bonusPercentage = 0.01;
                                elseif ($ref->level == 11) $bonusPercentage = 0.01;
                                elseif ($ref->level == 12) $bonusPercentage = 0.01;
                                elseif ($ref->level == 13) $bonusPercentage = 0.01;
                                elseif ($ref->level == 14) $bonusPercentage = 0.01;
                                elseif ($ref->level == 15) $bonusPercentage = 0.01;
                            } elseif ($planName === 'scale') {
                                if ($ref->level == 1) $bonusPercentage = 0.06;
                                elseif ($ref->level == 2) $bonusPercentage = 0.04;
                                elseif ($ref->level == 3) $bonusPercentage = 0.03;
                                elseif ($ref->level == 4) $bonusPercentage = 0.02;
                                elseif ($ref->level == 5) $bonusPercentage = 0.01;
                                elseif ($ref->level == 6) $bonusPercentage = 0.01;
                                elseif ($ref->level == 7) $bonusPercentage = 0.01;
                                elseif ($ref->level == 8) $bonusPercentage = 0.01;
                                elseif ($ref->level == 9) $bonusPercentage = 0.01;
                                elseif ($ref->level == 10) $bonusPercentage = 0.01;
                                elseif ($ref->level == 11) $bonusPercentage = 0.01;
                                elseif ($ref->level == 12) $bonusPercentage = 0.01;
                                elseif ($ref->level == 13) $bonusPercentage = 0.01;
                                elseif ($ref->level == 14) $bonusPercentage = 0.01;
                                elseif ($ref->level == 15) $bonusPercentage = 0.01;
                            } elseif ($planName === 'turbo') {
                                if ($ref->level == 1) $bonusPercentage = 0.06;
                                elseif ($ref->level == 2) $bonusPercentage = 0.04;
                                elseif ($ref->level == 3) $bonusPercentage = 0.03;
                                elseif ($ref->level == 4) $bonusPercentage = 0.02;
                                elseif ($ref->level == 5) $bonusPercentage = 0.01;
                                elseif ($ref->level == 6) $bonusPercentage = 0.01;
                                elseif ($ref->level == 7) $bonusPercentage = 0.01;
                                elseif ($ref->level == 8) $bonusPercentage = 0.01;
                                elseif ($ref->level == 9) $bonusPercentage = 0.01;
                                elseif ($ref->level == 10) $bonusPercentage = 0.01;
                                elseif ($ref->level == 11) $bonusPercentage = 0.01;
                                elseif ($ref->level == 12) $bonusPercentage = 0.01;
                                elseif ($ref->level == 13) $bonusPercentage = 0.01;
                                elseif ($ref->level == 14) $bonusPercentage = 0.01;
                                elseif ($ref->level == 15) $bonusPercentage = 0.01;
                            } elseif ($planName === 'legend') {
                                if ($ref->level == 1) $bonusPercentage = 0.06;
                                elseif ($ref->level == 2) $bonusPercentage = 0.04;
                                elseif ($ref->level == 3) $bonusPercentage = 0.03;
                                elseif ($ref->level == 4) $bonusPercentage = 0.02;
                                elseif ($ref->level == 5) $bonusPercentage = 0.01;
                                elseif ($ref->level == 6) $bonusPercentage = 0.01;
                                elseif ($ref->level == 7) $bonusPercentage = 0.01;
                                elseif ($ref->level == 8) $bonusPercentage = 0.01;
                                elseif ($ref->level == 9) $bonusPercentage = 0.01;
                                elseif ($ref->level == 10) $bonusPercentage = 0.01;
                                elseif ($ref->level == 11) $bonusPercentage = 0.01;
                                elseif ($ref->level == 12) $bonusPercentage = 0.01;
                                elseif ($ref->level == 13) $bonusPercentage = 0.01;
                                elseif ($ref->level == 14) $bonusPercentage = 0.01;
                                elseif ($ref->level == 15) $bonusPercentage = 0.01;
                            }

                            if ($bonusPercentage > 0) {
                                $bonusAmount = (($product->product_pv * $order->quantity) * $bonusPercentage) * 600;
                                $bonusPV = ($product->product_pv * $order->quantity) * $bonusPercentage;

                                $sponsor->unilevel_wallet += $bonusAmount;
                                $sponsor->repurchase_pv += $bonusPV;
                                $sponsor->save();

                                $refNo = 'Earns-' . strtoupper(Str::random(10));
                                Transaction::create([
                                    'user_id' => $sponsor->id,
                                    'stockist_id' => $request->stockist_id,
                                    'amount' => $bonusAmount,
                                    'transaction_type' => 'unilevel_bonus',
                                    'status' => 'success',
                                    'ref_no' => $refNo,
                                ]);
                            }
                        }
                    }
                }
            }
        }

        return response()->json([
            'message' => 'Manual purchase completed and confirmed successfully.',
            'transaction' => $transaction
        ]);
    }


    public function getManualPurchasesByUser($userId)
    {
        $transactions = Transaction::where('user_id', $userId)
            ->whereIn('transaction_type', ['manual_purchase', 'upgrade_debit', 'my_registration', 'upgrade_products'])
            ->with(['orders.product', 'orders.stockist', 'user.stockist'])
            ->orderBy('created_at', 'desc')
            ->get();

        if ($transactions->isEmpty()) {
            return response()->json([
                'message' => 'No manual purchases or registrations found for this user'
            ], 404);
        }

        $data = $transactions->map(function ($transaction) {
            $orders = $transaction->orders;
            $firstOrder = $orders->first();

            if ($transaction->transaction_type === 'upgrade_debit') {
                // ✅ Fetch the user who did the upgrade
                $user = \App\Models\User::find($transaction->user_id);

                // ✅ Fetch the stockist (if exists)
                $stockist = $transaction->stockist_id
                    ? \App\Models\User::find($transaction->stockist_id)
                    : null;

                // ✅ Fetch plan and products
                $plan = $user && $user->plan ? \App\Models\Plan::find($user->plan) : null;
                $planProducts = $plan && $plan->products ? json_decode($plan->products, true) : [];

                // ✅ Fetch related order
                $order = \App\Models\Order::where('transaction_id', $transaction->id)->first();
                $delivery = $order ? $order->delivery : 'pending';

                return [
                    'id'               => $transaction->id,
                    'user_id'          => $transaction->user_id,
                    'transaction_type' => $transaction->transaction_type,
                    'stockist_id'      => $transaction->stockist_id,
                    'amount'           => $transaction->amount,
                    'ref_no'           => $transaction->ref_no,
                    'status'           => $transaction->status,
                    'created_at'       => $transaction->created_at,
                    'updated_at'       => $transaction->updated_at,

                    // ✅ User who upgraded
                    'user' => [
                        'id'         => $user->id ?? null,
                        'name'       => $user->name ?? null,
                        'username'   => $user->username ?? null,
                        'email'      => $user->email ?? null,
                        'phone'      => $user->phone ?? null,
                        'plan_name'  => $plan->name ?? null,
                    ],

                    // ✅ Order details
                    'orders' => [
                        'id'               => $order->id ?? null,
                        'user_id'          => $transaction->user_id,
                        'total_amount'     => $transaction->amount,
                        'status'           => 'success',
                        'transaction_id'   => $transaction->id,
                        'stockist_id'      => $transaction->stockist_id,
                        'delivery'         => $delivery,
                        'created_at'       => $order->created_at ?? $transaction->created_at,
                        'updated_at'       => $order->updated_at ?? $transaction->updated_at,

                        'stockist' => [
                            'id'        => $stockist->id ?? null,
                            'username'  => $stockist->username ?? null,
                            'email'     => $stockist->email ?? null,
                            'phone'     => $stockist->mobile ?? null,
                        ],

                        // ✅ Product details in the plan
                        'products' => collect($planProducts)->map(function ($planProduct) {
                            $product = \App\Models\Product::where('product_name', $planProduct['name'] ?? '')
                                ->orWhere('id', $planProduct['id'] ?? 0)
                                ->first();

                            return [
                                'id'               => $product->id ?? null,
                                'product_name'     => $product->product_name ?? ($planProduct['name'] ?? null),
                                'price'            => $product->price ?? ($planProduct['price'] ?? null),
                                'product_image'    => $product->product_image ?? null,
                                'product_pv'       => $product->product_pv ?? null,
                                'product_quantity' => $planProduct['quantity'] ?? 0,
                            ];
                        })->values(),
                    ],
                ];
            }



            if ($transaction->transaction_type === 'upgrade_products') {
                return [
                    'id'               => $transaction->id,
                    'user_id'          => $transaction->user_id,
                    'transaction_type' => $transaction->transaction_type,
                    'amount'           => $transaction->amount,
                    'ref_no'           => $transaction->ref_no,
                    'status'           => $transaction->status,
                    'created_at'       => $transaction->created_at,
                    'updated_at'       => $transaction->updated_at,
                    'orders'           => $orders->isNotEmpty() ? $orders->map(function ($order) {
                        return [
                            'id'            => $order->id,
                            'product_id'    => optional($order->product)->id,
                            'product_name'  => optional($order->product)->product_name,
                            'price'         => optional($order->product)->price,
                            'product_image' => optional($order->product)->product_image,
                            'product_pv'    => optional($order->product)->product_pv,
                            'quantity'      => $order->quantity,
                            'total_amount'  => $order->total_amount,
                            'status'        => $order->status,
                            'transaction_id' => $order->transaction_id,
                            'stockist_id'   => $order->stockist_id,
                            'delivery'      => $order->delivery,
                            'created_at'    => $order->created_at,
                            'updated_at'    => $order->updated_at,
                        ];
                    })->values() : null,
                ];
            }

            if ($transaction->transaction_type === 'my_registration') {
                // ✅ Fetch the user who registered
                $user = \App\Models\User::find($transaction->user_id);

                // ✅ Fetch the stockist (if exists)
                $stockist = $transaction->stockist_id
                    ? \App\Models\User::find($transaction->stockist_id)
                    : null;

                // ✅ Fetch plan and products from user's plan
                $plan = $user && $user->plan ? \App\Models\Plan::find($user->plan) : null;
                $planProducts = $plan && $plan->products ? json_decode($plan->products, true) : [];

                return [
                    'id'               => $transaction->id,
                    'user_id'          => $transaction->user_id,
                    'transaction_type' => $transaction->transaction_type,
                    'stockist_id'      => $transaction->stockist_id,
                    'amount'           => $transaction->amount,
                    'ref_no'           => $transaction->ref_no,
                    'status'           => $transaction->status,
                    'created_at'       => $transaction->created_at,
                    'updated_at'       => $transaction->updated_at,

                    // ✅ User who registered
                    'user' => [
                        'id'         => $user->id ?? null,
                        'name'       => $user->name ?? null,
                        'username'   => $user->username ?? null,
                        'email'      => $user->email ?? null,
                        'phone'      => $user->phone ?? null,
                        'plan_name'  => $plan->name ?? null,
                    ],

                    // ✅ Order details for registration
                    'orders' => [
                        'id'               => null, // No specific order ID for registration
                        'user_id'          => $transaction->user_id,
                        'total_amount'     => $transaction->amount,
                        'status'           => 'success',
                        'transaction_id'   => $transaction->id,
                        'stockist_id'      => $transaction->stockist_id,
                        'delivery'         => 'pending',
                        'created_at'       => $transaction->created_at,
                        'updated_at'       => $transaction->updated_at,

                        'stockist' => [
                            'id'        => $stockist->id ?? null,
                            'username'  => $stockist->username ?? null,
                            'email'     => $stockist->email ?? null,
                            'phone'     => $stockist->mobile ?? null,
                        ],

                        // ✅ Product details from the plan
                        'products' => collect($planProducts)->map(function ($planProduct) {
                            $product = \App\Models\Product::where('product_name', $planProduct['name'] ?? '')
                                ->orWhere('id', $planProduct['id'] ?? 0)
                                ->first();

                            return [
                                'id'               => $product->id ?? null,
                                'product_name'     => $product->product_name ?? ($planProduct['name'] ?? null),
                                'price'            => $product->price ?? ($planProduct['price'] ?? null),
                                'product_image'    => $product->product_image ?? null,
                                'product_pv'       => $product->product_pv ?? null,
                                'product_quantity' => $planProduct['quantity'] ?? 0,
                            ];
                        })->values(),
                    ],
                ];
            }

            // Handle manual_purchase transactions (with orders)
            if (!$firstOrder) {
                return [
                    'id'               => $transaction->id,
                    'user_id'          => $transaction->user_id,
                    'transaction_type' => $transaction->transaction_type,
                    'stockist'         => optional($transaction->stockist),
                    'amount'           => $transaction->amount,
                    'ref_no'           => $transaction->ref_no,
                    'status'           => $transaction->status,
                    'created_at'       => $transaction->created_at,
                    'updated_at'       => $transaction->updated_at,
                    'orders'           => null,
                ];
            }

            return [
                'id'               => $transaction->id,
                'user_id'          => $transaction->user_id,
                'transaction_type' => $transaction->transaction_type,
                'stockist'         => optional($firstOrder->stockist),
                'amount'           => $transaction->amount,
                'ref_no'           => $transaction->ref_no,
                'status'           => $transaction->status,
                'created_at'       => $transaction->created_at,
                'updated_at'       => $transaction->updated_at,

                'orders' => [
                    'id'            => $firstOrder->id,
                    'user_id'       => $firstOrder->user_id,
                    'quantity'      => $orders->sum('quantity'),
                    'total_amount'  => $orders->sum('total_amount'),
                    'status'        => $firstOrder->status,
                    'transaction_id' => $firstOrder->transaction_id,
                    'stockist_id'   => $firstOrder->stockist_id,
                    'delivery'      => $firstOrder->delivery,
                    'created_at'    => $firstOrder->created_at,
                    'updated_at'    => $firstOrder->updated_at,

                    'products' => $orders->map(function ($order) {
                        return [
                            'id'            => optional($order->product)->id,
                            'product_name'  => optional($order->product)->product_name,
                            'price'         => optional($order->product)->price,
                            'product_image' => optional($order->product)->product_image,
                            'product_pv'    => optional($order->product)->product_pv,
                            'quantity'      => $order->quantity,
                        ];
                    })->filter()->values(),

                    'stockist' => $firstOrder->stockist
                ]
            ];
        });

        return response()->json([
            'message' => 'Manual purchases retrieved successfully',
            'data'    => $data
        ]);
    }

    public function getUsersInStockist(Request $request, $stockistId)
    {
        $perPage = $request->get('per_page', 30);

        $transactions = Transaction::where('stockist_id', $stockistId)
            ->where(function ($q) {
                $q->where('transaction_type', 'manual_purchase')
                    ->orWhere('transaction_type', 'upgrade_debit')
                    ->orWhere('transaction_type', 'my_registration');
            })
            ->with(['orders.user', 'orders.product'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'transactions_page');

        $transactionsData = $transactions->getCollection()->map(function ($transaction) {
            $orders = $transaction->orders;

            // ✅ Manual purchase case
            if ($transaction->transaction_type === 'manual_purchase' && !$orders->isEmpty()) {
                return [
                    'id'               => $transaction->id,
                    'user_id'          => $transaction->user_id,
                    'transaction_type' => $transaction->transaction_type,
                    'stockist_id'      => $transaction->stockist_id,
                    'amount'           => $transaction->amount,
                    'ref_no'           => $transaction->ref_no,
                    'status'           => $transaction->status,
                    'created_at'       => $transaction->created_at,
                    'updated_at'       => $transaction->updated_at,

                    // ✅ Combine all order info
                    'orders' => [
                        'total_quantity' => $orders->sum('quantity'),
                        'total_amount'   => $orders->sum('total_amount'),
                        'status'         => $orders->first()->status ?? null,
                        'delivery'       => $orders->first()->delivery ?? null,
                        'created_at'     => $orders->first()->created_at ?? null,
                        'updated_at'     => $orders->first()->updated_at ?? null,

                        // ✅ Map all products properly
                        'products' => $orders->filter(fn($order) => $order->product !== null)
                            ->map(function ($order) {
                                $product = $order->product;
                                return [
                                    'id'               => $product->id,
                                    'product_name'     => $product->product_name,
                                    'price'            => $product->price,
                                    'product_image'    => $product->product_image,
                                    'product_pv'       => $product->product_pv,
                                    'product_quantity' => $order->quantity ?? 0,
                                ];
                            })->values(),
                    ]
                ];
            }

            // ✅ Upgrade debit case
            if ($transaction->transaction_type === 'upgrade_debit') {
                $user = \App\Models\User::find($transaction->user_id);
                $plan = $user && $user->plan ? \App\Models\Plan::find($user->plan) : null;
                $planProducts = $plan && $plan->products ? json_decode($plan->products, true) : [];

                return [
                    'id'               => $transaction->id,
                    'user_id'          => $transaction->user_id,
                    'transaction_type' => $transaction->transaction_type,
                    'stockist_id'      => $transaction->stockist_id,
                    'amount'           => $transaction->amount,
                    'ref_no'           => $transaction->ref_no,
                    'status'           => $transaction->status,
                    'created_at'       => $transaction->created_at,
                    'updated_at'       => $transaction->updated_at,

                    'orders' => [
                        'total_amount'   => $transaction->amount,
                        'status'         => 'success',
                        'delivery'       => 'not_applicable',
                        'created_at'     => $transaction->created_at,
                        'updated_at'     => $transaction->updated_at,

                        // ✅ Show all plan products
                        'products' => collect($planProducts)->map(function ($product) {
                            return [
                                'id'               => null,
                                'product_name'     => $product['name'] ?? null,
                                'price'            => null,
                                'product_image'    => null,
                                'product_pv'       => null,
                                'product_quantity' => $product['quantity'] ?? 0,
                            ];
                        })->values(),
                    ]
                ];
            }

            // ✅ My registration case
            if ($transaction->transaction_type === 'my_registration') {
                $user = \App\Models\User::find($transaction->user_id);
                $plan = $user && $user->plan ? \App\Models\Plan::find($user->plan) : null;
                $planProducts = $plan && $plan->products ? json_decode($plan->products, true) : [];

                return [
                    'id'               => $transaction->id,
                    'user_id'          => $transaction->user_id,
                    'transaction_type' => $transaction->transaction_type,
                    'stockist_id'      => $transaction->stockist_id,
                    'amount'           => $transaction->amount,
                    'ref_no'           => $transaction->ref_no,
                    'status'           => $transaction->status,
                    'created_at'       => $transaction->created_at,
                    'updated_at'       => $transaction->updated_at,

                    'orders' => [
                        'total_amount'   => $transaction->amount,
                        'status'         => 'success',
                        'delivery'       => 'pending',
                        'created_at'     => $transaction->created_at,
                        'updated_at'     => $transaction->updated_at,

                        // ✅ Show all plan products for registration
                        'products' => collect($planProducts)->map(function ($product) {
                            $actualProduct = \App\Models\Product::where('product_name', $product['name'] ?? '')
                                ->orWhere('id', $product['id'] ?? 0)
                                ->first();

                            return [
                                'id'               => $actualProduct->id ?? null,
                                'product_name'     => $actualProduct->product_name ?? ($product['name'] ?? null),
                                'price'            => $actualProduct->price ?? null,
                                'product_image'    => $actualProduct->product_image ?? null,
                                'product_pv'       => $actualProduct->product_pv ?? null,
                                'product_quantity' => $product['quantity'] ?? 0,
                            ];
                        })->values(),
                    ]
                ];
            }

            // ✅ Default fallback
            return [
                'id'               => $transaction->id,
                'user_id'          => $transaction->user_id,
                'transaction_type' => $transaction->transaction_type,
                'stockist_id'      => $transaction->stockist_id,
                'amount'           => $transaction->amount,
                'ref_no'           => $transaction->ref_no,
                'status'           => $transaction->status,
                'created_at'       => $transaction->created_at,
                'updated_at'       => $transaction->updated_at,
                'orders'           => null,
            ];
        });

        $transactions->setCollection($transactionsData);

        return response()->json([
            'ok'           => true,
            'transactions' => $transactions,
        ]);
    }


    public function getRepurchase($userId)
    {
        $transactions = Transaction::where('user_id', $userId)
            ->whereIn('transaction_type', [
                'repurchase_bonus',
                'registration_bonus',
                'upline_upgrade_bonus',
                'indirect_bonus',
                'direct_bonus',
                'rank_achievement',
                'fast_start_promo',
                'rank_bonus',
                'binary_pairing_bonus',
                'matching_bonus',
                'milestone_bonus',
                'loyalty_bonus',
                'leadership_bonus',
                'withdraw_earning',
                'bottle_commission',
                'self_upgrade_bonus'
            ])
            ->with(['order.product', 'order.stockist'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        if ($transactions->isEmpty()) {
            return response()->json(['message' => 'No transactions found for this user'], 404);
        }

        return response()->json([
            'message' => 'Transactions retrieved successfully',
            'data' => $transactions
        ]);
    }


    public function upgradePlan(Request $request)
    {
        $validated = $request->validate([
            'user_id'          => 'required|exists:users,id',
            'upgrade_plan_id'  => 'required|exists:plans,id',
            'stockist_id'      => 'nullable|integer',
        ]);

        DB::beginTransaction();

        try {
            $user = User::findOrFail($validated['user_id']);

            $currentPlan = Plan::findOrFail($user->plan);
            $upgradePlan = Plan::findOrFail($validated['upgrade_plan_id']);

            $priceDiff = $upgradePlan->price - $currentPlan->price;
            if ($priceDiff <= 0) {
                throw new \Exception('Invalid upgrade. Upgrade plan must cost more.');
            }

            if ($user->e_wallet < $priceDiff) {
                throw new \Exception('Insufficient e-wallet balance.');
            }

            $user->e_wallet -= $priceDiff;
            $user->total_debit += $priceDiff;
            $user->plan = $upgradePlan->id;
            $user->save();

            $refNo = 'Up-' . strtoupper(Str::random(10));
            $upgradeTransaction =  Transaction::create([
                'user_id'          => $user->id,
                'amount'           => $priceDiff,
                'transaction_type' => 'upgrade_debit',
                'status'           => 'success',
                'ref_no'           => $refNo,
                'stockist_id'      => $validated['stockist_id']
            ]);

            $pvDiff = $upgradePlan->point_value - $currentPlan->point_value;

            if ($pvDiff > 0) {
                $user->personal_pv += $pvDiff;
                $user->save();

                $selfBonus = $pvDiff * 0.30 * 600; // 30% of PV difference × 600
                $user->earning_wallet += $selfBonus;
                $user->save();

                // Record self upgrade bonus transaction
                $refNoSelf = 'SELF-UPG-' . strtoupper(Str::random(10));
                Transaction::create([
                    'user_id'          => $user->id,
                    'amount'           => $selfBonus,
                    'transaction_type' => 'self_upgrade_bonus',
                    'status'           => 'success',
                    'ref_no'           => $refNoSelf,
                ]);

                $bonusStructure = [
                    2 => [2 => 0.02],
                    3 => [2 => 0.03],
                    4 => [2 => 0.03, 3 => 0.02],
                    5 => [2 => 0.04, 3 => 0.02],
                    6 => [2 => 0.03, 3 => 0.02, 4 => 0.01],
                    7 => [2 => 0.05, 3 => 0.03, 4 => 0.05],
                ];

                $currentSponsorId = Referral::where('user_id', $user->id)->value('sponsor_id');

                for ($level = 1; $level <= 5 && $currentSponsorId; $level++) {
                    $sponsor = User::find($currentSponsorId);
                    if (!$sponsor) break;
                    if ($sponsor->enabled != 1) break;

                    $bonusAmount = 0;

                    if ($level === 1) {
                        $bonusAmount = $pvDiff * 0.3;
                    } else {
                        $sponsorPlanId = $sponsor->plan;
                        $bonusPercent = $bonusStructure[$sponsorPlanId][$level] ?? null;

                        if (!$bonusPercent) {
                            $currentSponsorId = Referral::where('user_id', $sponsor->id)->value('sponsor_id');
                            continue;
                        }

                        $bonusAmount = $pvDiff * $bonusPercent;
                    }

                    $sponsor->personal_pv += $bonusAmount;
                    $sponsor->earning_wallet += $bonusAmount * 600;
                    $sponsor->save();

                    $refNo = 'upp-' . strtoupper(Str::random(10));
                    Transaction::create([
                        'user_id'          => $sponsor->id,
                        'amount'           => $bonusAmount * 600,
                        'transaction_type' => 'upline_upgrade_bonus',
                        'status'           => 'success',
                        'ref_no'           => $refNo,
                    ]);

                    $currentSponsorId = Referral::where('user_id', $sponsor->id)->value('sponsor_id');
                }
            }

            if (!empty($upgradePlan->products)) {
                $planProducts = json_decode($upgradePlan->products, true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new \Exception('Invalid products JSON format in plan.');
                }

                if (is_array($planProducts)) {
                    foreach ($planProducts as $item) {
                        $product = \App\Models\Product::where('product_name', $item['name'])->first();

                        if (!$product) {
                            continue;
                        }

                        $productPrice = floatval($product->price);
                        $quantity = intval($item['quantity'] ?? 1);
                        $totalAmount = $productPrice * $quantity;

                        $order = \App\Models\Order::create([
                            'user_id'       => $user->id,
                            'product_id'    => $product->id,
                            'quantity'      => $quantity,
                            'total_amount'  => $totalAmount,
                            'status'        => 'success',
                            'delivery'      => 'pending',
                            'transaction_id' => $upgradeTransaction->id,
                            'stockist_id'  => $upgradeTransaction->stockist_id,
                        ]);
                    }
                }
            }




            DB::commit();
            // logActivity('Plan_upgrade', "User successfully upgraded to another plan");

            return response()->json(['message' => 'Plan upgraded successfully']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Failed to upgrade plan',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
