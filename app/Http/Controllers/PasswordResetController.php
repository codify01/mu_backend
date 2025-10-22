<?php

namespace App\Http\Controllers;

use App\Mail\LoginNotificationMail;
use App\Mail\PasswordResetMail;
use App\Mail\PinResetMail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class PasswordResetController extends Controller
{
    // Change Password
    public function changePassword(Request $request)
    {
        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'old_password' => 'required|string',
            'new_password' => 'required|string|min:8',
        ]);

        $user = User::find($request->user_id);

        if (!Hash::check($request->old_password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Old password is incorrect.'
            ], 403);
        }

        $user->password = Hash::make($request->new_password);
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully.'
        ]);
    }

    // Change PIN
    public function changePin(Request $request)
    {
        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'old_pin' => 'required|integer|min:4',
            'new_pin' => 'required|integer|min:4',
        ]);

        $user = User::find($request->user_id);

        if ($request->old_pin !== $user->pin) {
            return response()->json([
                'success' => false,
                'message' => 'Old pin is incorrect.'
            ], 403);
        }

        $user->pin = $request->new_pin;
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'pin updated successfully.'
        ]);
    }

    // Send Password Reset Link
    public function sendPasswordResetLink(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
        ]);

        $user = User::where('email', $request->email)->first();

        // Check if user exists
        if (!$user) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        // Generate token and expiry
        $token = bin2hex(random_bytes(32));
        $expiresAt = now()->addMinutes(15);

        // Save to DB
        $user->reset_token = $token;
        $user->reset_expires_at = $expiresAt;
        $user->save(); // CRITICAL!

        // Send mail
        // Mail::to($user->email)->send(new PasswordResetMail($user, $token));

        return response()->json(['message' => 'Password reset link sent to your email.']);
    }

    // Update Password
    public function updatePassword(Request $request)
    {
        $request->validate([
            'password' => 'required|min:8',
        ]);
        $token = $request->query('token') ?? $request->token;

        if (!$token) {
            return response()->json(['message' => 'Reset token is missing.'], 400);
        }

        // Find user by valid token
        $user = User::where('reset_token', $request->token)
            ->where('reset_expires_at', '>', Carbon::now())
            ->first();

        if (!$user) {
            return response()->json(['message' => 'Invalid or expired token'], 400);
        }

        // Update password and clear reset token
        $user->password = Hash::make($request->password);
        $user->reset_token = null;
        $user->reset_expires_at = null;
        $user->save();

        $browser = $request->header('User-Agent'); // or use a parser like jenssegers/agent
        $location = $request->ip(); // You can use IP-based location services here
        $loginTime = now()->format('l, F j, Y h:i A');

        // Send login notification mail
        // Mail::to($user->email)->send(new LoginNotificationMail($user, $browser, $location, $loginTime));

        return response()->json(['message' => 'Password successfully updated.']);
    }

    // Send Pin Reset Link
    public function sendPinResetLink(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
        ]);

        $user = User::where('email', $request->email)->first();

        // Check if user exists
        if (!$user) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        // Generate token and expiry
        $token = bin2hex(random_bytes(32));
        $expiresAt = now()->addMinutes(15);

        // Save to DB
        $user->reset_token = $token;
        $user->reset_expires_at = $expiresAt;
        $user->save(); // CRITICAL!

        // Send mail
        // Mail::to($user->email)->send(new PinResetMail($user, $token));

        return response()->json(['message' => 'Password reset link sent to your email.']);
    }

    public function updatePin(Request $request)
    {
        $request->validate([
            'pin' => 'required|min:4',
        ]);
        $token = $request->query('token') ?? $request->token;

        if (!$token) {
            return response()->json(['message' => 'Reset token is missing.'], 400);
        }

        // Find user by valid token
        $user = User::where('reset_token', $request->token)
            ->where('reset_expires_at', '>', Carbon::now())
            ->first();

        if (!$user) {
            return response()->json(['message' => 'Invalid or expired token'], 400);
        }

        if ($user->pin == $request->pin) {
            return response()->json(['message' => 'You can use your peviuous password'], 400);
        }

        // Update pin and clear reset token
        $user->pin = $request->pin;
        $user->reset_token = null;
        $user->reset_expires_at = null;
        $user->save();

        $browser = $request->header('User-Agent'); // or use a parser like jenssegers/agent
        $location = $request->ip(); // You can use IP-based location services here
        $loginTime = now()->format('l, F j, Y h:i A');

        // Send login notification mail
        Mail::to($user->email)->send(new LoginNotificationMail($user, $browser, $location, $loginTime));

        return response()->json(['message' => 'pin successfully updated.']);
    }

    public function verifyToken(Request $request, $token)
    {
        // Find user by valid token
        $user = User::where('reset_token', $token)
            ->where('reset_expires_at', '>', Carbon::now())
            ->first();

        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Invalid or expired token'], 400);
        }

        return response()->json(['success' => true, 'message' => 'Token is valid.'], 200);
    }

    public function adminPassword(Request $request)
    {
        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'new_password' => 'required|string|min:8',
        ]);

        $user = User::findOrFail($request->user_id);

        // Update password
        $user->password = Hash::make($request->new_password);
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully.'
        ]);
    }

    public function adminPin(Request $request)
    {
        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'new_pin' => 'required|string|min:4|max:4',
        ]);

        $user = User::findOrFail($request->user_id);

        // Update pin
        $user->pin = $request->new_pin;
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Pin updated successfully.'
        ]);
    }
}
