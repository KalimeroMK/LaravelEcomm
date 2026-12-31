<?php

declare(strict_types=1);

namespace Tests\Feature\Ecommerce;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Mockery\MockInterface;
use Modules\Billing\Actions\Stripe\CreateStripeChargeAction;
use Modules\Billing\DTOs\StripeDTO;
use Modules\Cart\Models\Cart;
use Modules\Order\Models\Order;
use Modules\Order\Notifications\OrderPlacedNotification;
use Modules\Product\Models\Product;
use Modules\User\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Stripe\Charge;
use Tests\TestCase;

class PaymentIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->user = User::factory()->create();
    }

    public static function unpayableOrders(): array
    {
        return [
            'already paid' => [['payment_status' => 'paid']],
            'cancelled' => [['status' => 'cancelled']],
            'waits for paypal' => [['payment_method' => 'paypal']],
        ];
    }

    public static function invalidQuantities(): array
    {
        return ['negative' => [-9], 'zero' => [0], 'text' => ['abc']];
    }

    #[Test]
    public function api_card_payment_charges_the_order_total(): void
    {
        $order = $this->order($this->user);
        $this->expectCharge(5000.0);

        $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/v1/stripe', ['order_id' => $order->id, 'stripeToken' => 'tok', 'amount' => 1, 'currency' => 'mkd'])
            ->assertOk();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('ch_test', $order->transaction_reference);
    }

    #[Test]
    public function api_card_payment_rejects_an_order_of_another_customer(): void
    {
        $order = $this->order(User::factory()->create());
        $this->expectNoCharge();

        $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/v1/stripe', ['order_id' => $order->id, 'stripeToken' => 'tok'])
            ->assertJsonValidationErrors('order_id');

        $this->assertSame('pending', $order->refresh()->payment_status);
    }

    #[Test]
    #[DataProvider('unpayableOrders')]
    public function api_card_payment_does_not_charge_an_unpayable_order(array $attributes): void
    {
        $order = $this->order($this->user, $attributes);
        $this->expectNoCharge();

        $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/v1/stripe', ['order_id' => $order->id, 'stripeToken' => 'tok'])
            ->assertStatus(400);
    }

    #[Test]
    public function web_card_payment_charges_the_checkout_total(): void
    {
        $this->cartLine(100);
        $this->expectCharge(115.0);

        $this->actingAs($this->user)
            ->withSession(['pending_order' => $this->pendingOrder(100, 115), 'coupon' => ['value' => 90, 'discount' => 0]])
            ->post(route('stripe.post'), ['stripeToken' => 'tok'])
            ->assertRedirect(route('orders.index'));

        $order = Order::firstOrFail();
        $this->assertEquals(115, $order->total_amount);
        $this->assertSame('buyer@example.com', $order->email);
    }

    #[Test]
    public function web_card_payment_is_refused_when_the_cart_changed(): void
    {
        $this->cartLine(500);
        $this->expectNoCharge();

        $this->actingAs($this->user)
            ->withSession(['pending_order' => $this->pendingOrder(100, 115)])
            ->post(route('stripe.post'), ['stripeToken' => 'tok'])
            ->assertRedirect(route('front.checkout'));

        $this->assertSame(0, Order::count());
    }

    #[Test]
    #[DataProvider('invalidQuantities')]
    public function cart_update_ignores_a_quantity_below_one(int|string $quantity): void
    {
        $line = $this->cartLine(100);

        $this->actingAs($this->user)
            ->post(route('cart-update'), ['quantity' => [$quantity], 'qty_id' => [$line->id]])
            ->assertRedirect();

        $line->refresh();
        $this->assertSame(1, (int) $line->quantity);
        $this->assertEquals(100, $line->amount);
    }

    #[Test]
    public function cart_update_leaves_an_ordered_line_alone(): void
    {
        $line = $this->cartLine(100);
        $line->update(['order_id' => $this->order($this->user)->id]);

        $this->actingAs($this->user)->post(route('cart-update'), ['quantity' => [7], 'qty_id' => [$line->id]]);

        $this->assertSame(1, (int) $line->refresh()->quantity);
    }

    #[Test]
    public function adding_a_negative_quantity_is_rejected(): void
    {
        $product = $this->product(100);

        $this->actingAs($this->user)
            ->post(route('single-add-to-cart'), ['slug' => $product->slug, 'quantity' => -3])
            ->assertSessionHasErrors('quantity');
        $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/v1/carts', ['slug' => $product->slug, 'quantity' => -3])
            ->assertUnprocessable()->assertJsonStructure(['quantity']);
        $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/v1/carts', ['slug' => $product->slug, 'quantity' => 51])
            ->assertUnprocessable()->assertJsonStructure(['quantity']);
    }

    #[Test]
    public function api_cart_update_uses_the_price_of_the_new_product(): void
    {
        $line = $this->cartLine(1);
        $expensive = $this->product(999);

        $this->actingAs($this->user, 'sanctum')
            ->putJson('/api/v1/carts/'.$line->id, ['slug' => $expensive->slug, 'quantity' => 20])
            ->assertOk();

        $line->refresh();
        $this->assertEquals(999, $line->price);
        $this->assertEquals(19980, $line->amount);
    }

    #[Test]
    public function a_cash_order_keeps_the_delivery_details(): void
    {
        $this->cartLine(100);

        $this->actingAs($this->user)->post(route('front.cart.order', ['locale' => 'en']), [
            'first_name' => 'Ana', 'last_name' => 'Test', 'email' => 'buyer@example.com', 'phone' => '070123456',
            'address1' => 'Street 1', 'city' => 'Skopje', 'country' => 'MK', 'post_code' => '1000', 'payment_method' => 'cod',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'first_name' => 'Ana', 'last_name' => 'Test', 'email' => 'buyer@example.com', 'phone' => '070123456',
            'address1' => 'Street 1', 'city' => 'Skopje', 'country' => 'MK', 'post_code' => '1000',
        ]);
    }

    #[Test]
    public function a_guest_gets_the_order_confirmation(): void
    {
        $order = $this->order(null, ['email' => 'guest@example.com']);
        $order->notifyCustomer(new OrderPlacedNotification($order));

        Notification::assertSentOnDemand(OrderPlacedNotification::class);
    }

    private function product(float $price): Product
    {
        return Product::factory()->create(['status' => 'active', 'price' => $price, 'stock' => 50]);
    }

    private function cartLine(float $price): Cart
    {
        return Cart::factory()->create([
            'user_id' => $this->user->id, 'product_id' => $this->product($price)->id,
            'price' => $price, 'quantity' => 1, 'amount' => $price, 'order_id' => null,
        ]);
    }

    private function order(?User $owner, array $attributes = []): Order
    {
        return Order::factory()->create($attributes + [
            'user_id' => $owner?->id, 'total_amount' => 5000, 'payment_method' => 'cod',
            'payment_status' => 'pending', 'status' => 'pending',
        ]);
    }

    private function pendingOrder(float $subTotal, float $total): array
    {
        return [
            'user_id' => $this->user->id, 'sub_total' => $subTotal, 'total_amount' => $total, 'quantity' => 1,
            'payment_method' => 'stripe', 'payment_status' => 'pending', 'status' => 'pending',
            'email' => 'buyer@example.com',
        ];
    }

    private function expectCharge(float $amount): void
    {
        $this->mockCharge(fn (MockInterface $mock) => $mock->shouldReceive('execute')->once()
            ->withArgs(fn (StripeDTO $dto): bool => $dto->amount === $amount && $dto->currency === 'usd')
            ->andReturn(new Charge('ch_test')));
    }

    private function expectNoCharge(): void
    {
        $this->mockCharge(fn (MockInterface $mock) => $mock->shouldNotReceive('execute'));
    }

    private function mockCharge(callable $expectation): void
    {
        $mock = Mockery::mock(CreateStripeChargeAction::class);
        $expectation($mock);
        $this->app->instance(CreateStripeChargeAction::class, $mock);
    }
}
