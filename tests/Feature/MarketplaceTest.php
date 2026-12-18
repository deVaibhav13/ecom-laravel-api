<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private User $seller;

    private User $admin;

    private Product $product;

    private OrderItem $line;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buyer = User::factory()->state(['is_active' => true])->create();
        $this->admin = User::factory()->state(['is_active' => true])->create(['role' => 'super_admin']);
        $this->seller = User::factory()->state(['is_active' => true])->create(['role' => 'vendor']);
        $this->seller->vendorProfile()->create(['business_name' => 'Shop', 'status' => 'approved']);
        $category = DB::table('categories')->insertGetId(['name' => 'Clothes', 'slug' => 'clothes']);
        $this->product = Product::create(['category_id' => $category, 'vendor_id' => $this->seller->id, 'name' => 'Shirt', 'sku' => 'RED', 'price' => 50, 'stock' => 3, 'status' => 'active']);
        $order = Order::create(['user_id' => $this->buyer->id, 'order_number' => 'ORD-1', 'status' => 'delivered', 'payment_method' => 'cod', 'payment_status' => 'paid', 'subtotal' => 100, 'grand_total' => 90, 'discount_total' => 10, 'ship_name' => 'Jane', 'ship_phone' => '1234567890', 'ship_address_line1' => '12 Main', 'ship_city' => 'Delhi', 'ship_state' => 'Delhi', 'ship_postal_code' => '110001', 'placed_at' => now()]);
        $part = $order->vendorOrders()->create(['vendor_id' => $this->seller->id, 'status' => 'delivered', 'subtotal' => 100]);
        $this->line = $part->items()->create(['order_id' => $order->id, 'vendor_id' => $this->seller->id, 'product_id' => $this->product->id, 'product_name' => 'Shirt', 'product_sku' => 'RED', 'quantity' => 2, 'unit_price' => 50, 'line_total' => 100]);
    }

    public function test_return_access_and_refund_once(): void
    {
        $payload = ['order_item_id' => $this->line->id, 'reason' => 'Wrong size'];
        $this->actingAs(User::factory()->state(['is_active' => true])->create())->postJson('/api/v1/returns', $payload)->assertNotFound();
        $id = $this->actingAs($this->buyer)->postJson('/api/v1/returns', $payload)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/returns', $payload)->assertUnprocessable();
        $url = "/api/v1/admin/returns/$id";
        $this->patchJson($url, ['status' => 'approved'])->assertForbidden();
        $refund = ['status' => 'refunded', 'reference' => 'COD-1', 'restock' => true];
        $this->actingAs($this->admin)->patchJson($url, $refund)->assertUnprocessable();
        $this->patchJson($url, ['status' => 'approved'])->assertOk();
        $this->patchJson($url, $refund)->assertOk();
        $this->patchJson($url, $refund)->assertUnprocessable();
        $this->assertDatabaseHas('order_returns', ['amount' => 90, 'status' => 'refunded']);
        $this->assertDatabaseHas('orders', ['payment_status' => 'refunded']);
        $this->assertSame(5, $this->product->refresh()->stock);
        $this->patchJson('/api/v1/admin/orders/'.$this->line->order_id.'/payment', ['payment_status' => 'paid'])->assertUnprocessable();
    }

    public function test_variant_visibility_and_cart(): void
    {
        $url = '/api/v1/vendor/products';
        $data = ['name' => 'Shirt', 'category_id' => $this->product->category_id, 'variant_group' => 'shirt', 'variant_size' => 'M', 'variant_color' => 'Blue', 'price' => 60, 'stock' => 2, 'sku' => 'BLUE'];
        $this->actingAs($this->seller)->patchJson($url.'/'.$this->product->id, ['variant_group' => 'shirt', 'variant_color' => 'Red'])->assertOk();
        $id = $this->postJson($url, $data)->assertCreated()->json('data.id');
        $this->postJson($url, array_replace($data, ['sku' => 'NEW']))->assertUnprocessable();
        $this->getJson('/api/v1/products/shirt')->assertJsonCount(1, 'data.variants');
        Product::findOrFail($id)->update(['status' => 'active']);
        $this->getJson('/api/v1/products/shirt')->assertJsonCount(2, 'data.variants');
        $this->actingAs($this->buyer)->postJson('/api/v1/cart/items', ['product_id' => $id, 'quantity' => 3])->assertUnprocessable();
        $this->postJson('/api/v1/cart/items', ['product_id' => $id, 'quantity' => 2])->assertSuccessful()->assertJsonPath('data.summary.subtotal', '120.00')->assertJsonPath('data.items.0.variant', 'M Blue');
        Notification::fake();
        $address = Address::create(['user_id' => $this->buyer->id, 'full_name' => 'Jane', 'phone' => '1234567890', 'address_line1' => 'Main', 'city' => 'Delhi', 'state' => 'Delhi', 'postal_code' => '110001', 'country' => 'IN']);
        $orderId = $this->postJson('/api/v1/orders', ['address_id' => $address->id, 'payment_method' => 'cod'])->assertCreated()->json('data.id');
        $this->assertDatabaseHas('order_items', ['order_id' => $orderId, 'variant' => 'M Blue', 'product_sku' => 'BLUE']);
        $this->assertDatabaseHas('products', ['id' => $id, 'stock' => 0]);
        $this->postJson("/api/v1/orders/$orderId/cancel")->assertOk();
        $this->assertDatabaseHas('products', ['id' => $id, 'stock' => 2]);
        $this->assertSame(3, $this->product->refresh()->stock);
    }

    public function test_vendor_dashboard_is_private(): void
    {
        $url = '/api/v1/vendor/dashboard';
        $this->actingAs($this->buyer)->getJson($url)->assertForbidden();
        $this->actingAs($this->seller)->getJson($url)->assertOk()->assertJsonPath('data.delivered_subtotal', '100.00')->assertJsonPath('data.low_stock', 1)->assertJsonPath('data.top_products.0.units', 2);
        $this->getJson($url.'?range=yesterday')->assertJsonPath('data.delivered_subtotal', '0.00');
        $other = User::factory()->state(['is_active' => true])->create(['role' => 'vendor']);
        $other->vendorProfile()->create(['business_name' => 'Other', 'status' => 'approved']);
        $this->actingAs($other)->getJson($url)->assertOk()->assertJsonPath('data.active_products', 0)->assertJsonPath('data.delivered_subtotal', '0.00')->assertJsonCount(0, 'data.top_products');
    }

    public function test_customer_management(): void
    {
        $url = '/api/v1/admin/customers';
        $detail = $url.'/'.$this->buyer->id;
        $this->buyer->createToken('website');
        $this->actingAs($this->seller)->getJson($url)->assertForbidden();
        $this->actingAs($this->admin)->getJson($url.'?search='.urlencode($this->buyer->email))->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.password');
        $this->getJson($detail)->assertJsonPath('orders.data.0.order_number', 'ORD-1');
        $this->patchJson($url.'/'.$this->seller->id.'/status', ['is_active' => false])->assertNotFound();
        $this->patchJson($detail.'/status', ['is_active' => false])->assertOk();
        $this->assertSame(0, $this->buyer->tokens()->count());
        $this->actingAs($this->buyer->refresh())->getJson('/api/v1/auth/me')->assertForbidden();
        $this->postJson('/api/v1/auth/login', ['email' => $this->buyer->email, 'password' => 'password', 'panel' => 'website'])->assertForbidden();
        $this->actingAs($this->admin)->patchJson($detail.'/status', ['is_active' => true])->assertJsonPath('data.is_active', true);
        $this->actingAs($this->buyer->refresh())->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_invoice_uses_snapshot_and_checks_ownership(): void
    {
        $path = '/orders/'.$this->line->order_id.'/invoice';
        $this->product->update(['name' => 'Changed']);
        $this->actingAs(User::factory()->state(['is_active' => true])->create())->getJson('/api/v1'.$path)->assertNotFound();
        $this->actingAs($this->buyer)->get('/api/v1'.$path)->assertOk()->assertSee('INV-ORD-1')->assertSee('Shirt')->assertDontSee('Changed')->assertSee('90.00')->assertSee('window.print()');
        $this->actingAs($this->admin)->get('/api/v1/admin'.$path)->assertOk();
        $this->line->order->update(['status' => 'cancelled']);
        $this->getJson('/api/v1/admin'.$path)->assertUnprocessable();
    }

    public function test_partial_refund_allocates_discount_and_rounding(): void
    {
        $this->line->update(['line_total' => 50, 'quantity' => 1]);
        $other = $this->line->replicate();
        $other->save();
        $this->line->order->update(['grand_total' => 89.99, 'discount_total' => 10.01]);
        foreach ([$this->line, $other] as $index => $line) {
            $id = $this->actingAs($this->buyer)->postJson('/api/v1/returns', ['order_item_id' => $line->id, 'reason' => 'Defect'])->assertCreated()->json('data.id');
            $url = "/api/v1/admin/returns/$id";
            $this->actingAs($this->admin)->patchJson($url, ['status' => 'approved'])->assertOk();
            $this->patchJson($url, ['status' => 'refunded', 'reference' => "RC-$index"])->assertOk();
            $this->assertDatabaseHas('order_returns', ['id' => $id, 'amount' => $index ? 44.99 : 45]);
            $this->assertDatabaseHas('orders', ['payment_status' => $index ? 'refunded' : 'paid']);
        }
        $this->assertSame(3, $this->product->refresh()->stock);
        $this->actingAs($this->seller)->getJson('/api/v1/vendor/dashboard')->assertJsonPath('data.customer_refunds', '89.99');
    }

    public function test_ineligible_and_rejected_returns(): void
    {
        $payload = ['order_item_id' => $this->line->id, 'reason' => 'Damaged'];
        $this->line->order->update(['payment_status' => 'pending']);
        $this->actingAs($this->buyer)->postJson('/api/v1/returns', $payload)->assertUnprocessable();
        $this->line->order->update(['payment_status' => 'paid', 'status' => 'shipped']);
        $this->postJson('/api/v1/returns', $payload)->assertUnprocessable();
        $this->line->order->update(['status' => 'delivered']);
        $id = $this->postJson('/api/v1/returns', $payload)->assertCreated()->json('data.id');
        $this->actingAs(User::factory()->create()->refresh())->getJson('/api/v1/returns')->assertJsonCount(0, 'data');
        $url = "/api/v1/admin/returns/$id";
        $this->actingAs($this->admin)->patchJson($url, ['status' => 'rejected'])->assertOk();
        $this->patchJson($url, ['status' => 'refunded', 'reference' => 'bad'])->assertUnprocessable();
        $this->assertDatabaseHas('orders', ['payment_status' => 'paid']);
    }
}
