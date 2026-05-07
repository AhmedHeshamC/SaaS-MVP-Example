<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterUserRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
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

        $expirationMinutes = config('sanctum.expiration', 120);
        $expiresInSeconds = $expirationMinutes * 60;

        return response()->json([
            'data' => [
                'access_token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => $expiresInSeconds,
                'user' => [
                    'id' => Auth::user()->id,
                    'name' => Auth::user()->name,
                    'email' => Auth::user()->email,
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
                'avatar_url' => $user->avatar_url,
                'email_verified' => $user->email_verified_at !== null,
                'created_at' => $user->created_at->toIso8601String(),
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
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $user = User::where('email', $request->email)->first();

        // Apply rate limit before proceeding
        RateLimiter::hit($key, 3600);

        // Add constant-time delay to prevent timing enumeration
        usleep(random_int(100000, 300000)); // 100-300ms random delay

        if (!$user) {
            return response()->json([
                'message' => 'If that email exists, a reset link has been sent.',
            ]);
        }

        // Delete any existing tokens for this email
        \DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->delete();

        // Generate and store token (store as plaintext, verified with hash_equals)
        $token = Str::random(64);

        \DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => $token,
            'created_at' => now(),
        ]);

        // TODO: Send actual email via Mailgun with reset link
        // SECURITY: Never log password reset tokens in production
        \Log::info('Password reset requested', [
            'email' => $user->email,
        ]);

        return response()->json([
            'message' => 'If that email exists, a reset link has been sent.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'password' => [
                'required',
                'string',
                'min:12',
                'max:100',
                'confirmed',
                'regex:/[A-Z]/',
                'regex:/[a-z]/',
                'regex:/[0-9]/',
                'regex:/[^A-Za-z0-9]/',
            ],
        ]);

        // Find user first
        $user = User::where('email', $request->email)->first();
        if (!$user) {
            // Use same error as invalid token to prevent enumeration
            throw ValidationException::withMessages([
                'token' => ['Invalid or expired reset token.'],
            ]);
        }

        // Find valid token
        $tokenData = \DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->where('created_at', '>', now()->subHour())
            ->first();

        if (!$tokenData) {
            throw ValidationException::withMessages([
                'token' => ['Invalid or expired reset token.'],
            ]);
        }

        // Verify token using timing-safe comparison
        if (!hash_equals($tokenData->token, $request->token)) {
            throw ValidationException::withMessages([
                'token' => ['Invalid or expired reset token.'],
            ]);
        }

        // Delete token FIRST (prevent reuse) - before any password operation
        \DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->delete();

        // Change password
        $user->password = Hash::make($request->password);
        $user->save();

        // Revoke all existing tokens for security
        $user->tokens()->delete();

        return response()->json([
            'message' => 'Password reset successful. Please login with your new password.',
        ]);
    }

    public function githubRedirect(): JsonResponse
    {
        if (!config('services.github.client_id')) {
            return response()->json([
                'error' => 'GitHub OAuth is not configured. Please set GITHUB_CLIENT_ID and GITHUB_CLIENT_SECRET.',
            ], 500);
        }

        $state = Str::random(40);

        return response()->json([
            'redirect_url' => 'https://github.com/login/oauth/authorize?'
                . http_build_query([
                    'client_id' => config('services.github.client_id'),
                    'redirect_uri' => config('services.github.redirect'),
                    'scope' => 'read:user,user:email',
                    'state' => $state,
                ]),
            'state' => $state,
        ]);
    }

    public function githubCallback(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);

        if (!config('services.github.client_id') || !config('services.github.client_secret')) {
            return response()->json([
                'error' => 'GitHub OAuth is not configured.',
            ], 500);
        }

        try {
            $response = Http::asForm()->post('https://github.com/login/oauth/access_token', [
                'client_id' => config('services.github.client_id'),
                'client_secret' => config('services.github.client_secret'),
                'code' => $request->code,
                'redirect_uri' => config('services.github.redirect'),
            ]);

            if (!$response->successful()) {
                Log::error('GitHub OAuth token exchange failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return response()->json(['error' => 'Failed to exchange authorization code'], 400);
            }

            parse_str($response->body(), $tokenData);
            if (!isset($tokenData['access_token'])) {
                Log::error('GitHub OAuth token response missing access_token', [
                    'response' => $tokenData,
                ]);
                return response()->json(['error' => 'Invalid token response from GitHub'], 400);
            }

            $accessToken = $tokenData['access_token'];

            $githubUserResponse = Http::withToken($accessToken)
                ->accept('application/vnd.github+json')
                ->get('https://api.github.com/user');

            if (!$githubUserResponse->successful()) {
                Log::error('GitHub API user fetch failed', [
                    'status' => $githubUserResponse->status(),
                ]);
                return response()->json(['error' => 'Failed to fetch user from GitHub'], 400);
            }

            $githubUser = $githubUserResponse->json();

            $githubEmailsResponse = Http::withToken($accessToken)
                ->accept('application/vnd.github+json')
                ->get('https://api.github.com/user/emails');

            $email = null;
            $emailVerified = false;

            if ($githubEmailsResponse->successful()) {
                $emails = $githubEmailsResponse->json();
                $primaryEmail = collect($emails)->firstWhere('primary', true);
                if ($primaryEmail) {
                    $email = $primaryEmail['email'];
                    $emailVerified = $primaryEmail['verified'] ?? false;
                }
            }

            if (!$email && isset($githubUser['email'])) {
                $email = $githubUser['email'];
            }

            if (!$email) {
                return response()->json([
                    'error' => 'GitHub account must have a public email address',
                ], 400);
            }

            $user = User::where('email', $email)->first();

            if (!$user) {
                $username = $githubUser['login'] ?? 'github_user';
                $name = $githubUser['name'] ?? $username;
                $avatarUrl = $githubUser['avatar_url'] ?? null;

                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make(Str::random(32)),
                    'avatar_url' => $avatarUrl,
                    'role' => 'user',
                    'email_verified_at' => $emailVerified ? now() : null,
                ]);
            } elseif ($emailVerified && !$user->email_verified_at) {
                $user->email_verified_at = now();
                $user->save();
            }

            $token = $user->createToken('github-auth')->plainTextToken;

            $expirationMinutes = config('sanctum.expiration', 120);
            $expiresInSeconds = $expirationMinutes * 60;

            return response()->json([
                'data' => [
                    'access_token' => $token,
                    'token_type' => 'Bearer',
                    'expires_in' => $expiresInSeconds,
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'avatar_url' => $user->avatar_url,
                        'email_verified' => $user->email_verified_at !== null,
                    ],
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('GitHub OAuth error', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json([
                'error' => 'An error occurred during GitHub authentication.',
            ], 500);
        }
    }
}