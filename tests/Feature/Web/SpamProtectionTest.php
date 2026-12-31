<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Modules\User\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Honeypot\Honeypot;
use Tests\TestCase;

class SpamProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['honeypot.enabled' => true]);
        Notification::fake();
    }

    public static function forms(): array
    {
        return [
            'contact' => ['/en/contact/message', self::message()],
            'newsletter' => ['/en/subscribe', ['email' => 'bot@example.com']],
            'register' => ['/register', self::registration()],
            'password reset' => ['/password/email', ['email' => 'known@example.com']],
            'magic link' => ['/magic/send', ['email' => 'known@example.com']],
        ];
    }

    public static function pages(): array
    {
        return [['/en/contact'], ['/register'], ['/password/reset'], ['/magic/generate']];
    }

    #[Test]
    #[DataProvider('forms')]
    public function a_form_without_the_honeypot_fields_is_dropped(string $uri, array $data): void
    {
        $this->post($uri, $data)->assertOk()->assertContent('');

        $this->assertNothingStored();
    }

    #[Test]
    #[DataProvider('forms')]
    public function a_filled_trap_field_is_dropped(string $uri, array $data): void
    {
        $this->post($uri, $data + $this->honeypot('http://spam.test'))->assertOk()->assertContent('');

        $this->assertNothingStored();
    }

    #[Test]
    public function a_visitor_gets_through(): void
    {
        $this->submit('/en/contact/message', self::message());
        $this->submit('/en/subscribe', ['email' => 'ana@example.com']);
        $this->submit('/register', self::registration());

        $this->assertSame(1, DB::table('messages')->count());
        $this->assertSame(1, DB::table('newsletters')->count());
        $this->assertDatabaseHas('users', ['email' => 'bot@example.com']);
    }

    #[Test]
    #[DataProvider('pages')]
    public function the_pages_render_the_honeypot(string $uri): void
    {
        $this->get($uri)->assertOk()->assertSee('name="valid_from"', false);
    }

    #[Test]
    public function public_forms_are_limited_per_address(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->submit('/en/subscribe', ['email' => "n{$i}@example.com"]);
        }

        $this->submit('/en/subscribe', ['email' => 'n6@example.com'])->assertTooManyRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $this->submit('/en/subscribe', ['email' => 'n7@example.com']);

        $this->assertSame(6, DB::table('newsletters')->count());
    }

    #[Test]
    public function password_reset_mails_are_limited(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->submit('/password/email', ['email' => "n{$i}@example.com"])->assertRedirect();
        }

        $this->submit('/password/email', ['email' => 'n4@example.com'])->assertTooManyRequests();
    }

    private static function message(): array
    {
        return ['name' => 'Ana', 'email' => 'ana@example.com', 'subject' => 'Hello', 'phone' => '070123456', 'message' => str_repeat('A question about my order. ', 3)];
    }

    private static function registration(): array
    {
        return ['name' => 'Ana', 'email' => 'bot@example.com', 'password' => 'password1', 'password_confirmation' => 'password1'];
    }

    private function submit(string $uri, array $data): TestResponse
    {
        $honeypot = $this->honeypot();
        $this->travel(2)->seconds();

        return $this->post($uri, $data + $honeypot);
    }

    private function honeypot(string $trap = ''): array
    {
        $honeypot = app(Honeypot::class);

        return [$honeypot->nameFieldName() => $trap, $honeypot->validFromFieldName() => $honeypot->encryptedValidFrom()];
    }

    private function assertNothingStored(): void
    {
        $this->assertSame(0, DB::table('messages')->count());
        $this->assertSame(0, DB::table('newsletters')->count());
        $this->assertFalse(User::where('email', 'bot@example.com')->exists());
        Notification::assertNothingSent();
    }
}
