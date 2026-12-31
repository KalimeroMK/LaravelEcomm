<?php

declare(strict_types=1);

namespace Tests\Feature\Ecommerce;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Modules\Billing\Models\NanoPayment;
use Modules\Cart\Models\Cart;
use Modules\Order\Models\Order;
use Modules\Order\Notifications\OrderPlacedNotification;
use Modules\Product\Models\Product;
use Modules\User\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NanoCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const string ACCOUNT = 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3';

    private User $user;

    private Product $product;

    private bool $nodeIsDown = false;

    private ?float $price = 0.25;

    /** @var array<string, string> */
    private array $receivable = [];

    /** @var array<int, array<string, string>> */
    private array $history = [];

    /** @var array<string, array<string, mixed>> */
    private array $blocks = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['nano.account' => self::ACCOUNT, 'nano.rpc_url' => 'https://node.test', 'nano.price_url' => 'https://price.test']);
        Notification::fake();
        Http::preventStrayRequests();
        Http::fake([
            'price.test*' => fn () => Http::response(['nano' => $this->price === null ? [] : ['usd' => $this->price]]),
            'node.test*' => fn (Request $request) => $this->node($request),
        ]);

        $this->user = User::factory()->create();
        $this->product = Product::factory()->create(['status' => 'active', 'price' => 50, 'stock' => 10]);
    }

    #[Test]
    public function checkout_creates_a_pending_order_and_shows_the_exact_amount(): void
    {
        $payment = $this->checkout();

        $this->assertSame('nano', $payment->order->payment_method);
        $this->assertSame('pending', $payment->order->payment_status);
        $this->assertSame(9, $this->product->refresh()->stock);
        // 50 USD at 0.25 is 200 XNO, plus less than 0.01 to tell orders apart.
        $this->assertMatchesRegularExpression('/^200\.00\d{4}$/', $payment->amountXno());
        $this->assertNotSame('200.000000', $payment->amountXno());

        $this->get(route('nano.show', $payment))->assertOk()
            ->assertSee($payment->amountXno())
            ->assertSee(self::ACCOUNT)
            ->assertSee($payment->uri(), false);
        Notification::assertNothingSent();
    }

    #[Test]
    public function two_orders_with_the_same_total_get_their_own_payment(): void
    {
        $first = $this->checkout();
        $second = $this->checkout();
        $this->assertNotSame($first->amount_raw, $second->amount_raw);

        $this->pay($second);
        $this->artisan('nano:check-payments')->assertSuccessful();

        $this->assertSame('pending', $first->order->refresh()->payment_status);
        $this->assertSame('paid', $second->order->refresh()->payment_status);
    }

    #[Test]
    public function a_confirmed_payment_marks_the_order_paid_once(): void
    {
        $payment = $this->checkout();
        $hash = $this->pay($payment);

        $this->getJson(route('nano.status', $payment))->assertExactJson(['state' => 'paid']);
        $this->artisan('nano:check-payments')->assertSuccessful();

        $this->assertSame($hash, $payment->order->refresh()->transaction_reference);
        $this->assertSame('pending', $payment->order->status);
        Notification::assertSentToTimes($this->user, OrderPlacedNotification::class, 1);
    }

    #[Test]
    public function a_payment_the_wallet_already_received_is_found(): void
    {
        $payment = $this->checkout();
        $hash = $this->pay($payment);
        $this->receive($hash, $payment->amount_raw);

        $this->getJson(route('nano.status', $payment))->assertExactJson(['state' => 'paid']);

        // The customer's send block is the reference, wherever the payment was found.
        $this->assertSame($hash, $payment->order->refresh()->transaction_reference);
    }

    #[Test]
    public function blocks_that_do_not_pay_this_order_are_ignored(): void
    {
        $payment = $this->checkout();
        $this->pay($payment, ['confirmed' => 'false']);
        $this->pay($payment, ['subtype' => 'receive']);
        $this->pay($payment, ['local_timestamp' => (string) now()->subDay()->getTimestamp()]);
        $this->pay($payment, ['contents' => ['link_as_account' => 'nano_1111111111111111111111111111111111111111111111111111hifc8npp']]);
        $this->receivable[str_repeat('A', 64)] = $payment->amount_raw.'0';

        $this->getJson(route('nano.status', $payment))->assertExactJson(['state' => 'waiting']);
        $this->assertSame('pending', $payment->order->refresh()->payment_status);
    }

    #[Test]
    public function an_unpaid_order_is_cancelled_and_its_stock_returned(): void
    {
        $payment = $this->checkout();

        $this->travel(35)->minutes();
        $this->artisan('nano:check-payments')->assertSuccessful();
        $this->assertSame('pending', $payment->order->refresh()->status);
        $this->get(route('nano.show', $payment))->assertOk()->assertDontSee(self::ACCOUNT);

        $this->travel(10)->minutes();
        $this->artisan('nano:check-payments')->assertSuccessful();
        $this->artisan('nano:check-payments')->assertSuccessful();
        $this->assertSame('cancelled', $payment->order->refresh()->status);
        $this->assertSame(10, $this->product->refresh()->stock);
    }

    #[Test]
    public function a_node_outage_does_not_cancel_the_order(): void
    {
        $payment = $this->checkout();
        $this->travel(2)->hours();
        $this->nodeIsDown = true;

        $this->artisan('nano:check-payments')->assertFailed();

        $this->assertSame('pending', $payment->order->refresh()->status);
    }

    #[Test]
    public function a_late_payment_is_recorded_without_reopening_the_order(): void
    {
        $payment = $this->checkout();
        $this->travel(1)->hours();
        $this->artisan('nano:check-payments')->assertSuccessful();
        $hash = $this->pay($payment);

        $this->artisan('nano:check-payments', ['--late' => true])->assertSuccessful();

        $order = $payment->order->refresh();
        $this->assertSame(['cancelled', 'paid', $hash], [$order->status, $order->payment_status, $order->transaction_reference]);
        $this->getJson(route('nano.status', $payment))->assertExactJson(['state' => 'late']);
        Notification::assertNothingSent();
    }

    #[Test]
    public function no_order_is_created_when_the_node_or_the_price_is_unavailable(): void
    {
        $this->nodeIsDown = true;
        $this->postOrder()->assertSessionHas('error');

        $this->nodeIsDown = false;
        $this->price = null;
        $this->postOrder()->assertSessionHas('error');

        config(['nano.account' => '']);
        $this->postOrder()->assertSessionHas('error');

        $this->assertSame(0, Order::count());
        $this->assertSame(10, $this->product->refresh()->stock);
    }

    private function checkout(): NanoPayment
    {
        $response = $this->postOrder();
        $payment = NanoPayment::latest('id')->firstOrFail();
        $response->assertRedirect(route('nano.show', $payment));

        return $payment;
    }

    private function postOrder(): TestResponse
    {
        Cart::where('user_id', $this->user->id)->whereNull('order_id')->delete();
        Cart::factory()->create([
            'user_id' => $this->user->id,
            'product_id' => $this->product->id,
            'price' => 50,
            'quantity' => 1,
            'amount' => 50,
            'order_id' => null,
        ]);

        return $this->actingAs($this->user)->post(route('front.cart.order'), [
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.com',
            'phone' => '5551234',
            'country' => 'US',
            'city' => 'Boston',
            'address1' => '1 Test Ave',
            'post_code' => '02101',
            'payment_method' => 'nano',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function pay(NanoPayment $payment, array $overrides = []): string
    {
        $hash = mb_strtoupper(hash('sha256', 'send'.count($this->blocks)));
        $this->receivable[$hash] = $payment->amount_raw;
        $this->blocks[$hash] = [
            'amount' => $payment->amount_raw,
            'confirmed' => 'true',
            'subtype' => 'send',
            'local_timestamp' => (string) now()->getTimestamp(),
            'contents' => ['link_as_account' => self::ACCOUNT],
            ...$overrides,
        ];

        return $hash;
    }

    private function receive(string $sendHash, string $amountRaw): void
    {
        unset($this->receivable[$sendHash]);
        $hash = mb_strtoupper(hash('sha256', 'receive'.$sendHash));
        $this->blocks[$hash] = ['subtype' => 'receive', 'contents' => ['link' => $sendHash]];
        $this->history[] = ['type' => 'receive', 'amount' => $amountRaw, 'hash' => $hash, 'local_timestamp' => (string) now()->getTimestamp()];
    }

    private function node(Request $request): mixed
    {
        if ($this->nodeIsDown) {
            return Http::response('Bad gateway', 502);
        }

        return Http::response(match ($request['action']) {
            'receivable' => ['blocks' => $this->receivable ?: ''],
            'account_history' => ['history' => $this->history ?: ''],
            'block_info' => $this->blocks[$request['hash']] ?? ['error' => 'Block not found'],
        });
    }
}
