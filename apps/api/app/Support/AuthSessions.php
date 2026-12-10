<?php

namespace App\Support;

use App\Models\LoginEvent;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sign-in lifecycle for both clients: the web app gets an httpOnly session
 * cookie, the mobile app gets an expiring bearer token.
 */
class AuthSessions
{
    public const CLIENT_WEB = 'web';

    public const CLIENT_APP = 'app';

    private const DEFAULT_DEVICE_NAME = 'Mobile app';

    public static function clientFor(Request $request): string
    {
        return $request->hasSession() && EnsureFrontendRequestsAreStateful::fromFrontend($request)
            ? self::CLIENT_WEB
            : self::CLIENT_APP;
    }

    public static function startWebSession(Request $request, User $user): void
    {
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put([
            'auth_at' => now()->getTimestamp(),
            'auth_epoch' => (int) $user->auth_epoch,
        ]);
    }

    /**
     * @return array{token: string, expires_at: string}
     */
    public static function issueAppToken(Request $request, User $user): array
    {
        $expiresAt = now()->addDays(max(1, (int) config('security.mobile_token_days')));
        $name = Str::limit(trim((string) $request->input('device_name')), 100, '') ?: self::DEFAULT_DEVICE_NAME;

        $new = $user->createToken($name, ['*'], $expiresAt);
        $new->accessToken->forceFill([
            'ip_address' => $request->ip(),
            'user_agent' => self::userAgent($request),
        ])->save();

        return [
            'token' => $new->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /** Whether a web session is older than the absolute limit or was revoked elsewhere. */
    public static function webSessionIsStale(Request $request, User $user): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $session = $request->session();
        $signedInAt = (int) $session->get('auth_at', 0);
        $maxAge = max(1, (int) config('security.web_session_hours')) * 3600;

        return (int) $session->get('auth_epoch', -1) !== (int) $user->auth_epoch
            || $signedInAt === 0
            || now()->getTimestamp() - $signedInAt > $maxAge;
    }

    public static function isWebRequest(Request $request): bool
    {
        return ! ($request->user()?->currentAccessToken() instanceof PersonalAccessToken);
    }

    public static function endCurrent(Request $request): void
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();

            return;
        }

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    /**
     * Sign the user out everywhere. When $keep is given, the device making that
     * request stays signed in.
     */
    public static function revokeAll(User $user, ?Request $keep = null): void
    {
        $keepTokenId = null;
        $keepSessionId = null;

        if ($keep) {
            $current = $keep->user()?->currentAccessToken();
            if ($current instanceof PersonalAccessToken) {
                $keepTokenId = $current->getKey();
            } elseif ($keep->hasSession()) {
                $keepSessionId = $keep->session()->getId();
            }
        }

        $user->tokens()
            ->when($keepTokenId, fn ($q) => $q->whereKeyNot($keepTokenId))
            ->delete();

        $user->increment('auth_epoch');

        if ($keepSessionId) {
            $keep->session()->put('auth_epoch', (int) $user->auth_epoch);
        }

        self::webSessions($user)
            ?->when($keepSessionId, fn ($q) => $q->where('id', '!=', $keepSessionId))
            ->delete();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listFor(User $user, Request $request): array
    {
        $currentToken = $request->user()?->currentAccessToken();
        $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;
        $rows = [];

        $tokens = $user->tokens()
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->get();

        foreach ($tokens as $token) {
            $rows[] = [
                'id' => 't_'.$token->getKey(),
                'client' => self::CLIENT_APP,
                'device' => self::deviceLabel($token->user_agent, $token->name),
                'ip_address' => $token->ip_address,
                'last_active_at' => ($token->last_used_at ?? $token->created_at)?->toIso8601String(),
                'expires_at' => $token->expires_at?->toIso8601String(),
                'current' => $currentToken instanceof PersonalAccessToken && $currentToken->is($token),
            ];
        }

        $cutoff = now()->subMinutes((int) config('session.lifetime'))->getTimestamp();
        foreach (self::webSessions($user)?->where('last_activity', '>=', $cutoff)->get() ?? [] as $session) {
            $rows[] = [
                'id' => self::publicSessionId($session->id),
                'client' => self::CLIENT_WEB,
                'device' => self::deviceLabel($session->user_agent),
                'ip_address' => $session->ip_address,
                'last_active_at' => Carbon::createFromTimestamp($session->last_activity)->toIso8601String(),
                'expires_at' => null,
                'current' => $session->id === $currentSessionId,
            ];
        }

        usort($rows, fn ($a, $b) => [$b['current'], $b['last_active_at']] <=> [$a['current'], $a['last_active_at']]);

        return $rows;
    }

    public static function isCurrent(string $publicId, Request $request): bool
    {
        $currentToken = $request->user()?->currentAccessToken();
        if ($currentToken instanceof PersonalAccessToken) {
            return $publicId === 't_'.$currentToken->getKey();
        }

        return $request->hasSession()
            && hash_equals(self::publicSessionId($request->session()->getId()), $publicId);
    }

    public static function revokeOne(User $user, string $publicId): bool
    {
        if (str_starts_with($publicId, 't_')) {
            return $user->tokens()->whereKey((int) substr($publicId, 2))->delete() > 0;
        }

        if (! str_starts_with($publicId, 's_')) {
            return false;
        }

        foreach (self::webSessions($user)?->pluck('id') ?? [] as $sessionId) {
            if (hash_equals(self::publicSessionId($sessionId), $publicId)) {
                return self::webSessions($user)->where('id', $sessionId)->delete() > 0;
            }
        }

        return false;
    }

    public static function record(Request $request, ?User $user, string $email, string $event, ?string $client = null): void
    {
        LoginEvent::query()->create([
            'user_id' => $user?->getKey(),
            'email' => Str::limit(Str::lower(trim($email)), 255, ''),
            'event' => $event,
            'client' => $client,
            'ip_address' => $request->ip(),
            'user_agent' => self::userAgent($request),
        ]);
    }

    public static function deviceLabel(?string $userAgent, ?string $deviceName = null): string
    {
        if ($deviceName && $deviceName !== self::DEFAULT_DEVICE_NAME && $deviceName !== 'api') {
            return $deviceName;
        }

        $ua = (string) $userAgent;
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            str_contains($ua, 'Dart/') => 'SB Realty app',
            default => null,
        };
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone'), str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return match (true) {
            $browser !== null && $os !== null => "{$browser} on {$os}",
            $browser !== null => $browser,
            $os !== null => $os,
            default => 'Unknown device',
        };
    }

    private static function webSessions(User $user): ?Builder
    {
        if (config('session.driver') !== 'database') {
            return null;
        }

        return DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey());
    }

    private static function publicSessionId(string $sessionId): string
    {
        return 's_'.substr(hash('sha256', $sessionId), 0, 32);
    }

    private static function userAgent(Request $request): ?string
    {
        return Str::limit((string) $request->userAgent(), 255, '') ?: null;
    }
}
