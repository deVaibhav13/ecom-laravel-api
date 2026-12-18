<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FashionCatalogTest extends TestCase
{
    use RefreshDatabase;

    private array $options;

    private Product $dummy;

    protected function setUp(): void
    {
        parent::setUp();
        $vendor = User::factory()->create(['role' => 'vendor', 'is_active' => true]);
        $vendor->vendorProfile()->create(['business_name' => 'Sample Shop', 'status' => 'approved']);
        $category = Category::create(['name' => 'Shirts']);
        Category::create(['name' => 'Books']);
        $this->dummy = Product::create(['vendor_id' => $vendor->id, 'category_id' => $category->id, 'sku' => '{{sku}}', 'name' => 'Classic shirt', 'price' => 50, 'status' => 'pending']);
        $disk = Storage::fake('catalog');
        $disk->put('fashion-100-products.csv', "\xEF\xBB\xBFuuid,title,brand,category,selling_price,mrp,product_detials,colour,size\n0,Blue shirt,Acme,Shirts,399,599,Cotton,blue,L\n1,Soft Tee,Acme,830316018,0,0,,,\n");
        $disk->put('images/0-1.img', UploadedFile::fake()->image('photo.png')->get());
        $this->options = ['directory' => $disk->path(''), '--vendor' => $vendor->id, '--replace-demo' => true];
    }

    public function test_preview_then_replace_and_repeat_without_resetting_stock(): void
    {
        $this->artisan('catalog:import-fashion', $this->options)->assertSuccessful();
        $this->assertDatabaseCount('products', 1);
        $args = $this->options + ['--apply' => true];
        $this->artisan('catalog:import-fashion', $args)->assertSuccessful();
        $this->assertDatabaseMissing('products', ['id' => $this->dummy->id]);
        $this->assertDatabaseMissing('categories', ['name' => 'Books']);
        $this->assertDatabaseHas('categories', ['name' => 'T-Shirts']);
        $this->assertDatabaseHas('products', ['sku' => 'FASHION-1', 'stock' => 100, 'price' => 499]);
        $this->getJson('/api/v1/products/blue-shirt')->assertOk()->assertJsonPath('data.price', '399.00')->assertJsonPath('data.compare_at_price', '599.00')->assertJsonPath('data.images.0.is_primary', true);
        Product::where('sku', 'FASHION-0')->update(['stock' => 95]);
        $this->artisan('catalog:import-fashion', $args)->assertSuccessful();
        $this->assertDatabaseHas('products', ['sku' => 'FASHION-0', 'stock' => 95]);
        $this->assertDatabaseCount('products', 2);
        $this->assertDatabaseCount('product_image_blobs', 1);
    }

    public function test_invalid_image_rolls_back_cleanup_and_import(): void
    {
        Storage::disk('catalog')->put('images/1-1.img', 'invalid');
        try {
            $this->artisan('catalog:import-fashion', $this->options + ['--apply' => true])->run();
            $this->fail('Expected invalid photo to fail');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('images', $exception->errors());
        }
        $this->assertDatabaseHas('products', ['id' => $this->dummy->id]);
        $this->assertDatabaseHas('categories', ['name' => 'Books']);
        $this->assertDatabaseCount('product_image_blobs',0);
    }
}
