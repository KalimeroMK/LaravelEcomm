<?php

declare(strict_types=1);

namespace Modules\User\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Modules\Google2fa\Actions\Enforce2FAAction;
use Modules\Google2fa\Actions\Verify2FAAction;
use Modules\User\Models\User;

readonly class LoginUserAction
{
    public function __construct(
        private Enforce2FAAction $enforce2FAAction,
        private Verify2FAAction $verify2FAAction
    ) {}

    /**
     * @return array{token: string, name: string}|array{two_factor_required: true}|null
     */
    public function execute(string $email, string $password, ?string $oneTimePassword = null): ?array
    {
        $twoFactorPassed = true;

        $loggedIn = Auth::attemptWhen(
            ['email' => $email, 'password' => $password],
            function (User $user) use ($oneTimePassword, &$twoFactorPassed): bool {
                return $twoFactorPassed = $this->passesTwoFactor($user, $oneTimePassword);
            }
        );

        if (! $twoFactorPassed) {
            return ['two_factor_required' => true];
        }

        if (! $loggedIn) {
            return null;
        }

        /** @var User&Authenticatable $user */
        $user = Auth::user();

        return [
            'token' => $user->createToken('MyAuthApp')->plainTextToken,
            'name' => $user->name,
        ];
    }

    private function passesTwoFactor(User $user, ?string $oneTimePassword): bool
    {
        if ($user->loginSecurity?->google2fa_enable) {
            return $oneTimePassword !== null
                && $this->verify2FAAction->execute($user->loginSecurity, $oneTimePassword);
        }

        return ! $this->enforce2FAAction->execute($user);
    }
}
