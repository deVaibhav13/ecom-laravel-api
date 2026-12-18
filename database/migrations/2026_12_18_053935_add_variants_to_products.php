<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('variant_group', 80)->nullable();
            $table->string('variant_size', 40)->default('');
            $table->string('variant_color', 40)->default('');
            $table->unique(['vendor_id', 'variant_group', 'variant_size', 'variant_color'], 'vendor_options');
        });
        Schema::table('order_items', fn (Blueprint $table) => $table->string('variant')->nullable());
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('variant'));
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('vendor_options');
            $table->dropColumn(['variant_group', 'variant_size', 'variant_color']);
        });
    }
};
