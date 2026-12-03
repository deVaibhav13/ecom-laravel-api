<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 30)->nullable()->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->string('payment_method', 20);
            $table->string('payment_status', 20)->default('pending');

            $table->decimal('subtotal', 12, 2);
            $table->decimal('shipping_total', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2);

            // Copy of the delivery address, so later edits do not change past orders
            $table->string('ship_name', 150);
            $table->string('ship_phone', 20);
            $table->string('ship_address_line1');
            $table->string('ship_address_line2')->nullable();
            $table->string('ship_landmark')->nullable();
            $table->string('ship_city', 100);
            $table->string('ship_state', 100);
            $table->string('ship_postal_code', 20);
            $table->string('ship_country', 2)->default('IN');

            $table->string('notes', 500)->nullable();
            $table->timestamp('placed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'id']);
        });

        // One per vendor in an order: each vendor ships and tracks only their own items
        Schema::create('vendor_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->decimal('subtotal', 12, 2);
            $table->timestamps();

            $table->unique(['order_id', 'vendor_id']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();

            // Copy of the product at the time of purchase
            $table->string('product_name');
            $table->string('product_sku', 100)->nullable();
            $table->string('image_path')->nullable();
            $table->decimal('unit_price', 12, 2);
            $table->unsignedInteger('quantity');
            $table->decimal('line_total', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('vendor_orders');
        Schema::dropIfExists('orders');
    }
};
