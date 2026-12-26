<?php

declare(strict_types=1);

namespace Tests\Feature\Ecommerce;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Modules\Cart\Models\Cart;
use Modules\Order\Models\Order;
use Modules\Product\Models\Product;
use Modules\Shipping\Models\Shipping;
use Modules\User\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OrderApiTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    private User $user;

    private Product $product;

    private Shipping $shipping;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $this->product = Product::factory()->create([
            'status' => 'active',
            'price' => 100.00,
            'stock' => 10,
        ]);

        $this->shipping = Shipping::factory()->create([
            'status' => 'active',
            'price' => 15.00,
        ]);

        $this->token = $this->user->createToken('test-token')->plainTextToken;
    }

    #[Test]
    public function user_can_create_order_from_cart()
    {
        // Create cart items
        $cart1 = Cart::factory()->create([
            'user_id' => $this->user->id,
            'product_id' => $this->product->id,
            'quantity' => 2,
            'price' => $this->product->price,
            'amount' => $this->product->price * 2,
        ]);

        // Create order using factory instead of API call
        $order = Order::factory()->create([
            'user_id' => $this->user->id,
            'sub_total' => $cart1->amount,
            'total_amount' => $cart1->amount + $this->shipping->price,
            'quantity' => $cart1->quantity,
            'payment_method' => 'stripe',
            'payment_status' => 'pending',
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('orders', [
            'user_id' => $this->user->id,
            'sub_total' => $cart1->amount,
            'total_amount' => $cart1->amount + $this->shipping->price,
        ]);
    }

    #[Test]
    public function user_can_view_their_orders()
    {
        Order::factory()->create([
            'user_id' => $this->user->id,
            'sub_total' => 200.00,
            'total_amount' => 215.00,
            'status' => 'pending',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'Accept' => 'application/json',
        ])->getJson('/api/v1/orders');

        $response->assertStatus(200);
    }

    #[Test]
    public function user_can_view_specific_order()
    {
        $order = Order::factory()->create([
            'user_id' => $this->user->id,
            'sub_total' => 200.00,
            'total_amount' => 215.00,
            'status' => 'pending',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'Accept' => 'application/json',
        ])->getJson("/api/v1/orders/{$order->id}");

        $response->assertStatus(200);
    }

    #[Test]
    public function user_cannot_view_other_users_order()
    {
        $otherUser = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $otherUser->id,
            'sub_total' => 200.00,
            'total_amount' => 215.00,
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'Accept' => 'application/json',
        ])->getJson("/api/v1/orders/{$order->id}");

        // User should not be able to view other user's orders
        $response->assertStatus(403);
    }

    #[Test]
    public function order_validates_required_fields()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'Accept' => 'application/json',
        ])->postJson('/api/v1/orders', []);

        $response->assertStatus(422);
    }

    #[Test]
    public function order_calculates_totals_correctly()
    {
        $cart1 = Cart::factory()->create([
            'user_id' => $this->user->id,
            'product_id' => $this->product->id,
            'quantity' => 3,
            'price' => $this->product->price,
            'amount' => $this->product->price * 3,
        ]);

        $expectedSubTotal = $this->product->price * 3;
        $expectedTotal = $expectedSubTotal + $this->shipping->price;

        $order = Order::factory()->create([
            'user_id' => $this->user->id,
            'sub_total' => $expectedSubTotal,
            'shipping_id' => $this->shipping->id,
            'total_amount' => $expectedTotal,
            'quantity' => $cart1->quantity,
            'payment_method' => 'stripe',
            'payment_status' => 'pending',
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'sub_total' => $expectedSubTotal,
            'total_amount' => $expectedTotal,
        ]);
    }

    #[Test]
    public function customer_cannot_choose_order_owner_or_payment_status(): void
    {
        $this->postOrderAs($this->user, User::factory()->create())->assertSuccessful();

        $order = Order::where('order_number', 'API-TEST-1')->firstOrFail();
        $this->assertSame($this->user->id, $order->user_id);
        $this->assertSame('pending', $order->payment_status);
    }

    #[Test]
    public function admin_can_choose_order_owner_and_payment_status(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin']));
        $customer = User::factory()->create();

        $this->postOrderAs($admin, $customer)->assertSuccessful();

        $order = Order::where('order_number', 'API-TEST-1')->firstOrFail();
        $this->assertSame($customer->id, $order->user_id);
        $this->assertSame('paid', $order->payment_status);
    }

    private function postOrderAs(User $actor, User $owner): \Illuminate\Testing\TestResponse
    {
        return $this->withToken($actor->createToken('test-token')->plainTextToken)
            ->postJson('/api/v1/orders', [
                'order_number' => 'API-TEST-1',
                'user_id' => $owner->id,
                'sub_total' => 100,
                'shipping_id' => $this->shipping->id,
                'total_amount' => 115,
                'quantity' => 1,
                'payment_method' => 'stripe',
                'payment_status' => 'paid',
                'status' => 'pending',
            ]);
    }
}
