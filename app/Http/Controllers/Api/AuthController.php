<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Authenticate user and issue API token.
     * Allows only users with CMS-capable roles (via Spatie).
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        // Normalize email — prevents case-variant duplicate account attacks
        $email = strtolower(trim($validated['email']));
        $user  = User::with('roles')->where('email', $email)->first();

        // Generic error — don't reveal whether email exists
        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid email or password.',
            ], 401);
        }

        if (!$user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'This account has been deactivated. Please contact support.',
            ], 403);
        }

        // Only users with an admin-capable Spatie role can access the CMS
        $cmsRoles = ['super_admin', 'admin', 'editor', 'supervisor'];
        if (!$user->hasAnyRole($cmsRoles)) {
            return response()->json([
                'success' => false,
                'message' => 'Account has no CMS permissions. Contact your administrator.',
            ], 403);
        }

        // Token expires per Sanctum config (sanctum.expiration, default 480 min)
        $token = $user->createToken('cms-token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Logged in successfully.',
            'token'   => $token,
            'user'    => $this->serializeUser($user),
        ]);
    }

    /**
     * Get the authenticated user with their current Spatie roles.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('roles');

        return response()->json([
            'success' => true,
            'user'    => $this->serializeUser($user),
        ]);
    }

    /**
     * Revoke current token (logout from this device).
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    /**
     * Revoke ALL tokens for the current user (logout from all devices).
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->revokeAllTokens();

        return response()->json([
            'success' => true,
            'message' => 'Logged out from all devices.',
        ]);
    }

    /**
     * Send a password reset link email.
     * Always returns a generic success message to avoid leaking account existence.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
        ]);

        $email = strtolower(trim($validated['email']));

        try {
            Password::sendResetLink(['email' => $email]);
        } catch (\Throwable $e) {
            // Log silently; never expose mail transport or user existence details
            logger()->warning('Password reset link failed', ['error' => $e->getMessage()]);
        }

        return response()->json([
            'success' => true,
            'message' => 'If an account exists for this email, a password reset link has been sent.',
        ]);
    }

    /**
     * Reset a user's password using a valid reset token.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token'    => 'required|string',
            'email'    => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $credentials = [
            'token'                 => $validated['token'],
            'email'                 => strtolower(trim($validated['email'])),
            'password'              => $validated['password'],
            'password_confirmation' => $request->input('password_confirmation'),
        ];

        $status = Password::reset($credentials, function (User $user, string $password) {
            $user->forceFill([
                'password'       => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();

            // Revoke all existing API tokens after password reset
            $user->tokens()->delete();
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'success' => false,
                'message' => __($status),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Password has been reset successfully. You can now sign in.',
        ]);
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    private function serializeUser(User $user): array
    {
        $primaryRole = $user->getRoleNames()->first() ?? $user->role ?? 'admin';

        return [
            'id'          => $user->id,
            'name'        => $user->name,
            'email'       => $user->email,
            'avatar'      => $user->avatar,
            'role'        => $primaryRole,
            'roles'       => $user->getRoleNames(),           // Spatie roles
            'permissions' => $user->getAllPermissions()->pluck('name'), // all effective permissions
        ];
    }
}
