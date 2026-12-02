<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
{
    Schema::table('users', function (Blueprint $table) {
        $table->renameColumn('name', 'first_name');
    });

    Schema::table('users', function (Blueprint $table) {
        $table->string('last_name')->nullable()->after('first_name');
        $table->string('phone')->nullable()->after('email');
        $table->date('date_of_birth')->nullable()->after('phone');
        $table->string('gender')->nullable()->after('date_of_birth');
        $table->string('avatar')->nullable()->after('gender');
        $table->string('role')->default('customer')->after('password')->index();
        $table->boolean('is_active')->default(true)->after('role');
    });
}

public function down(): void
{
    Schema::table('users', function (Blueprint $table) {
        $table->dropIndex(['role']);
    });

    Schema::table('users', function (Blueprint $table) {
        $table->dropColumn([
            'last_name', 'phone', 'date_of_birth', 'gender',
            'avatar', 'role', 'is_active',
        ]);
    });

    Schema::table('users', function (Blueprint $table) {
        $table->renameColumn('first_name', 'name');
    });
}
};
