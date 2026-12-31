<?php

declare(strict_types=1);

namespace Tests\Feature\Product;

use Elastic\Elasticsearch\ClientBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Modules\Brand\Models\Brand;
use Modules\Category\Models\Category;
use Modules\Product\Models\Product;
use Modules\Product\Services\ElasticsearchService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Runs against a real server: ELASTICSEARCH_TEST_URL=http://127.0.0.1:9200
 */
class ElasticsearchLiveTest extends TestCase
{
    use RefreshDatabase;

    private const INDEX = 'products_live_test';

    #[Test]
    public function products_are_indexed_and_found(): void
    {
        $url = getenv('ELASTICSEARCH_TEST_URL');

        if (! $url) {
            $this->markTestSkipped('ELASTICSEARCH_TEST_URL is not set.');
        }

        $parts = parse_url($url);
        config([
            'elasticsearch.enabled' => true,
            'elasticsearch.index' => self::INDEX,
            'elasticsearch.hosts' => [['host' => $parts['host'], 'port' => $parts['port'] ?? 9200, 'scheme' => $parts['scheme']]],
        ]);
        Log::spy();

        $brand = Brand::factory()->create();
        $category = Category::factory()->create(['title' => 'Notebooks']);
        $cheap = Product::factory()->create(['title' => 'Laptop Basic', 'summary' => 'x', 'description' => 'x', 'sku' => 'LAP-1', 'price' => 10, 'status' => 'active', 'brand_id' => $brand->id]);
        $dear = Product::factory()->create(['title' => 'Laptop Deluxe', 'summary' => 'x', 'description' => 'x', 'sku' => 'LAP-2', 'price' => 20, 'status' => 'active', 'brand_id' => $brand->id]);
        $hidden = Product::factory()->create(['title' => 'Laptop Hidden', 'summary' => 'x', 'description' => 'x', 'sku' => 'LAP-3', 'price' => 5, 'status' => 'inactive', 'brand_id' => $brand->id]);
        $cheap->categories()->sync([$category->id]);

        $service = new ElasticsearchService;
        $service->reindexAll();

        $client = ClientBuilder::create()->setHosts([$url])->build();
        $client->indices()->refresh(['index' => self::INDEX]);
        $mapping = $client->indices()->getMapping(['index' => self::INDEX])->asArray();

        try {
            $this->assertSame('keyword', $mapping[self::INDEX]['mappings']['properties']['status']['type']);
            $this->assertSame([$cheap->id, $dear->id], $service->search('laptop', ['sort_by' => 'price_asc'])?->pluck('id')->all());
            $this->assertSame([$dear->id, $cheap->id], $service->search('lapt', ['sort_by' => 'price_desc'])?->pluck('id')->all());
            $this->assertSame([$cheap->id], $service->search('notebooks')?->pluck('id')->all());
            $this->assertSame([$dear->id], $service->search('lap-2', ['price_min' => 15])?->pluck('id')->all());
            $this->assertCount(2, $service->search('laptop', ['sort_by' => 'newest']) ?? []);
            $this->assertSame([$cheap->id], $service->search('', ['categories' => [$category->id]])?->pluck('id')->all());
            Log::shouldNotHaveReceived('error');
        } finally {
            $service->deleteIndex();
        }

        $this->assertFalse($client->indices()->exists(['index' => self::INDEX])->asBool());
    }
}
