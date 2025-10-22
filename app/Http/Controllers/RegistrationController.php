<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\StepFourRequest;
use App\Models\RegistrationSession;
use App\Http\Requests\StepOneRequest;
use App\Http\Requests\StepTwoRequest;
use App\Http\Requests\StepThreeRequest;
use App\Mail\RegistrationMail;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Referral;
use App\Models\Registration;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class RegistrationController extends Controller
{
    protected $referralService;

    public function __construct(ReferralService $referralService)
    {
        $this->referralService = $referralService;
    }

    public function stepOne(StepOneRequest $request)
    {
        $sessionId = Str::uuid();

        RegistrationSession::create([
            'session_id' => $sessionId,
            'data' => [],
            'current_step' => 1
        ]);

        $session = $this->getSession($sessionId);

        if (!$session) {
            return $this->errorResponse('Invalid session', 404);
        }

        if ($session->current_step > 1) {
            return $this->errorResponse('Step 1 already completed', 400);
        }

        $data = $session->data;
        $data['step_1'] = $request->validated();

        $session->update([
            'data' => $data,
            'current_step' => 2
        ]);

        $plan = Plan::find($data['step_1']['plan'] ?? null);
        $sponsor = User::find($data['step_1']['sponsor'] ?? null);
        $placement = User::find($data['step_1']['placement'] ?? null);
        $leg = $data['step_1']['leg'] ?? null;

        return $this->successResponse('Step 1 completed successfully', [
            'session_id' => $sessionId,
            'current_step' => 2,
            'data' => [
                'plan' => $plan,
                'sponsor' => $sponsor,
                'placement' => $placement,
                'leg' => $leg,
            ]
        ]);
    }

    public function stepTwo(StepTwoRequest $request)
    {
        $sessionId = $request->header('X-Session-ID');
        $session = $this->getSession($sessionId);

        if (!$session) {
            return $this->errorResponse('Invalid session', 404);
        }

        if ($session->current_step != 2) {
            return $this->errorResponse('Complete previous steps first', 400);
        }

        $data = $session->data;
        $data['step_2'] = $request->validated();

        $session->update([
            'data' => $data,
            'current_step' => 3
        ]);

        return $this->successResponse('Step 2 completed successfully', [
            'current_step' => 3,
            'data' => $data['step_2']
        ]);
    }

    public function stepThree(StepThreeRequest $request)
    {
        $sessionId = $request->header('X-Session-ID');
        $session = $this->getSession($sessionId);

        if (!$session) {
            return $this->errorResponse('Invalid session', 404);
        }

        if ($session->current_step != 3) {
            return $this->errorResponse('Complete previous steps first', 400);
        }

        $data = $session->data;
        $data['step_3'] = $request->validated();

        $session->update([
            'data' => $data,
            'current_step' => 4
        ]);

        return $this->successResponse('Step 3 completed successfully', [
            'current_step' => 4,
            'data' => $data['step_3']
        ]);
    }

    public function getSessionData(Request $request)
    {
        $sessionId = $request->header('X-Session-ID');
        $session = $this->getSession($sessionId);

        if (!$session) {
            return $this->errorResponse('Invalid session', 404);
        }

        return $this->successResponse('Session data retrieved', [
            'session_id' => $session->session_id,
            'current_step' => $session->current_step,
            'data' => $session->data
        ]);
    }

    public function overview(Request $request)
    {
        $sessionId = $request->header('X-Session-ID');
        $session = $this->getSession($sessionId);

        if (!$session) {
            return $this->errorResponse('Invalid session', 404);
        }

        if ($session->current_step < 4) {
            return $this->errorResponse('Complete all previous steps first', 400);
        }

        $plan = Plan::find($session->data['step_1']['plan'] ?? null);
        $sponsor = User::find($session->data['step_1']['sponsor'] ?? null);
        $placement = User::find($session->data['step_1']['placement'] ?? null);
        $leg = $session->data['step_1']['leg'] ?? null;

        $session->update(['current_step' => 5]);

        return $this->successResponse('Registration overview', [
            'current_step' => 5,
            'data' => [
                $session->data,
                'plan' => $plan,
                'sponsor' => $sponsor,
                'placement' => $placement,
                'leg' => $leg,
            ],
        ]);
    }

    public function initiatePaystackRegistration(Request $request)
    {
        $sessionId = $request->header('X-Session-ID');
        $lockKey = 'registration_lock_' . $sessionId;
        $lock = Cache::lock($lockKey, 30);

        if (!$lock->get()) {
            return $this->errorResponse('Registration already in progress', 409);
        }

        try {
            return $this->processRegistration($request);
        } finally {
            $lock->release();
        }
    }

    private function processRegistration(Request $request)
    {
        $session = $this->validateSession($request);
        if (!$session) {
            return $this->errorResponse('Invalid session', 404);
        }

        $plan = Plan::find($session->data['step_1']['plan'] ?? null);
        if (!$plan) {
            return $this->errorResponse('Plan not found', 404);
        }

        $user = $request->user();
        $amount = (float) $plan->price;

        if ($amount > $user->e_wallet) {
            return $this->errorResponse('Insufficient balance', 419);
        }

        // Check uniqueness before transaction
        if ($this->checkDuplicate($session->data)) {
            return $this->errorResponse('Email or username already exists', 422);
        }

        try {
            return DB::transaction(function () use ($user, $amount, $plan, $session) {
                if (!isset($session->data['step_3']) || !isset($session->data['step_3']['username'])) {
                    throw new \Exception('Username is required. Please complete step 4 before payment initialization.');
                }
                if (!isset($session->data['step_2']) || !isset($session->data['step_2']['email'])) {
                    throw new \Exception('Email is required. Please complete step 3 before payment initialization.');
                }

                $username = $session->data['step_3']['username'];
                $email = $session->data['step_2']['email'];

                $usernameExists = DB::table('users')
                    ->where('username', $username)
                    ->lockForUpdate()
                    ->exists();

                $emailExists = DB::table('users')
                    ->where('email', $email)
                    ->lockForUpdate()
                    ->exists();

                if ($usernameExists || $emailExists) {
                    throw new \Exception('Username or email already exists');
                }

                // Create user (initially disabled)
                $newUser = $this->createUser($session->data);
                $newUser->personal_pv = ($newUser->personal_pv ?? 0) + $plan->point_value;
                $newUser->save();




                // Create referral chain
                $referralId = $this->createReferralChain($newUser, $session->data);

                // Process payment and complete registration
                $reference = $this->processWalletPayment($user, $amount, $plan, $newUser);

                $stockistId = $newUser->stockist ?? null;


                // Create transaction
                $transaction = Transaction::create([
                    'user_id' => $newUser->id,
                    'amount' => $amount,
                    'transaction_type' => 'my_registration',
                    'ref_no' => (string) 'MY_REG_' . Str::uuid(),
                    'status' => 'success',
                    'stockist_id' => $stockistId
                ]);

                $order = $this->purchaseProducts($newUser, $newUser->stockist, $plan, $transaction);

                // Create registration record
                Registration::create([
                    'transaction_id' => $transaction->id,
                    'amount' => $amount,
                    'plan_id' => $plan->id,
                    'referral_id' => $referralId
                ]);

                // Clean up session
                $session->delete();

                return $this->successResponse('Registration completed successfully', [
                    'reference' => $reference,
                    'message' => 'Account created and enabled successfully'
                ]);
            });
        } catch (\Exception $e) {
            return $this->errorResponse('Registration failed: ' . $e->getMessage(), 500);
        }
    }

    // Pay for Registration via Wallet
    private function processWalletPayment(User $user, float $amount, Plan $plan, User $newUser): string
    {
        $reference = 'REG_' . Str::uuid();

        // Update user wallet
        $user->decrement('e_wallet', $amount);
        $user->increment('total_debit', $amount);

        // Create transaction
        Transaction::create([
            'user_id' => $user->id,
            'amount' => $amount,
            'transaction_type' => 'registration',
            'ref_no' => $reference,
            'status' => 'success',
        ]);

        // Enable account
        $newUser->enabled = 1;
        $newUser->save();

        // Distribute bonuses
        $this->distributeReferralBonuses($newUser, $plan);

        return $reference;
    }


    //  // // Distribute referral bonuses

    private function distributeReferralBonuses(User $newUser, Plan $plan): void
    {
        $pointValue = (int) $plan->point_value;
        $exchangeRate = env('EXCHANGE_RATE', 600);
        $referrals = Referral::where('user_id', $newUser->id)->get();

        foreach ($referrals as $referral) {
            $sponsor = User::find($referral->sponsor_id);
            if (!$sponsor || !$sponsor->enabled) {
                continue;
            }

            if ($referral->level === 1) {
                // Direct bonus: 30% of point value
                $directPv = $pointValue * 0.30;
                $bonus = round($directPv * $exchangeRate);

                $sponsor->increment('earning_wallet', $bonus);
                $sponsor->increment('total_pv', $directPv);

                $this->createBonusTransaction($sponsor->id, $bonus, 'direct_bonus');
            } else {
                // ✅ FIXED: Use new user's plan
                $sponsorPlan = Plan::find($newUser->plan);

                if (!$sponsorPlan) {
                    continue;
                }

                $rate = $this->getIndirectBonusRate($sponsorPlan->name, $referral->level);

                if ($rate > 0) {
                    $bonus = round($pointValue * $rate * $exchangeRate);
                    $bonusPv = $pointValue * $rate;

                    $sponsor->increment('earning_wallet', $bonus);
                    $sponsor->increment('total_pv', $bonusPv);

                    $this->createBonusTransaction($sponsor->id, $bonus, 'indirect_bonus');
                }
            }
        }
    }

    private function createReferralChain(User $user, array $sessionData): int
    {
        $sponsorId = $sessionData['step_1']['sponsor'] ?? null;
        $placementId = $sessionData['step_1']['placement'] ?? null;
        $leg = $sessionData['step_1']['leg'] ?? null;

        if (!$sponsorId) {
            throw new \Exception('Sponsor ID is required');
        }

        // Find placement if not provided
        if (!$placementId) {
            $placement = $this->referralService->findBestPlacement($sponsorId);
            $placementId = $placement['placement_id'];
            $leg = $placement['leg'];
        }

        // Create direct referral
        $directReferral = Referral::create([
            'user_id' => $user->id,
            'sponsor_id' => $sponsorId,
            'placement_id' => $placementId,
            'leg' => $leg,
            'level' => 1
        ]);

        // Create indirect referrals
        $this->createIndirectReferrals($user->id, $sponsorId, $placementId, $leg);

        return $directReferral->id;
    }

    private function createIndirectReferrals(int $userId, int $currentSponsorId, int $placementId, string $leg): void
    {
        $level = 2;
        $user = User::find($userId);

        if (!$user) {
            return;
        }

        $plan = Plan::find($user->plan);

        if (!$plan) {
            return;
        }

        $maxLevel = $this->getIndirect($plan->name) + 1;

        while ($currentSponsorId && $level <= $maxLevel) {
            $sponsorReferral = Referral::where('user_id', $currentSponsorId)->first();

            if (!$sponsorReferral) {
                break;
            }

            $nextSponsorId = $sponsorReferral->sponsor_id;
            if (!$nextSponsorId) {
                break;
            }

            Referral::create([
                'user_id' => $userId,
                'sponsor_id' => $nextSponsorId,
                'placement_id' => $placementId,
                'leg' => $leg,
                'level' => $level
            ]);

            $currentSponsorId = $nextSponsorId;
            $level++;
        }
    }

    private function getIndirect(?string $planName): int
    {
        if (!$planName) {
            return 0;
        }

        // ✅ FIXED: Make plan name comparison case-insensitive
        $planNameLower = strtolower($planName);

        // Indirect Sponsor Bonus (ISB) rates based on sponsor's plan name and generation level
        $planRates = [
            'lunch' => [], // Lunch: Only 1st generation (30%) - no indirect bonus
            'ignite' => [2 => 0.02], // Ignite: 2nd Gen = 2%
            'momentum' => [2 => 0.03], // Momentum: 2nd Gen = 3%
            'power' => [2 => 0.03, 3 => 0.02], // Power: 2nd Gen = 3%, 3rd Gen = 2%
            'scale' => [2 => 0.04, 3 => 0.02], // Scale: 2nd Gen = 4%, 3rd Gen = 2%
            'turbo' => [2 => 0.04, 3 => 0.02, 4 => 0.01], // Turbo: 2nd Gen = 4%, 3rd Gen = 2%, 4th Gen = 1%
            'legend' => [2 => 0.05, 3 => 0.03, 4 => 0.02], // Legend: 2nd Gen = 5%, 3rd Gen = 3%, 4th Gen = 2%
        ];

        $count = count($planRates[$planNameLower] ?? []);

        return $count;
    }

    private function getIndirectBonusRate(?string $planName, int $level): float
    {
        if (!$planName) {
            return 0.0;
        }

        // ✅ FIXED: Make plan name comparison case-insensitive
        $planNameLower = strtolower($planName);

        // Indirect Sponsor Bonus (ISB) rates based on sponsor's plan name and generation level
        $planRates = [
            'lunch' => [], // Lunch: Only 1st generation (30%) - no indirect bonus
            'ignite' => [2 => 0.02], // Ignite: 2nd Gen = 2%
            'momentum' => [2 => 0.03], // Momentum: 2nd Gen = 3%
            'power' => [2 => 0.03, 3 => 0.02], // Power: 2nd Gen = 3%, 3rd Gen = 2%
            'scale' => [2 => 0.04, 3 => 0.02], // Scale: 2nd Gen = 4%, 3rd Gen = 2%
            'turbo' => [2 => 0.04, 3 => 0.02, 4 => 0.01], // Turbo: 2nd Gen = 4%, 3rd Gen = 2%, 4th Gen = 1%
            'legend' => [2 => 0.05, 3 => 0.03, 4 => 0.02], // Legend: 2nd Gen = 5%, 3rd Gen = 3%, 4th Gen = 2%
        ];

        $rate = $planRates[$planNameLower][$level] ?? 0.0;

        return $rate;
    }

    // // // // //


    private function createUser(array $sessionData): User
    {
        $step3 = $sessionData['step_2'];
        $step4 = $sessionData['step_3'];
        $plainPassword = $step4['password'] ?? 'password123'; // Capture plain password

        $user = User::create([
            'username' => $step4['username'],
            'password' => Hash::make($plainPassword), // Hash for storage
            'first_name' => $step3['first_name'],
            'last_name' => $step3['last_name'],
            'email' => $step3['email'],
            'mobile' => $step3['mobile'] ?? '',
            'city' => $step3['city'] ?? '',
            'state' => $step3['state'] ?? '',
            'country' => $step3['country'] ?? '',
            'gender' => $step3['gender'] ?? 'male',
            'stockist' => $step3['stockist'] ?? 1,
            'date_of_birth' => $step3['date_of_birth'] ?? now()->subYears(18)->format('Y-m-d'),
            'plan' => $sessionData['step_1']['plan'] ?? 1,
            'enabled' => 0,
        ]);

        try {
            $sponsor = null;
            $step2 = $sessionData['step_2'];
            $planId = $sessionData['step_1']['plan'] ?? null;
            $plan = \App\Models\Plan::find($planId);

            Mail::to($user->email)->send(new RegistrationMail(
                $user,
                $sponsor,
                $plainPassword,
                [
                    'stockist' => $step2['stockist'] ?? 'N/A',
                    'plan_name' => $plan?->name ?? 'N/A',
                ]
            ));
        } catch (\Exception $e) {
            // Mail sending failed silently
        }


        return $user;
    }

    private function createBonusTransaction(int $userId, float $amount, string $type, $stockistId = null): void
    {
        Transaction::create([
            'user_id' => $userId,
            'transaction_type' => $type,
            'amount' => $amount,
            'ref_no' => (string) uniqid($type) . Str::uuid(),
            'status' => 'success'
        ]);
    }

    private function checkDuplicate(array $sessionData): bool
    {
        $email = $sessionData['step_2']['email'] ?? null;
        $username = $sessionData['step_3']['username'] ?? null;

        if ($email && User::where('email', $email)->exists()) {
            return true;
        }

        if ($username && User::where('username', $username)->exists()) {
            return true;
        }

        return false;
    }

    private function getSession(string $sessionId): ?RegistrationSession
    {
        if (!$sessionId) return null;
        return RegistrationSession::where('session_id', $sessionId)->first();
    }

    private function validateSession(Request $request): ?RegistrationSession
    {
        $sessionId = $request->header('X-Session-ID');
        $session = $this->getSession($sessionId);

        return ($session && $session->current_step == 5) ? $session : null;
    }

    private function errorResponse(string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message
        ], $status);
    }

    private function successResponse(string $message, array $data = []): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            ...$data
        ]);
    }

    private function purchaseProducts(User $user, $stockist_id, Plan $plan, Transaction $transaction): void
    {
        // ✅ FIXED: Properly decode plan products JSON array
        $planProductsData = json_decode($plan->products, true);

        if (!$planProductsData || !is_array($planProductsData)) {
            return;
        }

        $totalOrderAmount = 0;

        // ✅ Process each product in the plan
        foreach ($planProductsData as $index => $productSpec) {
            if (!isset($productSpec['name']) || !isset($productSpec['quantity'])) {
                continue;
            }

            $productName = $productSpec['name'];
            $requiredQuantity = $productSpec['quantity'];

            // ✅ Search for specific product based on plan specification
            $product = Product::where('product_name', 'LIKE', "%{$productName}%")
                ->orWhere('product_name', 'LIKE', '%herbal%')
                ->orWhere('product_name', 'LIKE', '%extract%')
                ->orWhere('product_name', 'LIKE', '%bottle%')
                ->first();

            // If no specific product found, use the first available product
            if (!$product) {
                $product = Product::first();
            }

            if (!$product) {
                continue;
            }

            // ✅ Check stock availability
            if ($product->in_stock < $requiredQuantity) {
                throw new \Exception("Insufficient stock for product {$product->product_name}. Available: {$product->in_stock}, Required: {$requiredQuantity}");
            }

            $productTotalAmount = $product->price * $requiredQuantity;
            $totalOrderAmount += $productTotalAmount;

            // Create individual order for each product
            Order::create([
                'user_id' => $user->id,
                'stockist_id' => $stockist_id,
                'product_id' => $product->id,
                'quantity' => $requiredQuantity,
                'total_amount' => $productTotalAmount,
                'status' => 'pending',
                'delivery' => 'pending',
                'transaction_id' => $transaction->id
            ]);

            // Update product stock
            $product->in_stock -= $requiredQuantity;
            $product->total_sold += $requiredQuantity;
            $product->save();
        }
    }
}
