<?php

use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HealthController::class, 'page'])->withoutMiddleware('web')->name('health.page');

// This GET serves only the sign-in screen. Category data and writes require the admin API token.
Route::view('/admin/categories', 'admin.categories')
    ->withoutMiddleware('web')
    ->name('admin.categories');
