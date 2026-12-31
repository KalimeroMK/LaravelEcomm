<?php

declare(strict_types=1);

namespace Tests\Feature\Google2FA;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Google2fa\Models\Google2fa;
use Modules\Google2fa\Models\Google2faSetting;
use Modules\User\Models\User;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA as OneTimePassword;
use Tests\TestCase;

class TwoFactorLoginTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'JBSWY3DPEHPK3PXP';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['password' => bcrypt('password')]);
    }

    #[Test]
    public function a_password_alone_does_not_open_any_page(): void
    {
        $this->enableTwoFactor();

        $this->post('/login', ['email' => $this->user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($this->user);

        $this->get(route('user-profile'))->assertRedirect(route('admin.2fa.challenge'));
        $this->getJson(route('user-profile'))->assertForbidden();
        $this->post(route('admin.google-disable2fa'), ['current-password' => 'password'])
            ->assertRedirect(route('admin.2fa.challenge'));
        $this->assertTrue($this->user->loginSecurity()->first()->google2fa_enable);
        $this->get(route('admin.2fa.challenge'))->assertOk()->assertSee('one_time_password');
    }

    #[Test]
    public function the_right_code_opens_the_session(): void
    {
        $this->enableTwoFactor();
        $this->actingAs($this->user);

        $this->post(route('admin.2faVerify'), ['one_time_password' => '000000'])
            ->assertSessionHasErrors('one_time_password');
        $this->get(route('user-profile'))->assertRedirect(route('admin.2fa.challenge'));

        $this->post(route('admin.2faVerify'), ['one_time_password' => $this->code()])->assertRedirect(route('user-profile'));
        $this->get(route('user-profile'))->assertOk();
    }

    #[Test]
    public function a_code_confirmed_by_another_user_does_not_count(): void
    {
        $this->enableTwoFactor();

        $this->actingAs($this->user)
            ->withSession(['2fa_verified' => $this->user->id + 1])
            ->get(route('user-profile'))
            ->assertRedirect(route('admin.2fa.challenge'));
    }

    #[Test]
    public function code_guesses_are_limited(): void
    {
        $this->enableTwoFactor();
        $this->actingAs($this->user);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('admin.2faVerify'), ['one_time_password' => '000000'])->assertRedirect();
        }

        $this->post(route('admin.2faVerify'), ['one_time_password' => $this->code()])->assertTooManyRequests();
    }

    #[Test]
    public function a_user_can_turn_it_on_and_off(): void
    {
        $this->actingAs($this->user);

        $this->get(route('admin.2fa'))->assertOk()->assertSee('Generate Secret Key');
        $this->post(route('admin.generate2faSecret'))->assertRedirect(route('admin.2fa'));
        $this->get(route('admin.2fa'))->assertOk()->assertSee('Enable 2FA');

        $this->user->unsetRelation('loginSecurity');
        $secret = $this->user->loginSecurity()->first()->google2fa_secret;
        $this->post(route('admin.enable2fa'), ['secret' => $this->code($secret)]);
        $this->assertTrue($this->user->loginSecurity()->first()->google2fa_enable);
        $this->user->unsetRelation('loginSecurity');
        $this->get(route('user-profile'))->assertOk();

        $this->post(route('admin.google-disable2fa'), ['current-password' => 'wrong'])->assertSessionHasErrors();
        $this->assertTrue($this->user->loginSecurity()->first()->google2fa_enable);
        $this->post(route('admin.google-disable2fa'), ['current-password' => 'password']);
        $this->assertFalse($this->user->loginSecurity()->first()->google2fa_enable);
    }

    #[Test]
    public function an_enforced_user_is_sent_to_the_setup_page(): void
    {
        Google2faSetting::getSettings()->update(['enforce_for_users' => true]);

        $this->actingAs($this->user)->get(route('user-profile'))->assertRedirect(route('admin.2fa'));
        $this->get(route('admin.2fa'))->assertOk();
    }

    #[Test]
    public function the_api_gives_no_token_without_the_code(): void
    {
        $this->enableTwoFactor();
        $credentials = ['email' => $this->user->email, 'password' => 'password'];

        $this->postJson('/api/v1/login', $credentials)
            ->assertUnauthorized()
            ->assertJsonPath('errors.error', 'two_factor_required');
        $this->assertGuest('web');
        $this->assertSame(0, $this->user->tokens()->count());

        $this->postJson('/api/v1/login', $credentials + ['one_time_password' => $this->code()])->assertOk();
        $this->assertSame(1, $this->user->tokens()->count());
    }

    private function enableTwoFactor(): void
    {
        Google2fa::factory()->create([
            'user_id' => $this->user->id,
            'google2fa_enable' => true,
            'google2fa_secret' => self::SECRET,
        ]);
    }

    private function code(string $secret = self::SECRET): string
    {
        return (new OneTimePassword)->getCurrentOtp($secret);
    }
}
