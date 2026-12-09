<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordResetNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    /**
     * Send password reset link to user's email
     */
    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user) {
            // For security, don't reveal if email exists
            return response()->json([
                'message' => 'If an account exists with this email, you will receive a password reset link shortly.',
            ], 200);
        }

        // Inactive accounts get the same generic answer as unknown ones, so this
        // endpoint can't be used to tell which emails exist.
        if (! $user->is_active) {
            return response()->json([
                'message' => 'If an account exists with this email, you will receive a password reset link shortly.',
            ], 200);
        }

        try {
            self::sendResetLink($user);
        } catch (\Exception $e) {
            \Log::error('Failed to send password reset email: '.$e->getMessage());
            // Continue anyway to not reveal if email exists
        }

        return response()->json([
            'message' => 'If an account exists with this email, you will receive a password reset link shortly.',
        ], 200);
    }

    /**
     * Reset user password using token
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'token' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        // Find reset token
        $resetRecord = DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->first();

        if (! $resetRecord) {
            throw ValidationException::withMessages([
                'email' => ['Invalid or expired password reset token.'],
            ]);
        }

        // Check if token is expired (60 minutes)
        $expiresAt = now()->subMinutes(config('auth.passwords.users.expire', 60));
        if ($resetRecord->created_at < $expiresAt) {
            // Delete expired token
            DB::table('password_reset_tokens')
                ->where('email', $request->email)
                ->delete();

            throw ValidationException::withMessages([
                'email' => ['Password reset token has expired. Please request a new one.'],
            ]);
        }

        // Verify token
        if (! Hash::check($request->token, $resetRecord->token)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid password reset token.'],
            ]);
        }

        // Find user
        $user = User::where('email', $request->email)->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['User not found.'],
            ]);
        }

        // Check if user is active
        if (! $user->is_active) {
            return response()->json([
                'message' => 'Your account has been deactivated. Please contact an administrator.',
            ], 403);
        }

        // Update password. A self-chosen password also settles any pending
        // temporary-password state, otherwise an expired invite would keep
        // blocking sign-in even after a successful reset.
        $user->forceFill([
            'password' => $request->password,
            'must_change_password' => false,
            'password_set_at' => now(),
        ])->save();

        // Delete reset token
        DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->delete();

        // Revoke all existing tokens for security
        $user->tokens()->delete();

        return response()->json([
            'message' => 'Password has been reset successfully. You can now login with your new password.',
        ], 200);
    }

    /**
     * Verify if a reset token is valid (optional endpoint for frontend validation)
     */
    public function verifyToken(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'token' => 'required|string',
        ]);

        $resetRecord = DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->first();

        if (! $resetRecord) {
            return response()->json([
                'valid' => false,
                'message' => 'Invalid or expired token.',
            ], 200);
        }

        // Check if expired
        $expiresAt = now()->subMinutes(config('auth.passwords.users.expire', 60));
        if ($resetRecord->created_at < $expiresAt) {
            DB::table('password_reset_tokens')
                ->where('email', $request->email)
                ->delete();

            return response()->json([
                'valid' => false,
                'message' => 'Token has expired.',
            ], 200);
        }

        // Verify token
        if (! Hash::check($request->token, $resetRecord->token)) {
            return response()->json([
                'valid' => false,
                'message' => 'Invalid token.',
            ], 200);
        }

        return response()->json([
            'valid' => true,
            'message' => 'Token is valid.',
        ], 200);
    }

    /**
     * Replace any earlier reset token with a new one and email the user the link to choose a new password.
     * Shared by "Forgot password?" and the admin's "Send reset email". Throws if the mail can't be sent.
     */
    public static function sendResetLink(User $user): void
    {
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();

        $token = Str::random(64);
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make($token),
            'created_at' => now(),
        ]);

        $user->notify(new PasswordResetNotification($token));
    }
}
