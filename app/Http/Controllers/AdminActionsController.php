<?php

namespace App\Http\Controllers;

use App\Models\Deposit;
use App\Models\Plan;
use App\Models\Referral;
use App\Models\Registration;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;

class AdminActionsController extends Controller
{

    public function deleteUser(Request $request, $id)
    {
        $deleteUser = User::where('id', $id)
            ->where('role', 'user')
            ->first();

        if (!$deleteUser) {
            return response()->json([
                'message' => 'User not found.'
            ], 404);
        }

        $deleteUser->delete();

        return response()->json([
            'message'    => 'User deleted successfully.',
            'user_id' => $id,
            'deleted_at' => now(),
            "user" => $deleteUser
        ]);
    }

    public function userTransactions(Request $request, $id)
    {
        $perPage = (int) $request->get('per_page', 15);

        $transactions = Transaction::with('user')
            ->where('user_id', $id)
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $transactions,
        ]);
    }

    public function allTransactions(Request $request)
    {
        $perPage = (int) $request->get('per_page', 15);

        $transactions = Transaction::with('user')
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $transactions,
        ]);
    }

    public function allRegistrations(Request $request)
    {
        try {
            $registrations = Registration::latest()->paginate(50);

            if ($registrations->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No data found',
                    'data' => [
                        'pagination' => [
                            'total' => 0,
                            'per_page' => 50,
                            'current_page' => 1,
                            'last_page' => 0
                        ],
                        'data' => []
                    ],
                ], 200);
            } else {

                return response()->json([
                    'success' => true,
                    'data' => $registrations
                ]);
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve registrations',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function showRegistration($id)
    {
        try {
            $registration = Registration::findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $registration,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Registration not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    // disable user
    public function disableUser(Request $request, $id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        // Toggle enabled status
        $user->enabled = $user->enabled ? 0 : 1;
        $user->save();

        $status = $user->enabled ? 'enabled' : 'disabled';

        return response()->json(['message' => "User has been {$status} successfully"]);
    }

    public function resetUserCredentials(Request $request)
    {
        $request->validate([
            'user_id' => 'required|integer'
        ]);

        $user = User::find($request->user_id);

        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'User not found'
            ], 404);
        }

        $user->pin = '1234';
        $user->password = Hash::make('password123');
        $user->save();

        return response()->json([
            'status' => 'success',
            'message' => 'User credentials reset successfully',
            'data' => [
                'user_id' => $user->id,
                'pin' => $user->pin,
            ]
        ], 200);
    }

    public function getUser(Request $request, $id)
    {
        $user = User::where('id', $id)
            ->first();

        if (!$user) {
            return response()->json([
                'status'  => 'error',
                'message' => 'User not found',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data'   => [$user], // wrap inside array
        ], 200);
    }

    public function searchUser(Request $request)
    {
        // Make query optional
        $request->validate([
            'query' => 'nullable|string',
        ]);

        $query = $request->input('query');

        if (!$query) {
            // No query → return all users (latest first) with pagination
            $users = User::orderBy('created_at', 'desc')->paginate(50);

            return response()->json([
                'status' => 'success',
                'data'   => $users,
            ], 200);
        }

        // Search by email OR username
        $user = User::where('email', $query)
            ->orWhere('username', $query)
            ->first();

        if (!$user) {
            return response()->json([
                'status'  => 'error',
                'message' => 'User not found',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data'   => [$user], // wrap inside array
        ], 200);
    }
}
