<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// This GET serves only the sign-in screen. Category data and writes require the admin API token.
Route::view('/admin/categories', 'admin.categories')
    ->withoutMiddleware('web')
    ->name('admin.categories');
