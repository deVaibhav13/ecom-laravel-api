<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_image_blobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('file_size');
            $table->binary('image_data');
            $table->timestamp('created_at');
        });

        // MySQL's default BLOB stops at 64 KiB.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE product_image_blobs MODIFY image_data MEDIUMBLOB NOT NULL');
        }
    }

    public function down(): void
    {
        if (DB::table('product_image_blobs')->exists()) {
            throw new RuntimeException('Export stored product images and restore their paths before rollback.');
        }
        Schema::dropIfExists('product_image_blobs');
    }
};
