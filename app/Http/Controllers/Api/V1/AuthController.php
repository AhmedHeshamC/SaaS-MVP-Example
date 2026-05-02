<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterUserRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterUserRequest $request): JsonResponse
    {
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => $request->password,
            'role' => 'user',
        ]);

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'email_verified' => false,
                'created_at' => $user->created_at->toIso8601String(),
            ],
            'message' => 'Registration successful. Please verify your email.',
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $key = 'login:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            return response()->json([
                'error' => 'Too many login attempts',
                'retry_after' => $seconds,
            ], 429);
        }

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if ($user && $user->isLocked()) {
            RateLimiter::hit($key, 900);
            return response()->json([
                'error' => 'Account temporarily locked. Please try again later.',
            ], 423);
        }

        if (!Auth::attempt($credentials)) {
            RateLimiter::hit($key, 60);
            if ($user) {
                $user->recordFailedLogin();
            }
            return response()->json(['error' => 'Invalid credentials'], 401);
        }

        if ($user) {
            $user->recordSuccessfulLogin();
        }

        RateLimiter::clear($key);

        $token = Auth::user()->createToken('auth-token')->plainTextToken;

        return response()->json([
            'data' => [
                'access_token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => 3600,
                'user' => [
                    'id' => Auth::user()->id,
                    'name' => Auth::user()->name,
                    'email' => Auth::user()->email,
                    'role' => Auth::user()->role,
                    'avatar_url' => Auth::user()->avatar_url,
                ],
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();
        return response()->json(['message' => 'Logged out successfully']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'avatar_url' => $user->avatar_url,
                'email_verified' => $user->email_verified_at !== null,
            ],
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'avatar_url' => ['sometimes', 'nullable', 'url', 'max:500'],
        ]);

        $request->user()->update($validated);

        return response()->json([
            'data' => [
                'id' => $request->user()->id,
                'name' => $request->user()->name,
                'email' => $request->user()->email,
                'role' => $request->user()->role,
                'avatar_url' => $request->user()->avatar_url,
            ],
        ]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $key = 'forgot:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $seconds = RateLimiter::availableIn($key);
            return response()->json([
                'error' => 'Too many password reset requests',
                'retry_after' => $seconds,
            ], 429);
        }

        $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        $user = User::where('email', $request->email)->first();

        // Always return success to prevent email enumeration
        RateLimiter::hit($key, 3600);

        if (!$user) {
            return response()->json([
                'message' => 'If that email exists, a reset link has been sent.',
            ]);
        }

        // TODO: Send actual email via Mailgun
        // For now, generate token and log it
        $token = Str::random(64);

        return response()->json([
            'message' => 'If that email exists, a reset link has been sent.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email'],
            'token' => ['required', 'string'],
            'password' => [
                'required',
                'string',
                'min:12',
                'confirmed',
                'regex:/[A-Z]/',
                'regex:/[a-z]/',
                'regex:/[0-9]/',
                'regex:/[^A-Za-z0-9]/',
            ],
        ]);

        $tokenData = \DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->where('token', Hash::make($request->token))
            ->first();

        if (!$tokenData) {
            throw ValidationException::withMessages([
                'token' => ['Invalid or expired reset token.'],
            ]);
        }

        $user = User::where('email', $request->email)->first();
        if (!$user) {
            throw ValidationException::withMessages([
                'email' => ['No user found with this email.'],
            ]);
        }

        // Check token age (1 hour max)
        if ($tokenData->created_at->diffInMinutes(now()) > 60) {
            \DB::table('password_reset_tokens')
                ->where('email', $request->email)
                ->delete();
            throw ValidationException::withMessages([
                'token' => ['Reset token has expired. Please request a new one.'],
            ]);
        }

        $user->password = Hash::make($request->password);
        $user->save();

        \DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->delete();

        return response()->json([
            'message' => 'Password reset successful. You can now login.',
        ]);
    }

    public function githubRedirect(): JsonResponse
    {
        $state = bin2hex(random_bytes(16));

        // In production, redirect to GitHub OAuth with state parameter
        return response()->json([
            'redirect_url' => 'https://github.com/login/oauth/authorize?client_id='
                . config('services.github.client_id') . '&scope=read:user,user:email&state=' . $state,
            'state' => $state, // Client stores this for callback verification
        ]);
    }

    public function githubCallback(Request $request): JsonResponse
    {
        // Validate state parameter (passed from client storage)
        $state = $request->input('state');
        if (!$state) {
            return response()->json(['error' => 'Missing OAuth state parameter'], 400);
        }

        // TODO: Exchange code for token, fetch user from GitHub API
        // Full integration requires GitHub API credentials
        return response()->json([
            'message' => 'GitHub OAuth callback received. Full integration pending.',
        ]);
    }
}