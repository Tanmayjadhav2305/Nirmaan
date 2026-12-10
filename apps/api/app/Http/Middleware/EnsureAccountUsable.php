<?php

namespace App\Http\Middleware;

use App\Support\AuthSessions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountUsable
{
    /** Routes a user may still call while they are forced to change their password. */
    private const PASSWORD_CHANGE_ROUTES = ['auth.me', 'auth.logout', 'auth.password'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if (! $user->is_active) {
            AuthSessions::endCurrent($request);

            return response()->json(['message' => 'This account has been deactivated.'], 401);
        }

        if (AuthSessions::isWebRequest($request) && AuthSessions::webSessionIsStale($request, $user)) {
            AuthSessions::endCurrent($request);

            return response()->json(['message' => 'Your session has expired. Please sign in again.'], 401);
        }

        if ($user->must_change_password && ! $request->routeIs(...self::PASSWORD_CHANGE_ROUTES)) {
            return response()->json([
                'message' => 'Please set a new password to continue.',
                'code' => 'password_change_required',
            ], 403);
        }

        return $next($request);
    }
}
