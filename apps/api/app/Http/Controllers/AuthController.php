<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\LoginEvent;
use App\Models\User;
use App\Support\AuthSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $email = Str::lower(trim($credentials['email']));
        $client = AuthSessions::clientFor($request);

        /** @var User|null $user */
        $user = User::query()
            ->with(['role', 'projects'])
            ->where('email', $email)
            ->first();

        if ($user?->isLocked()) {
            AuthSessions::record($request, $user, $email, LoginEvent::BLOCKED_LOCKED, $client);

            return $this->lockedResponse($user);
        }

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            AuthSessions::record($request, $user, $email, LoginEvent::FAILED, $client);

            if ($user && $this->registerFailedAttempt($user)) {
                AuthSessions::record($request, $user, $email, LoginEvent::LOCKED_OUT, $client);

                return $this->lockedResponse($user);
            }

            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $user->is_active) {
            AuthSessions::record($request, $user, $email, LoginEvent::BLOCKED_INACTIVE, $client);

            return response()->json([
                'message' => 'This account is inactive.',
            ], 403);
        }

        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
        ])->save();

        AuthSessions::record($request, $user, $email, LoginEvent::SUCCESS, $client);

        if ($client === AuthSessions::CLIENT_WEB) {
            AuthSessions::startWebSession($request, $user);

            return response()->json(['user' => new UserResource($user)]);
        }

        $issued = AuthSessions::issueAppToken($request, $user);

        return response()->json([
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['expires_at'],
            'user' => new UserResource($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        AuthSessions::record($request, $user, $user->email, LoginEvent::LOGOUT, $this->clientOf($request));
        AuthSessions::endCurrent($request);

        return response()->json(['message' => 'Logged out']);
    }

    public function me(Request $request): JsonResponse
    {
        $request->user()->loadMissing(['role', 'projects']);

        return response()->json([
            'user' => new UserResource($request->user()),
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', 'max:255', Password::defaults()],
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Your current password is incorrect.'],
            ]);
        }

        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['Choose a password different from your current one.'],
            ]);
        }

        $user->forceFill([
            'password' => $data['password'],
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        AuthSessions::revokeAll($user, keep: $request);
        AuthSessions::record($request, $user, $user->email, LoginEvent::PASSWORD_CHANGED, $this->clientOf($request));

        $user->loadMissing(['role', 'projects']);

        return response()->json([
            'message' => 'Password changed. Other devices have been signed out.',
            'user' => new UserResource($user),
        ]);
    }

    public function sessions(Request $request): JsonResponse
    {
        return response()->json([
            'data' => AuthSessions::listFor($request->user(), $request),
        ]);
    }

    public function revokeSession(Request $request, string $session): JsonResponse
    {
        if (AuthSessions::isCurrent($session, $request)) {
            return response()->json([
                'message' => 'To sign out of this device, use Sign out.',
            ], 422);
        }

        if (! AuthSessions::revokeOne($request->user(), $session)) {
            return response()->json(['message' => 'That session has already ended.'], 404);
        }

        return response()->json(['message' => 'Device signed out.']);
    }

    public function revokeOtherSessions(Request $request): JsonResponse
    {
        $user = $request->user();
        AuthSessions::revokeAll($user, keep: $request);
        AuthSessions::record($request, $user, $user->email, LoginEvent::SIGNED_OUT_ALL, $this->clientOf($request));

        return response()->json(['message' => 'All other devices have been signed out.']);
    }

    /** Returns true when this attempt locked the account. */
    private function registerFailedAttempt(User $user): bool
    {
        $attempts = $user->failed_login_attempts + 1;
        $limit = max(1, (int) config('security.lockout_attempts'));

        if ($attempts < $limit) {
            $user->forceFill(['failed_login_attempts' => $attempts])->save();

            return false;
        }

        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => now()->addMinutes(max(1, (int) config('security.lockout_minutes'))),
        ])->save();

        return true;
    }

    private function lockedResponse(User $user): JsonResponse
    {
        $minutes = max(1, (int) ceil(now()->diffInSeconds($user->locked_until) / 60));

        return response()->json([
            'message' => "Too many failed sign-in attempts. This account is locked for {$minutes} more ".Str::plural('minute', $minutes).'. Ask the owner to reset your password if you have forgotten it.',
            'code' => 'account_locked',
            'retry_after_minutes' => $minutes,
        ], 423);
    }

    private function clientOf(Request $request): string
    {
        return AuthSessions::isWebRequest($request) ? AuthSessions::CLIENT_WEB : AuthSessions::CLIENT_APP;
    }
}
