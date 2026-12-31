<?php

declare(strict_types=1);

namespace Modules\Google2fa\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Google2fa\Actions\Enforce2FAAction;
use Modules\User\Models\User;
use Symfony\Component\HttpFoundation\Response;

/**
 * Holds a logged-in session back until its one-time password is confirmed.
 */
class Google2faMiddleware
{
    /** Session key holding the id of the user who passed the check. */
    public const SESSION_KEY = '2fa_verified';

    private const VERIFY_ROUTES = [
        'admin.2fa.challenge',
        'admin.2faVerify',
        'admin.2fa.recovery-code.verify',
        'logout',
    ];

    private const SETUP_ROUTES = [
        'admin.2fa',
        'admin.generate2faSecret',
        'admin.enable2fa',
        'logout',
    ];

    public function __construct(private readonly Enforce2FAAction $enforce2FAAction) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if ($user->loginSecurity?->google2fa_enable) {
            if ($request->session()->get(self::SESSION_KEY) === $user->id
                || $request->routeIs(...self::VERIFY_ROUTES)) {
                return $next($request);
            }

            return $this->deny($request, 'admin.2fa.challenge');
        }

        if ($request->routeIs(...self::SETUP_ROUTES) || ! $this->enforce2FAAction->execute($user)) {
            return $next($request);
        }

        return $this->deny($request, 'admin.2fa');
    }

    private function deny(Request $request, string $route): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Two factor authentication required.'], 403);
        }

        return redirect()->guest(route($route));
    }
}
