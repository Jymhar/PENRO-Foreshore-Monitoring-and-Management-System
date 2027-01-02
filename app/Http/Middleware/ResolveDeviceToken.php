<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Promotes the HttpOnly device-sync cookie to a bearer token for Sanctum.
 */
final class ResolveDeviceToken
{
    public const COOKIE_NAME = 'penro_sync_device';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken() === null && $request->hasCookie(self::COOKIE_NAME)) {
            $token = $request->cookie(self::COOKIE_NAME);

            if (is_string($token) && $token !== '') {
                $request->headers->set('Authorization', 'Bearer '.$token);
                $request->attributes->set('syncTokenFromCookie', true);
            }
        }

        // Sync endpoints must authenticate as the device token, never as a session user on the web guard.
        config(['sanctum.guard' => []]);

        return $next($request);
    }
}
