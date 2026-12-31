<?php

declare(strict_types=1);

namespace Tests\Feature\User;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Modules\Attribute\Models\Attribute;
use Modules\Billing\Models\Invoice;
use Modules\Cart\Models\Cart;
use Modules\Order\Models\Order;
use Modules\Product\Models\Product;
use Modules\Shipping\Models\Shipping;
use Modules\User\Database\Seeders\PermissionTableSeeder;
use Modules\User\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CustomerAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionTableSeeder::class);
        $this->customer = User::factory()->create();
        $this->customer->assignRole('client');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('super-admin');
    }

    public static function adminPages(): array
    {
        return [['/activity'], ['/translations'], ['/admin/attributes'], ['/admin/income'], ['/admin/post/export']];
    }

    public static function adminEndpoints(): array
    {
        return [
            ['GET', '/api/v1/settings'],
            ['GET', '/api/v1/settings/payment'],
            ['GET', '/api/v1/settings/email'],
            ['GET', '/api/v1/orders/income/chart'],
            ['GET', '/api/v1/product-stats'],
            ['POST', '/api/v1/openai/generate-text'],
            ['POST', '/api/products/generate-description'],
        ];
    }

    #[Test]
    #[DataProvider('adminPages')]
    public function admin_pages_are_closed_to_customers(string $uri): void
    {
        $this->actingAs($this->customer)->get($uri)->assertForbidden();
        $this->actingAs($this->admin)->get($uri)->assertOk();
    }

    #[Test]
    #[DataProvider('adminEndpoints')]
    public function admin_endpoints_are_closed_to_customers(string $method, string $uri): void
    {
        $this->actingAs($this->customer, 'sanctum')->json($method, $uri)->assertForbidden();
    }

    #[Test]
    public function a_customer_cannot_change_shop_records(): void
    {
        $attribute = Attribute::factory()->create();
        $order = Order::factory()->create(['user_id' => $this->customer->id, 'status' => 'pending']);
        $invoice = Invoice::factory()->create(['user_id' => $this->admin->id]);

        $this->actingAs($this->customer)->delete('/admin/attributes/'.$attribute->id)->assertForbidden();
        $this->actingAs($this->customer)->delete('/activity/clear-activity')->assertForbidden();
        $this->actingAs($this->customer)->get('/invoices/'.$invoice->id.'/download')->assertForbidden();
        $this->actingAs($this->customer, 'sanctum')->putJson('/api/v1/orders/'.$order->id, ['status' => 'delivered'])->assertForbidden();
        $this->actingAs($this->customer, 'sanctum')->deleteJson('/api/v1/orders/'.$order->id)->assertForbidden();
        $this->actingAs($this->customer, 'sanctum')->getJson('/api/v1/orders/'.$order->id)->assertOk();

        $this->assertModelExists($attribute);
        $this->assertSame('pending', $order->refresh()->status);
    }

    #[Test]
    public function generating_a_description_needs_a_login(): void
    {
        $this->postJson('/api/products/generate-description', ['title' => 'x'])->assertUnauthorized();
        $this->postJson('/generate-description', ['title' => 'x'])->assertUnauthorized();
    }

    #[Test]
    public function the_click_tracker_only_redirects_to_the_shop(): void
    {
        $this->get('/email/track/click?url=https://evil.test/x')->assertRedirect('/');
        $this->get('/email/track/click?url='.urlencode('//evil.test'))->assertRedirect('/');
        $this->get('/email/track/click?url='.urlencode(url('/en/blog')))->assertRedirect(url('/en/blog'));
    }

    #[Test]
    public function checkout_asks_for_the_shipping_method(): void
    {
        $shipping = Shipping::factory()->create(['price' => 15]);
        $product = Product::factory()->create(['status' => 'active', 'price' => 20, 'stock' => 5]);
        Cart::factory()->create([
            'user_id' => $this->customer->id, 'product_id' => $product->id,
            'price' => 20, 'quantity' => 1, 'amount' => 20, 'order_id' => null,
        ]);
        $form = [
            'first_name' => 'a', 'last_name' => 'b', 'address1' => 'x', 'phone' => '123',
            'email' => 'a@example.com', 'payment_method' => 'cod',
        ];

        $this->actingAs($this->customer)->post('/en/cart/order', $form)->assertSessionHas('error');
        $this->actingAs($this->customer)->post('/en/cart/order', $form + ['shipping' => 9999])->assertSessionHas('error');
        $this->assertSame(0, Order::count());

        $this->actingAs($this->customer)->post('/en/cart/order', $form + ['shipping' => $shipping->id]);
        $this->assertEquals(35, Order::firstOrFail()->total_amount);
    }

    #[Test]
    public function the_visitor_address_comes_from_the_trusted_proxy(): void
    {
        config(['app.trusted_proxies' => '*']);
        (new AppServiceProvider($this->app))->boot();
        $this->app['router']->get('_ip', fn (Request $request): array => [$request->ip(), $request->getHost()]);

        // The proxy appends the address it saw; whatever is left of it can be forged.
        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.90.0.5'])
            ->getJson('/_ip', ['X-Forwarded-For' => '1.1.1.1, 203.0.113.7', 'X-Forwarded-Host' => 'evil.test']);

        TrustProxies::flushState();
        $response->assertExactJson(['203.0.113.7', 'localhost']);
    }
}
