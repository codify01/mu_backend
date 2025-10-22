<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use App\Models\Plan;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $fields = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $username = $fields['username'];
        $password = $fields['password'];

        // Admin login
        $adminEmail = config('services.admin.email_key');
        $adminPassword = config('services.admin.password_key');

        if (!$adminEmail || !$adminPassword) {
            throw ValidationException::withMessages([
                'login' => ['Admin credentials are not set in the environment variables.'],
            ]);
        }

        if ($username === $adminEmail && $password === $adminPassword) {
            $admin = User::where('email', $adminEmail)->first();

            if (!$admin) {
                $admin = User::create([
                    'username' => config('services.admin.name_key'),
                    'first_name' => config('services.admin.name_key'),
                    'last_name' => config('services.admin.name_key'),
                    'email' => $adminEmail,
                    'password' => bcrypt($adminPassword),
                    'date_of_birth' => '1990-01-01',
                    'mobile' => '000-000-0000',
                    'city' => 'Admin City',
                    'state' => 'Admin State',
                    'country' => 'Admin Country',
                    'gender' => 'male',
                    'plan' => 1,
                    'stockist' => 1,
                    'role' => 'admin',
                    'is_admin' => 1,
                ]);
            } else {
                $admin->role = 'admin';
                $admin->is_admin = 1;
                $admin->save();
            }

            // Revoke old tokens and generate a new one
            $admin->tokens()->delete();
            $token = $admin->createToken('admin-token')->plainTextToken;

            // Fetch stats
            $totalUsers = User::count();
            $totalDebit = User::sum('total_debit');
            $totalCredit = User::sum('total_credit');
            $pendingEwallet = DB::table('transactions')
                ->where('status', 'pending')
                ->where('transaction_type', 'e_wallet')
                ->count();

            return response()->json([
                'message' => 'Admin logged in successfully',
                'role' => 'admin',
                'token' => $token,
                'total_users' => $totalUsers,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'pending_e_wallet' => $pendingEwallet
            ]);
        }

        // Normal user login
        $user = User::where('username', $username)->first();

        if (!$user || !Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'login' => ['Invalid username or password.'],
            ]);
        }

        if (!$user->enabled) {
            return response()->json([
                'message' => 'Your account is yet to be activated',
            ], 400);
        }

        $user->tokens()->delete();
        $token = $user->createToken('user-token')->plainTextToken;

        return response()->json([
            'message' => 'Login successful',
            'role' => $user->role,
            'token' => $token
        ], 200);
    }

    public function show(Request $request)
{
    $user = $request->user();

    // Get plan and stockist details if the models exist, otherwise show IDs
    $planDetails = Plan::where('id', $user->plan)->first();
    $stockistDetails = User::where('id', $user->stockist)->first();

    // ✅ Calculate total PV for left and right
    $totalPvLeft = $this->sumLegPV($user, 'left');
    $totalPvRight = $this->sumLegPV($user, 'right');

    return response()->json([
        'message' => 'User data retrieved successfully',
        'data' => [
            'user' => $user,
            'plan_details' => $planDetails,
            'stockist_details' => $stockistDetails,
            'total_pv_left' => $totalPvLeft,
            'total_pv_right' => $totalPvRight
        ]
    ], 200);
}

/**
 * Sum all PV on a given leg (direct + indirect).
 */
protected function sumLegPV(User $user, string $leg, array &$visited = []): int
{
    if (!in_array($leg, ['left', 'right'], true)) {
        return 0;
    }

    $pv = 0;

    // ✅ Only filter by leg at the *root* level
    $firstDownlines = $user->placementDownlines()
        ->where('leg', $leg)
        ->with(['user'])
        ->get();

    foreach ($firstDownlines as $placement) {
        $downlineUser = $placement->user;
        if (!$downlineUser) {
            continue;
        }

        $pv += $this->sumAllDescendantsPV($downlineUser, $visited);
    }

    return $pv;
}

/**
 * Recursively sum PV for a user and *all their descendants* (both left and right).
 */
protected function sumAllDescendantsPV(User $user, array &$visited = []): int
{
    if (in_array($user->id, $visited, true)) {
        return 0; // prevent infinite loop or double count
    }

    $visited[] = $user->id;

    $pv = (int) ($user->personal_pv ?? 0);

    // Traverse ALL children (no leg restriction here)
    $downlines = $user->placementDownlines()->with(['user'])->get();

    foreach ($downlines as $placement) {
        $downlineUser = $placement->user;
        if (!$downlineUser) {
            continue;
        }

        $pv += $this->sumAllDescendantsPV($downlineUser, $visited);
    }

    return $pv;
}



  public function validateUsername(Request $request)
{
    // Validate the username field only
    $request->validate([
        'username' => 'required|string|exists:users,username',
    ]);

    // Fetch the user with that username
    $user = User::where('username', $request->username)->first();

    if (!$user) {
        return response()->json([
            'message' => 'Invalid username'
        ], 404);
    }

    // If valid, return only that user’s details
    return response()->json([
        'message' => 'Username validated successfully',
        'data' => $user
    ]);
}

public function logout(Request $request)
    {
        $user = $request->user();
        $user->tokens->each(function ($token) {
            $token->delete();
        });
        return response([
            'message' => 'Successfully logged out.'
        ], 200);
    }
    
    
   public function adminStats(Request $request)
{
    $user = $request->user();

    // Count only users with role = 'user'
    $totalUsers = User::where('role', 'user')->count();

    $totalDebit = User::sum('total_debit');
    $totalCredit = User::sum('total_credit');

    $pendingEwallet = DB::table('transactions')
        ->where('status', 'pending')
        ->where('transaction_type', 'deposit_e_wallet')
        ->count();

    return response()->json([
        'total_users' => $totalUsers,
        'total_transaction' => $totalDebit,
        'total_credit' => $totalCredit,
        'pending_e_wallet' => $pendingEwallet,
    ]);
}

}
