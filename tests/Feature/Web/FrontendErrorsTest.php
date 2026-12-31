<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cart\Jobs\SendAbandonedCartFirstEmailJob;
use Modules\Cart\Jobs\SendAbandonedCartSecondEmailJob;
use Modules\Cart\Jobs\SendAbandonedCartThirdEmailJob;
use Modules\Message\Models\Message;
use Modules\Product\Models\Product;
use Modules\User\Models\User;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FrontendErrorsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function feed_lists_active_products_only(): void
    {
        $active = Product::factory()->create(['status' => 'active']);
        $inactive = Product::factory()->create(['status' => 'inactive']);

        $this->get('/feed')
            ->assertOk()
            ->assertSee('/product-detail/'.$active->slug, false)
            ->assertDontSee('/product-detail/'.$inactive->slug, false);
    }

    #[Test]
    public function missing_page_returns_not_found(): void
    {
        $this->get('/en/pages/no-such-page')->assertNotFound();
    }

    #[Test]
    public function click_with_a_numeric_string_is_recorded(): void
    {
        $product = Product::factory()->create();

        $this->post('/api/v1/product-tracking/click', ['product_id' => (string) $product->id])->assertOk();

        $this->assertDatabaseHas('product_clicks', ['product_id' => $product->id]);
    }

    #[Test]
    public function admin_header_links_to_unread_messages(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'admin']));
        $message = Message::factory()->create(['read_at' => null]);

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee(route('message.show', $message->id), false);
    }

    #[Test]
    public function abandoned_cart_jobs_are_dropped_when_the_cart_is_gone(): void
    {
        foreach ([SendAbandonedCartFirstEmailJob::class, SendAbandonedCartSecondEmailJob::class, SendAbandonedCartThirdEmailJob::class] as $job) {
            $this->assertTrue((new ReflectionClass($job))->getDefaultProperties()['deleteWhenMissingModels']);
        }
    }

    #[Test]
    public function home_page_loads_images_lazily(): void
    {
        Product::factory()->count(2)->create(['status' => 'active']);

        $this->get('/en')->assertOk()->assertSee('loading="lazy"', false);
    }
}
