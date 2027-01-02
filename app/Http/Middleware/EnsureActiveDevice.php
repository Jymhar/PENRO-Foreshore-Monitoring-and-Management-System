<?php

namespace App\Http\Middleware;

use App\Models\RegisteredDevice;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires a non-revoked, device-scoped Sanctum token for sync requests.
 */
final class EnsureActiveDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $device = $request->user();

        if (! $device instanceof RegisteredDevice) {
            return response()->json(['message' => 'A registered device token is required.'], 401);
        }

        $token = $device->currentAccessToken();

        if (! $token instanceof PersonalAccessToken || ! $token->can('sync')) {
            return response()->json(['message' => 'The device token is missing the sync ability.'], 401);
        }

        if ($this->isCrossSiteCookieRequest($request)) {
            return response()->json(['message' => 'Cross-site sync requests are not allowed.'], 403);
        }

        $user = $device->user;

        if ($device->isRevoked() || ! $user instanceof User) {
            $token->delete();

            return response()->json([
                'message' => 'This device has been revoked. Clear local data and register again.',
                'code' => 'device_revoked',
            ], 403)->withCookie(Cookie::forget(ResolveDeviceToken::COOKIE_NAME));
        }

        $device->forceFill(['last_seen_at' => now()])->save();
        $request->attributes->set('syncDevice', $device);
        $request->attributes->set('syncUser', $user);

        return $next($request);
    }

    private function isCrossSiteCookieRequest(Request $request): bool
    {
        if ($request->isMethodSafe()) {
            return false;
        }

        $fromCookie = (bool) $request->attributes->get('syncTokenFromCookie', false);

        if (! $fromCookie && $request->bearerToken() !== null) {
            return false;
        }

        $site = $request->header('Sec-Fetch-Site');

        if ($site !== null && in_array($site, ['cross-site', 'none'], true)) {
            return true;
        }

        $origin = $request->header('Origin');

        if ($origin === null || $origin === 'null') {
            return $fromCookie && $site !== 'same-origin';
        }

        $originHost = parse_url($origin, PHP_URL_HOST);
        $originScheme = parse_url($origin, PHP_URL_SCHEME);
        $originPort = parse_url($origin, PHP_URL_PORT);

        if (! is_string($originHost) || $originHost === '') {
            return true;
        }

        $scheme = is_string($originScheme) && $originScheme !== ''
            ? strtolower($originScheme)
            : strtolower($request->getScheme());
        $port = is_int($originPort) ? $originPort : ($scheme === 'https' ? 443 : 80);

        return strtolower($originHost) !== strtolower($request->getHost())
            || $port !== $request->getPort()
            || $scheme !== strtolower($request->getScheme());
    }
}
