<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use App\Models\Transaction;
use App\Models\Withdraw;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use App\Models\ActivityLog;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;

class WithdrawController extends Controller
{

public function forWithdraw(Request $request, User $user)
    {
        $perPage = (int) $request->get('per_page', 15);

        $transactions = $user->transactions()
            ->where('transaction_type', ['manual_withdraw', 'paystack_withdraw'])
            ->with('withdraws')          
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'ok' => true,
            'data' => $transactions,
        ]);
    }


public function getGroupedWithdraws()
{
    try {
        $withdraws = DB::table('withdraws')
            ->select(
                'withdraws.id as withdraw_id',
                'withdraws.bank_name',
                'withdraws.account_name',
                'withdraws.account_number',
                'withdraws.status',
                'withdraws.created_at',
                'transactions.amount',
                'transactions.ref_no',
                'users.id as user_id',
                'users.username as user_name',
                'users.first_name as user_name',
                'users.last_name as user_name',
                'users.email as user_email',
                'users.mobile as user_phone'
            )
            ->join('transactions', 'transactions.id', '=', 'withdraws.transaction_id')
            ->join('users', 'users.id', '=', 'transactions.user_id')
            ->orderBy('withdraws.created_at', 'desc')
            ->get();

        // Group by just the date part (Y-m-d) of created_at
        $grouped = $withdraws->groupBy(function ($item) {
            return \Carbon\Carbon::parse($item->created_at)->format('Y-m-d');
        });

        return response()->json([
            'success' => true,
            'data' => $grouped
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage()
        ], 500);
    }
}
}
