<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('arrival_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedSmallInteger('duration_days');
        });
        DB::table('arrival_settings')->insert(['id' => 1, 'duration_days' => 14]);
    }

    public function down(): void
    {
        Schema::dropIfExists('arrival_settings');
    }
};
