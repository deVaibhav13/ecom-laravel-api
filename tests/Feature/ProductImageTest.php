<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private User $seller;

    private Product $product;

    private OrderItem $line;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buyer = User::factory()->state(['is_active' => true])->create();

        $this->seller = User::factory()->state(['is_active' => true])->create(['role' => 'vendor']);
        $this->seller->vendorProfile()->create(['business_name' => 'Shop', 'status' => 'approved']);
        $category = DB::table('categories')->insertGetId(['name' => 'Clothes', 'slug' => 'clothes']);
        $this->product = Product::create(['category_id' => $category, 'vendor_id' => $this->seller->id, 'name' => 'Shirt', 'sku' => 'RED', 'price' => 50, 'stock' => 3, 'status' => 'active']);
        $order = Order::create(['user_id' => $this->buyer->id, 'order_number' => 'ORD-1', 'status' => 'delivered', 'payment_method' => 'cod', 'payment_status' => 'paid', 'subtotal' => 100, 'grand_total' => 90, 'discount_total' => 10, 'ship_name' => 'Jane', 'ship_phone' => '1234567890', 'ship_address_line1' => '12 Main', 'ship_city' => 'Delhi', 'ship_state' => 'Delhi', 'ship_postal_code' => '110001', 'placed_at' => now()]);
        $part = $order->vendorOrders()->create(['vendor_id' => $this->seller->id, 'status' => 'delivered', 'subtotal' => 100]);
        $this->line = $part->items()->create(['order_id' => $order->id, 'vendor_id' => $this->seller->id, 'product_id' => $this->product->id, 'product_name' => 'Shirt', 'product_sku' => 'RED', 'quantity' => 2, 'unit_price' => 50, 'line_total' => 100]);
    }

    private function endpoint(): string
    {
        return '/api/v1/vendor/products/'.$this->product->id.'/images';
    }

    public function test_gallery_storage_resize_cache_and_deletion(): void
    {
        Storage::fake('public');
        $url = $this->endpoint();
        $response = $this->actingAs($this->seller)->postJson($url, ['images' => [UploadedFile::fake()->image('shirt.jpg', 2000, 1000), UploadedFile::fake()->image('back.png')]])->assertCreated()->assertJsonCount(2, 'data')->assertJsonPath('data.0.is_primary', true)->assertJsonMissingPath('data.0.image_data');
        [$first,$second] = $response->json('data');
        $this->assertDatabaseCount('product_image_blobs', 2);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->getJson('/api/v1/products/shirt')->assertOk()->assertJsonPath('data.image', $first['url']);
        $this->patchJson($url.'/'.$second['id'].'/primary')->assertOk()->assertJsonPath('data.is_primary', true);
        $this->deleteJson($url.'/'.$second['id'])->assertOk();
        $this->assertDatabaseCount('product_image_blobs', 1);
        $this->assertDatabaseHas('product_images', ['id' => $first['id'], 'is_primary' => true]);
        auth()->forgetGuards();
        $this->get($second['url'])->assertNotFound();
        $image = $this->get($first['url'])->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertSame([1600, 800, IMAGETYPE_WEBP], array_slice(getimagesizefromstring($image->getContent()), 0, 3));
        $this->assertSame(strlen($image->getContent()), DB::table('product_image_blobs')->value('file_size'));
        $this->get($first['url'], ['If-None-Match' => $image->headers->get('ETag')])->assertStatus(304);
    }

    public function test_legacy_import_and_preserving_order_history(): void
    {
        $disk = Storage::fake('public');
        $path = 'products/1/old.png';
        $disk->put($path, UploadedFile::fake()->image('old.png')->get());
        $image = $this->product->images()->create(['path' => $path, 'is_primary' => true]);
        $this->line->update(['image_path' => $path]);
        $this->assertSame($disk->url($path), $image->url);
        $this->artisan('images:import --dry-run')->assertSuccessful();
        $this->assertDatabaseCount('product_image_blobs', 0);
        $this->artisan('images:import')->assertSuccessful();
        $this->artisan('images:import')->assertSuccessful();
        $this->assertDatabaseCount('product_image_blobs', 1);
        $disk->assertExists($path);
        $url = $image->refresh()->url;
        $this->assertSame($image->path, $this->line->refresh()->image_path);
        $this->actingAs($this->seller)->deleteJson($this->endpoint().'/'.$image->id)->assertOk();
        $this->actingAs($this->buyer)->getJson('/api/v1/orders/'.$this->line->order_id)->assertOk()->assertJsonPath('data.vendor_orders.0.items.0.image', $url);
        $this->get($url)->assertOk();
    }

    public function test_invalid_uploads_limits_and_other_vendors(): void
    {
        $url = $this->endpoint();
        $other = User::factory()->create(['role' => 'vendor', 'is_active' => true]);
        $other->vendorProfile()->create(['business_name' => 'Other', 'status' => 'approved']);
        $this->actingAs($other)->postJson($url, ['images' => [UploadedFile::fake()->image('a.png')]])->assertNotFound();
        $this->actingAs($this->seller)->postJson($url, ['images' => [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->createWithContent('broken.jpg', 'broken')]])->assertUnprocessable();
        $this->assertDatabaseCount('product_image_blobs', 0);
        $this->assertDatabaseCount('product_images', 0);
        for ($i = 0; $i < 8; $i++) {
            $this->product->images()->create(['path' => "old/$i.jpg"]);
        }
        $this->postJson($url, ['images' => [UploadedFile::fake()->image('a.jpg')]])->assertUnprocessable();
        $this->assertDatabaseCount('product_image_blobs',0);
    }
}
