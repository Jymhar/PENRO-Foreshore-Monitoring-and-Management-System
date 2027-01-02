<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveDeviceToken;
use App\Models\ActivityLog;
use App\Models\RegisteredDevice;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class LogoutController extends Controller
{
    /**
     * Sign the administrator out and invalidate the session.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            ActivityLog::create([
                'user_id' => $user->id,
                'action' => 'auth.logout',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'description' => 'Administrator signed out.',
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 500),
            ]);
        }

        $this->revokeBrowserSyncToken($request, $user);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->withCookie(Cookie::forget(ResolveDeviceToken::COOKIE_NAME));
    }

    /**
     * Delete the current browser's sync credential so it cannot be reused after sign-out.
     */
    private function revokeBrowserSyncToken(Request $request, ?User $user): void
    {
        if (! $user instanceof User) {
            return;
        }

        $rawToken = $request->cookie(ResolveDeviceToken::COOKIE_NAME);

        if (! is_string($rawToken) || $rawToken === '') {
            return;
        }

        $candidate = str_contains($rawToken, '|') ? $rawToken : rawurldecode($rawToken);
        $token = PersonalAccessToken::findToken($candidate);

        if (! $token instanceof PersonalAccessToken) {
            return;
        }

        $device = $token->tokenable;

        if ($device instanceof RegisteredDevice && (int) $device->user_id === (int) $user->id) {
            $device->tokens()->delete();
        }
    }
}
