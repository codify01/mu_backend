<?php

namespace App\Http\Controllers;

use App\Models\Stockist;
use App\Models\Transaction;
use App\Models\Registration;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Models\Product;
use Illuminate\Http\Request;
use App\Models\Referral;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\StockistProduct;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use PgSql\Lob;

class StockistController extends Controller
{

    public function enableStockist(Request $request, $userId)
    {
        if (!$request->user() || $request->user()->role !== 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'stockist_plan' => 'required|in:mini_owner,max_owner',
            'stockist_location' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = User::find($userId);
        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $plan = Plan::find($user->plan);

        if (!$plan || strtolower($plan->name) !== 'legend') {
            return response()->json([
                'message' => 'User must be on the Legend plan before becoming a stockist.'
            ], 400);
        }

        // Stockist Plans
        $stockistPlans = [
            'mini_owner' => ['price' => 2500000, 'percent' => 0.1],
            'max_owner'  => ['price' => 10000000, 'percent' => 0.035],
        ];

        if (!isset($stockistPlans[$request->stockist_plan])) {
            return response()->json(['message' => 'Invalid stockist plan'], 422);
        }

        // ✅ Update user as stockist
        $user->stockist_enabled = 1;
        // $user->stockist_active = 'active';
        $user->stockist_plan = $request->stockist_plan;
        $user->stockist_location = $request->stockist_location;
        $user->save();

        // ✅ Add default products for new stockist
        $defaultProducts = [
            '750ml Cinnamon Herbal Extract',
            '500ml Armor Herbal Extract',
        ];

        foreach ($defaultProducts as $productName) {
            StockistProduct::updateOrCreate(
                ['user_id' => $user->id, 'product_name' => $productName],
                ['total_in_stock' => 0, 'total_sold' => 0]
            );
        }

        // ✅ Get plan price
        $planPrice = $stockistPlans[$request->stockist_plan]['price'];

        // ✅ Get first level sponsor
        $sponsorId = Referral::where('user_id', $user->id)->value('sponsor_id');

        if ($sponsorId) {
            $sponsor = User::find($sponsorId);
            if ($sponsor && $sponsor->enabled == 1) {
                $refNo = 'STO-' . strtoupper(Str::random(10));

                // ✅ Only level 1 gets 3%
                $bonusPercent = 0.04; // 3%
                $bonus = $planPrice * $bonusPercent;

                $sponsor->earning_wallet += $bonus;
                $sponsor->save();

                Transaction::create([
                    'user_id' => $sponsor->id,
                    'transaction_type' => 'stockist_referral_bonus',
                    'amount' => $bonus,
                    'status' => 'success',
                    'ref_no' => $refNo,
                ]);
            }
        }

        return response()->json([
            'message' => 'Stockist enabled and sponsor bonus distributed successfully',
            'user' => $user
        ]);
    }

    public function upgradeStockist(Request $request, $userId)
    {
        if (!$request->user() || $request->user()->role !== 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'new_plan'          => 'sometimes|required|in:mini_owner,max_owner',
            'stockist_location' => 'sometimes|required|string'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = User::find($userId);
        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        // Stockist Plans in order (lowest to highest)
        $stockistPlans = [
            'max_owner'  => ['price' => 10000000,  'percent' => 0.035, 'rank' => 2],
            'mini_owner'     => ['price' => 2500000,  'percent' => 0.05,  'rank' => 1],
        ];

        $currentPlan = $user->stockist_plan;
        $upgradeCost = 0;
        $message = "Stockist updated successfully.";

        // ✅ If plan is provided, process upgrade
        if ($request->has('new_plan')) {
            $newPlan = $request->new_plan;

            // Ensure current plan exists
            if (!isset($stockistPlans[$currentPlan])) {
                return response()->json(['message' => 'User does not currently have a valid stockist plan'], 422);
            }

            // Ensure upgrade is to a higher plan
            if ($stockistPlans[$newPlan]['rank'] <= $stockistPlans[$currentPlan]['rank']) {
                return response()->json(['message' => 'Upgrade must be to a higher plan'], 422);
            }

            // Calculate upgrade cost
            $upgradeCost = $stockistPlans[$newPlan]['price'] - $stockistPlans[$currentPlan]['price'];

            // Update plan
            $user->stockist_plan = $newPlan;
            $message = "User upgraded from {$currentPlan} to {$newPlan} successfully. Bonuses distributed.";

            // Bonus Percentages per level
            $bonusStructure = [
                1 => 0.05,   // Level 1 sponsor gets 5%
                2 => 0.02,   // Level 2 sponsor gets 2%
                3 => 0.015,  // Level 3 sponsor gets 1.5%
                4 => 0.01,   // Level 4 sponsor gets 1%
                5 => 0.005,  // Level 5 sponsor gets 0.5%
            ];

            // Find first sponsor
            $currentSponsorId = Referral::where('user_id', $user->id)->value('sponsor_id');

            for ($level = 1; $level <= 5 && $currentSponsorId; $level++) {
                $sponsor = User::find($currentSponsorId);
                if (!$sponsor) break;
                if ($sponsor->enabled != 1) break;

                $refNo = 'UPG-' . strtoupper(Str::random(10));
                $bonusPercent = $bonusStructure[$level] ?? 0;
                $bonus = $upgradeCost * $bonusPercent;

                $sponsor->earning_wallet += $bonus;
                $sponsor->save();

                Transaction::create([
                    'user_id' => $sponsor->id,
                    'transaction_type' => 'stockist_upgrade_bonus',
                    'amount' => $bonus,
                    'status' => 'success',
                    'ref_no' => $refNo,
                ]);

                // Move to next sponsor
                $currentSponsorId = Referral::where('user_id', $sponsor->id)->value('sponsor_id');
            }
        }

        // ✅ If location is provided, update it
        if ($request->has('stockist_location')) {
            $user->stockist_location = $request->stockist_location;
        }

        $user->save();

        return response()->json([
            'message'      => $message,
            'upgrade_cost' => $upgradeCost,
            'user'         => $user
        ]);
    }


    public function getUsersInStockist(Request $request, $stockistId)
    {
        $perPage = $request->get('per_page', 30);

        // ✅ Fetch only manual_purchase and upgrade_debit transactions for the stockist
        $transactions = Transaction::where('stockist_id', $stockistId)
            ->where(function ($q) {
                $q->where('transaction_type', 'manual_purchase')
                    ->orWhere('transaction_type', 'upgrade_debit');
            })
            ->with(['orders.user', 'orders.product'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'transactions_page');

        // ✅ Transform transactions safely
        $transactionsData = $transactions->getCollection()->map(function ($transaction) {
            $orders = $transaction->orders;

            // ✅ If it's manual_purchase
            if ($transaction->transaction_type === 'manual_purchase' && !$orders->isEmpty()) {
                $firstOrder = $orders->first();

                // ✅ Fetch user details
                $user = User::find($transaction->user_id);

                return [
                    'id'               => $transaction->id,
                    'user_id'          => $transaction->user_id,
                    'user'          => $user,
                    'transaction_type' => $transaction->transaction_type,
                    'stockist_id'      => $transaction->stockist_id,
                    'amount'           => $transaction->amount,
                    'ref_no'           => $transaction->ref_no,
                    'status'           => $transaction->status,
                    'created_at'       => $transaction->created_at,
                    'updated_at'       => $transaction->updated_at,

                    'orders' => [
                        'id'             => $firstOrder->id ?? null,
                        'user_id'        => $firstOrder->user_id ?? null,
                        'quantity'       => $orders->sum('quantity'),
                        'total_amount'   => $orders->sum('total_amount'),
                        'status'         => $firstOrder->status ?? null,
                        'transaction_id' => $firstOrder->transaction_id ?? null,
                        'stockist_id'    => $firstOrder->stockist_id ?? null,
                        'delivery'       => $firstOrder->delivery ?? null,
                        'created_at'     => $firstOrder->created_at ?? null,
                        'updated_at'     => $firstOrder->updated_at ?? null,

                        'products' => $orders->filter(function ($order) {
                            return $order->product !== null;
                        })->map(function ($order) {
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

            if ($transaction->transaction_type === 'upgrade_debit') {
                // ✅ Fetch user details
                $user = User::find($transaction->user_id);

                // ✅ Fetch plan details
                $plan = $user && $user->plan ? \App\Models\Plan::find($user->plan) : null;
                $planProducts = $plan && $plan->products ? json_decode($plan->products, true) : [];

                // ✅ Fetch the related order
                $order = \App\Models\Order::where('transaction_id', $transaction->id)->first();

                // ✅ Set delivery safely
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

                    // ✅ User details from users table
                    'user' => [
                        'id'         => $user->id ?? null,
                        'username'       => $user->username ?? null,
                        'username'   => $user->username ?? null,
                        'email'      => $user->email ?? null,
                        'phone'      => $user->phone ?? null,
                        'plan_name'  => $plan->name ?? null,
                    ],

                    // ✅ Order details (with ID, delivery, etc.)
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

                        // ✅ All products included in the plan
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


            // ✅ Default fallback if nothing matches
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
            'ok'            => true,
            'transactions'  => $transactions
        ]);
    }



    public function updateStockistProducts(Request $request, $userId)
    {
        $validator = Validator::make($request->all(), [
            'products' => 'required|array',
            'products.*.product_name' => 'required|string',
            'products.*.quantity' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        foreach ($request->products as $productData) {
            StockistProduct::updateOrCreate(
                [
                    'user_id' => $userId,
                    'product_name' => $productData['product_name'],
                ],
                [
                    // if product exists, add to stock; if not, set stock
                    'total_in_stock' => DB::raw("total_in_stock + {$productData['quantity']}"),
                    'total_sold' => 0, // only set when inserting new
                ]
            );
        }

        return response()->json(['message' => 'Stock updated successfully']);
    }

    public function getStockistProducts($stockistId)
    {
        $user = User::find($stockistId);

        if (!$user || !$user->stockist_enabled) {
            return response()->json([
                'ok' => false,
                'message' => 'Stockist not found or not enabled.'
            ], 404);
        }

        // Fetch all stockist products
        $products = StockistProduct::where('user_id', $stockistId)
            ->select('product_name', 'total_in_stock', 'total_sold')
            ->get();

        return response()->json([
            'ok'       => true,
            'stockist' => [
                'id'       => $user->id,
                'name'     => $user->username,
                'balance'  => $user->stockist_balance,
                'plan'     => $user->stockist_plan,
                'location' => $user->stockist_location,
            ],
            'products' => $products
        ]);
    }

    public function confirmOrder($orderId)
    {
        // Find the order
        $order = Order::find($orderId);

        if (!$order) {
            return response()->json([
                'ok' => false,
                'message' => 'Order not found.'
            ], 404);
        }

        // Stockist fixed bonus per quantity
        $stockistBonusRates = [
            'max_owner'  => 1260,
            'mini_owner' => 980,
        ];

        // Get the stockist user
        $stockistId = $order->stockist_id;
        $user = User::find($stockistId);

        if (!$user || !$user->stockist_plan) {
            return response()->json([
                'ok' => false,
                'message' => 'Stockist plan is missing for this user'
            ], 422);
        }

        // Normalize the stockist plan string
        $planKey = strtolower($user->stockist_plan);

        if (!isset($stockistBonusRates[$planKey])) {
            return response()->json([
                'ok' => false,
                'message' => "Invalid stockist plan: {$user->stockist_plan}"
            ], 422);
        }

        // ✅ Fetch all orders with the same transaction_id
        $orders = Order::where('transaction_id', $order->transaction_id)->get();

        $totalBonus = 0;

        foreach ($orders as $item) {
            $product = Product::find($item->product_id);
            if (!$product) {
                return response()->json([
                    'ok' => false,
                    'message' => "Product with ID {$item->product_id} not found."
                ], 404);
            }

            // ✅ Check stock availability
            $stockistProduct = StockistProduct::where('user_id', $user->id)
                ->where('product_name', $product->product_name)
                ->first();

            if (!$stockistProduct) {
                return response()->json([
                    'ok' => false,
                    'message' => "This stockist does not have {$product->product_name} in stock."
                ], 422);
            }

            // Ensure stock is enough before confirming
            $available = $stockistProduct->total_in_stock - $stockistProduct->total_sold;
            if ($available < $item->quantity) {
                return response()->json([
                    'ok' => false,
                    'message' => "Insufficient stock for {$product->product_name}. Only {$available} left."
                ], 422);
            }

            // ✅ Mark order as picked
            $item->delivery = 'picked';
            $item->save();

            // ✅ Update total_sold
            $stockistProduct->increment('total_sold', $item->quantity);

            // ✅ Calculate fixed bonus based on plan
            $rate   = $stockistBonusRates[$planKey];
            $bonus  = $item->quantity * $rate;
            $totalBonus += $bonus;
        }

        // ✅ Update stockist balance once for total bonus
        $user->stockist_balance = ($user->stockist_balance ?? 0) + $totalBonus;
        $user->save();

        // Record transaction
        $refNo = 'STO-' . strtoupper(Str::random(10));
        Transaction::create([
            'user_id'          => $user->id,
            'transaction_type' => 'stockist_bonus',
            'amount'           => $totalBonus,
            'status'           => 'success',
            'ref_no'           => $refNo,
        ]);


        $commissionUsers = [
            'admin'          => 3000,
            'ceo'            => 2600,
            'bamitale'       => 1900,
            'sunmencethedev' => 200,
        ];

        foreach ($orders as $orderItem) {
            $quantity = $orderItem->quantity;

            foreach ($commissionUsers as $username => $amountPerUnit) {
                $commissionUser = User::where('username', $username)->first();

                if ($commissionUser) {
                    $totalCommission = $amountPerUnit * $quantity;
                    $ref = 'BOT-' . strtoupper(Str::random(10));

                    // ✅ Create transaction record
                    Transaction::create([
                        'user_id'          => $commissionUser->id,
                        'transaction_type' => 'bottle_commission',
                        'amount'           => $totalCommission,
                        'status'           => 'success',
                        'ref_no'           => $ref,
                    ]);

                    // ✅ Update user's total credit or balance
                    $commissionUser->earning_wallet = ($commissionUser->earning_wallet ?? 0) + $totalCommission;
                    $commissionUser->save();
                }
            }
        }


        return response()->json([
            'ok'      => true,
            'message' => 'Order confirmed and marked as picked. Bonuses added.',
            'orders'  => $orders,
            'bonus'   => $totalBonus,
            'plan'    => $user->stockist_plan
        ]);
    }

    public function index(Request $request)
    {
        try {
            $users = User::where('stockist_enabled', 1)
                ->latest()
                ->get();

            if ($users->isEmpty()) {
                return response()->json([
                    'message' => 'No data found',
                    'data' => []
                ], 200);
            }

            return response()->json([
                'success' => true,
                'data' => $users
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve users',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    public function forStockist(Request $request, User $user)
    {
        $perPage = (int) $request->get('per_page', 15);

        $transactions = $user->transactions()
            ->whereIn('transaction_type', ['stockist_bonus', 'stockist_cashback'])
            ->with('stockist')
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'ok' => true,
            'data' => $transactions,
        ]);
    }


    public function getBottleCommissions(Request $request)
    {
        $perPage = $request->get('per_page', 30);

        $commissions = \App\Models\Transaction::where('transaction_type', 'bottle_commission')
            ->select('user_id', DB::raw('SUM(amount) as total_amount'), DB::raw('COUNT(*) as total_transactions'))
            ->groupBy('user_id')
            ->orderByDesc('total_amount')
            ->paginate($perPage);

        $commissions->getCollection()->transform(function ($summary) {
            $user = \App\Models\User::find($summary->user_id);

            // Fetch orders that are likely to have caused commissions:
            // - orders where delivery = 'picked'
            // - and where the order relates to this user (search common columns: user_id, stockist_id),
            //   also include orders whose transaction references this user
            $orders = \App\Models\Order::with(['product', 'transaction'])
                ->where('delivery', 'picked')
                ->where(function ($q) use ($summary) {
                    $q->where('user_id', $summary->user_id)
                        ->orWhere('stockist_id', $summary->user_id)
                        ->orWhereHas('transaction', function ($q2) use ($summary) {
                            $q2->where('user_id', $summary->user_id);
                        });
                })
                ->get();

            // Build product list from orders, removing orders without a product
            // Then aggregate quantities by product_id (sum duplicates)
            $productsGrouped = $orders
                ->filter(fn($o) => $o->product !== null)
                ->groupBy(fn($o) => $o->product->id);

            $productsAggregated = $productsGrouped->map(function ($group, $productId) {
                $firstOrder = $group->first();
                $product = $firstOrder->product;

                return [
                    'product_id'   => (int) $productId,
                    'product_name' => $product->product_name ?? $product->name ?? null,
                    'quantity'     => (int) $group->sum('quantity'),
                ];
            })->values();

            // Get bottle commission transactions for this user
            $bottleCommissions = \App\Models\Transaction::where('user_id', $summary->user_id)
                ->where('transaction_type', 'bottle_commission')
                ->get()
                ->map(function ($txn) use ($productsAggregated) {
                    return [
                        'amount'   => (float) $txn->amount,
                        'ref_no'   => $txn->ref_no,
                        'date'     => $txn->created_at->toDateTimeString(),
                        'products' => $productsAggregated,
                    ];
                });

            return [
                'user_id'            => $summary->user_id,
                'total_amount'       => (float) $summary->total_amount,
                'total_transactions' => (int) $summary->total_transactions,
                'user'               => [
                    'username' => $user->username ?? null,
                    'email'    => $user->email ?? null,
                    'mobile'   => $user->mobile ?? null,
                ],
                'bottle_commission'  => $bottleCommissions,
            ];
        });

        return response()->json([
            'ok'          => true,
            'commissions' => $commissions,
        ]);
    }


    public function getRegStockist(Request $request, $stockistId)
    {
        $perPage = $request->get('per_page', 30);

        // Registrations
        $registrations = Transaction::whereIn('transactions.transaction_type', ['my_registration'])
            ->whereHas('user', function ($query) use ($stockistId) {
                $query->where('stockist', $stockistId);
            })
            ->with([
                'user', // eager load user details
                'user.plan', // eager load user's plan
                'orders.product' // eager load products for orders
            ])
            ->orderBy('transactions.created_at', 'desc')
            ->paginate(
                $perPage,
                ['*'],
                'registrations_page'
            );

        $registrationsData = $registrations->getCollection()->map(function ($transaction) {
            $orders = $transaction->orders;

            if ($orders == null || $orders->isEmpty() || $orders->first() == null || $orders->first()->product == null || $orders == []) {
                $orders = $transaction->orders;
            }

            $firstOrder = $orders->first();

            // get user info
            $user = User::find($transaction->user_id);

            return [
                'id'               => $transaction->id,
                'user'          => $user,
                'transaction_type' => $transaction->transaction_type,
                'stockist_id'      => $transaction->stockist_id,
                'amount'           => $transaction->amount,
                'ref_no'           => $transaction->ref_no,
                'status'           => $transaction->status,
                'created_at'       => $transaction->created_at,
                'updated_at'       => $transaction->updated_at,

                'orders' => [
                    'id'             => $firstOrder->id ?? null,
                    'user_id'        => $firstOrder->user_id ?? null,
                    'quantity'       => $orders->sum('quantity'),
                    'total_amount'   => $orders->sum('total_amount'),
                    'status'         => $firstOrder->status ?? null,
                    'transaction_id' => $firstOrder->transaction_id ?? null,
                    'stockist_id'    => $firstOrder->stockist_id ?? null,
                    'delivery'       => $firstOrder->delivery ?? null,
                    'created_at'     => $firstOrder->created_at ?? null,
                    'updated_at'     => $firstOrder->updated_at ?? null,

                    'products' => $orders->filter(function ($order) {
                        return $order->product !== null;
                    })->map(function ($order) {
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
        });
        $registrations->setCollection($registrationsData);

        return response()->json([
            'success'            => true,
            'registrations' => $registrations
        ]);
    }




    // public function confirmRegistration($registrationId)
    // {
    //     // 1. Find the registration
    //     $registration = Registration::find($registrationId);

    //     if (!$registration) {
    //         return response()->json([
    //             'ok' => false,
    //             'message' => 'Registration not found.'
    //         ], 404);
    //     }

    //     // 2. Find the transaction for this registration
    //     $transaction = Transaction::find($registration->transaction_id);

    //     if (!$transaction) {
    //         return response()->json([
    //             'ok' => false,
    //             'message' => 'Transaction not found for this registration.'
    //         ], 404);
    //     }

    //     // 3. Find the registered user (the one who did this registration)
    //     $registeredUser = User::find($transaction->user_id);

    //     if (!$registeredUser) {
    //         return response()->json([
    //             'ok' => false,
    //             'message' => 'User not found for this transaction.'
    //         ], 404);
    //     }

    //     // 4. Get the plan details of the registered user
    //     $plan = Plan::find($registeredUser->plan); // assuming "plan" column = plan_id
    //     if (!$plan) {
    //         return response()->json([
    //             'ok' => false,
    //             'message' => 'Plan not found for this user.'
    //         ], 404);
    //     }

    //     // 5. Stockist Plans (with percentages)
    //     $stockistPlans = [
    //         'grand_imperial'     => ['price' => 20000000, 'percent' => 0.10],
    //         'imperial_stockist'  => ['price' => 12000000, 'percent' => 0.08],
    //         'royal_stockist'     => ['price' => 6000000,  'percent' => 0.05],
    //         'prestige_stockist'  => ['price' => 3000000,  'percent' => 0.035],
    //     ];

    //     // 6. Get the stockist user from registeredUser->stockist
    //     $stockist = User::find($registeredUser->stockist);

    //     if (!$stockist) {
    //         return response()->json([
    //             'ok' => false,
    //             'message' => 'Stockist not found for this user.'
    //         ], 404);
    //     }

    //     if (!$stockist->stockist_plan) {
    //         return response()->json([
    //             'ok' => false,
    //             'message' => 'Stockist plan is missing for this user'
    //         ], 422);
    //     }

    //     $planKey = strtolower($stockist->stockist_plan);

    //     if (!isset($stockistPlans[$planKey])) {
    //         return response()->json([
    //             'ok' => false,
    //             'message' => "Invalid stockist plan: {$stockist->stockist_plan}"
    //         ], 422);
    //     }

    //     // 7. Prevent double confirmation
    //     if ($registration->delivery_status === 'picked') {
    //         return response()->json([
    //             'ok' => false,
    //             'message' => 'Registration already confirmed.'
    //         ], 409);
    //     }

    //     // 8. Update registration delivery status
    //     $registration->delivery_status = 'picked';
    //     $registration->save();

    //     // 9. Calculate bonus
    //     $percent = $stockistPlans[$planKey]['percent'];
    //     $totalPv = $plan->point_value; // plan PV from plans table
    //     $bonus   = ($percent * $totalPv) * 600;

    //     // 10. Update stockist balance
    //     $stockist->stockist_balance = ($stockist->stockist_balance ?? 0) + $bonus;
    //     $stockist->save();

    //     // 11. Record stockist bonus transaction
    //     $refNo = 'REG-STO-' . strtoupper(Str::random(10));
    //     Transaction::create([
    //         'user_id'          => $stockist->id,
    //         'transaction_type' => 'stockist_bonus',
    //         'amount'           => $bonus,
    //         'status'           => 'success',
    //         'ref_no'           => $refNo,
    //         'stockist_id'      => $stockist->id,
    //     ]);

    //     // 12. Return response
    //     return response()->json([
    //         'ok'      => true,
    //         'message' => 'Registration confirmed. Bonus added to stockist.',
    //         'registration'    => $registration,
    //         'bonus'           => $bonus,
    //         'user_plan'       => $plan->name,
    //         'stockist_plan'   => $stockist->stockist_plan,
    //         'stockist_balance'=> $stockist->stockist_balance,
    //     ]);
    // }





}