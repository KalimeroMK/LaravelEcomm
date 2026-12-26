<?php

declare(strict_types=1);

namespace Tests\Feature\Ecommerce;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cart\Models\Cart;
use Modules\Order\Models\Order;
use Modules\Product\Models\Product;
use Modules\User\Models\User;
use Omnipay\Common\Http\Client;
use Omnipay\PayPal\RestGateway;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PaypalCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const string SUCCESS_URL = '/payment/success?paymentId=PAY-1&PayerID=BUYER-1';

    private User $user;

    /** @var array<int, array<string, mixed>> */
    private array $paypalRequests = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Cart::factory()->create([
            'user_id' => $this->user->id,
            'product_id' => Product::factory()->create(['status' => 'active', 'price' => 50])->id,
            'price' => 50,
            'quantity' => 1,
            'amount' => 50,
            'order_id' => null,
        ]);
    }

    #[Test]
    public function charge_uses_the_order_total_and_remembers_the_payment(): void
    {
        $this->fakePaypal(new Response(201, [], json_encode([
            'id' => 'PAY-1',
            'state' => 'created',
            'links' => [
                ['rel' => 'approval_url', 'href' => 'https://paypal.test/approve'],
                ['rel' => 'execute', 'href' => 'https://paypal.test/v1/payments/payment/PAY-1/execute'],
            ],
        ])));

        $this->checkout(paymentId: null)->get('/payment')
            ->assertRedirect('https://paypal.test/approve')
            ->assertSessionHas('pending_order.paypal_payment_id', 'PAY-1');

        $body = json_decode((string) $this->paypalRequests[0]['request']->getBody(), true);
        $this->assertSame('65.00', $body['transactions'][0]['amount']['total']);
    }

    #[Test]
    public function completed_payment_creates_a_paid_order(): void
    {
        $this->fakePaypal($this->execution('completed'));

        $this->checkout()->get(self::SUCCESS_URL)->assertSessionMissing('pending_order');

        $order = Order::where('user_id', $this->user->id)->sole();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('PAY-1', $order->transaction_reference);
        $this->assertStringEndsWith('/PAY-1/execute', $this->paypalRequests[0]['request']->getUri()->getPath());
    }

    #[Test]
    public function pending_sale_creates_an_unpaid_order(): void
    {
        $this->fakePaypal($this->execution('pending'));

        $this->checkout()->get(self::SUCCESS_URL);

        $this->assertSame('pending', Order::where('user_id', $this->user->id)->sole()->payment_status);
    }

    #[Test]
    public function opening_the_success_page_without_paying_creates_no_order(): void
    {
        $this->fakePaypal();

        $this->checkout(paymentId: null)->get('/payment/success')->assertRedirect(route('front.checkout'));

        $this->assertNoOrder();
        $this->assertCount(0, $this->paypalRequests);
    }

    #[Test]
    public function a_payment_for_another_order_is_rejected(): void
    {
        $this->fakePaypal();

        $this->checkout(paymentId: 'PAY-2')->get(self::SUCCESS_URL)->assertRedirect(route('front.checkout'));

        $this->assertNoOrder();
        $this->assertCount(0, $this->paypalRequests);
    }

    #[Test]
    public function a_payment_paypal_refuses_creates_no_order(): void
    {
        $this->fakePaypal(new Response(400, [], json_encode([
            'name' => 'PAYMENT_NOT_APPROVED_FOR_EXECUTION',
            'message' => 'Payer has not approved payment',
        ])));

        $this->checkout()->get(self::SUCCESS_URL)->assertRedirect(route('front.checkout'));

        $this->assertNoOrder();
    }

    #[Test]
    public function a_cart_changed_after_checkout_is_not_charged(): void
    {
        $this->fakePaypal();
        Cart::where('user_id', $this->user->id)->update(['amount' => 500]);

        $this->checkout()->get(self::SUCCESS_URL)->assertRedirect(route('front.checkout'));

        $this->assertNoOrder();
        $this->assertCount(0, $this->paypalRequests);
    }

    private function checkout(?string $paymentId = 'PAY-1'): static
    {
        return $this->actingAs($this->user)->withSession(['pending_order' => array_filter([
            'user_id' => $this->user->id,
            'sub_total' => 50.0,
            'total_amount' => 65.0,
            'quantity' => 1,
            'payment_method' => 'paypal',
            'payment_status' => 'pending',
            'status' => 'pending',
            'paypal_payment_id' => $paymentId,
        ])]);
    }

    private function fakePaypal(Response ...$responses): void
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->paypalRequests));

        $gateway = new RestGateway(new Client(new GuzzleClient(['handler' => $stack, 'http_errors' => false])));
        $gateway->setToken('test-token');
        $gateway->setTokenExpires(time() + 3600);

        $this->app->instance(RestGateway::class, $gateway);
    }

    private function execution(string $saleState): Response
    {
        return new Response(200, [], json_encode([
            'id' => 'PAY-1',
            'state' => 'approved',
            'transactions' => [['related_resources' => [['sale' => ['id' => 'SALE-1', 'state' => $saleState]]]]],
        ]));
    }

    private function assertNoOrder(): void
    {
        $this->assertSame(0, Order::where('user_id', $this->user->id)->count());
    }
}
