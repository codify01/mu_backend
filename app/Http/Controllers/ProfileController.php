<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    public function updateBank(Request $request)
    {
        $request->validate([
            'bank_name' => 'nullable|string|max:255',
            'account_name' => 'nullable|string|max:255',
            'account_number' => 'nullable|string|max:20',
        ]);

        /** @var User $user */
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 401);
        }

        $user->bank_name = $request->bank_name ?? $user->bank_name;
        $user->account_name = $request->account_name ?? $user->account_name;
        $user->account_number = $request->account_number ?? $user->account_number;

        $user->save(); // now $user is a known model, and your IDE won't complain

        return response()->json([
            'success' => true,
            'message' => 'Bank Details updated successfully',
            'data' => $user
        ]);
    }

    public function updatePersonal(Request $request)
    {
        $request->validate([
            'first_name' => 'sometimes|string|max:255',
            'last_name' => 'sometimes|string|max:255',
            'gender' => 'in:male,female|max:255',
            'date_of_birth' => 'sometimes|date|max:20',
        ]);

        $authUser = Auth::user();

        if (!$authUser) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 401);
        }

        $user = User::find($authUser->id);

        $user->first_name = $request->first_name ?? $user->first_name;
        $user->last_name = $request->last_name ?? $user->last_name;
        $user->gender = $request->gender ?? $user->gender;
        $user->date_of_birth = $request->date_of_birth ?? $user->date_of_birth;

        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Personal Details updated successfully',
            'data' => $user
        ]);
    }

    public function updateContact(Request $request)
    {
        $request->validate([
            'address1' => 'sometimes|string',
            'address2' => 'sometimes|string',
            'country' => 'sometimes|string',
            'state' => 'sometimes|string',
            'city' => 'sometimes|string',
            'mobile' => 'sometimes|string',
        ]);

        $authUser = Auth::user();

        if (!$authUser) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 401);
        }

        $user = User::find($authUser->id);

        $user->address1 = $request->address1 ?? $user->address1;
        $user->address2 = $request->address2 ?? $user->address2;
        $user->country = $request->country ?? $user->country;
        $user->state = $request->state ?? $user->state;
        $user->city = $request->city ?? $user->city;
        $user->mobile = $request->mobile ?? $user->mobile;

        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Contact information updated successfully',
            'data' => $user
        ]);
    }

    
}
