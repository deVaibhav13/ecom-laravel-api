<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private User $seller;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buyer = User::factory()->state(['is_active' => true])->create();

        $this->seller = User::factory()->state(['is_active' => true])->create(['role' => 'vendor']);
        $this->seller->vendorProfile()->create(['business_name' => 'Shop', 'status' => 'approved']);
        $category = DB::table('categories')->insertGetId(['name' => 'Clothes', 'slug' => 'clothes']);
        $this->product = Product::create(['category_id' => $category, 'vendor_id' => $this->seller->id, 'name' => 'Shirt', 'sku' => 'RED', 'price' => 50, 'stock' => 3, 'status' => 'active']);
    }

    private function product(string $name, array $attributes = []): Product
    {
        return Product::create($attributes + ['category_id' => $this->product->category_id, 'vendor_id' => $this->seller->id, 'name' => $name, 'price' => 60, 'stock' => 2, 'status' => 'active']);
    }

    public function test_history_is_private_ordered_and_clearable(): void
    {
        $url = '/api/v1/recently-viewed';
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->seller)->getJson($url)->assertForbidden();
        $this->actingAs($this->buyer);
        $second = $this->product('Second');
        foreach ([$this->product, $second, $this->product] as $product) {
            $this->postJson($url, ['product_id' => $product->id])->assertNoContent();
        }
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $this->product->id)->assertJsonMissingPath('data.0.sku');
        $this->actingAs(User::factory()->create()->refresh())->getJson($url)->assertJsonCount(0, 'data');
        $this->deleteJson("$url/{$second->id}")->assertNoContent();
        $this->actingAs($this->buyer)->getJson($url)->assertJsonCount(2, 'data');
        $this->deleteJson("$url/{$second->id}")->assertNoContent();
        $this->getJson($url)->assertJsonCount(1, 'data');
        $this->deleteJson($url)->assertNoContent();
        $this->getJson($url)->assertJsonCount(0, 'data');
    }

    public function test_history_caps_distinct_views_and_filters_hidden_products(): void
    {
        $url = '/api/v1/recently-viewed';
        $this->actingAs($this->buyer);
        for ($i = 0; $i < 21; $i++) {
            $item = $this->product("item $i");
            $this->postJson($url, ['product_id' => $item->id])->assertNoContent();
        }
        $this->assertDatabaseCount('recent_product_views', 20);
        $this->getJson($url.'?limit=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $item->id);
        $item->update(['is_active' => false]);
        $this->getJson($url)->assertJsonCount(19, 'data');
        $this->postJson($url, ['product_id' => $item->id])->assertNotFound();
        $this->getJson($url.'?limit=21')->assertUnprocessable();
    }

    public function test_related_products_prioritize_price_and_exclude_sibling_options(): void
    {
        $this->product->update(['variant_group' => 'shirt']);
        $near = $this->product('Similar', ['price' => 51]);
        $this->product('Expensive', ['price' => 100]);
        $this->product('Sibling', ['variant_group' => 'shirt', 'variant_size' => 'XL', 'price' => 50]);
        $this->product('Sold out', ['stock' => 0]);
        $this->product('Hidden', ['status' => 'pending']);
        $url = '/api/v1/products/shirt/recommendations';
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $near->id);
        $this->getJson($url.'?limit=1')->assertJsonCount(1, 'data');
        $this->product->update(['is_active' => false]);
        $this->getJson($url)->assertNotFound();
    }

    public function test_recommendations_use_only_current_customers_interests_with_fallback(): void
    {
        $url = '/api/v1/recommendations';
        $match = $this->product('Jeans');
        $category = DB::table('categories')->insertGetId(['name' => 'Tools', 'slug' => 'tools']);
        $fallback = $this->product('Drill', ['category_id' => $category]);
        $fallback->forceFill(['rating_avg' => 5, 'rating_count' => 10])->save();
        $this->product('No stock', ['stock' => 0]);
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->seller)->getJson($url)->assertForbidden();
        $this->actingAs($this->buyer)->getJson($url)->assertJsonPath('data.0.id', $fallback->id);
        $this->postJson('/api/v1/recently-viewed', ['product_id' => $this->product->id])->assertNoContent();
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $match->id)->assertJsonMissingPath('data.0.rejection_reason');
        $this->deleteJson('/api/v1/recently-viewed')->assertNoContent();
        $this->postJson('/api/v1/wishlist', ['product_id' => $this->product->id])->assertSuccessful();
        $this->getJson($url.'?limit=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $match->id);
        $this->getJson($url.'?limit=0')->assertUnprocessable();
        $this->actingAs(User::factory()->create()->refresh())->getJson($url)->assertJsonPath('data.0.id',$fallback->id);
    }
}
