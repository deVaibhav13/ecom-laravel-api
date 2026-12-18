<?php

use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\Admin\ArrivalSettingsController;
use App\Http\Controllers\Api\V1\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Api\V1\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Api\V1\Admin\CustomerController;
use App\Http\Controllers\Api\V1\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\V1\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\V1\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Api\V1\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Api\V1\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Api\V1\Admin\VendorController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CartController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CheckoutController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\ImageController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\RecentlyViewedController;
use App\Http\Controllers\Api\V1\RecommendationController;
use App\Http\Controllers\Api\V1\ReturnController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\Vendor\DashboardController;
use App\Http\Controllers\Api\V1\Vendor\OrderController as VendorOrderController;
use App\Http\Controllers\Api\V1\Vendor\ProductController as VendorProductController;
use App\Http\Controllers\Api\V1\Vendor\ProductImageController as VendorProductImageController;
use App\Http\Controllers\Api\V1\Vendor\ReviewController as VendorReviewController;
use App\Http\Controllers\Api\V1\WishlistController;
use App\Http\Middleware\EnsureActiveAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::get('images/{image}', ImageController::class)->whereUuid('image')->name('images.show');

    // Health Check
    Route::get('/health', function () {
        $database = 'connected';

        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            $database = 'disconnected';
        }

        return response()->json([
            'status' => $database === 'connected' ? 'healthy' : 'degraded',
            'app' => 'Laravel E-commerce API',
            'database' => $database,
            'timestamp' => now()->toISOString(),
        ], $database === 'connected' ? 200 : 503);
    });
    // Auth
    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('vendor/register', [AuthController::class, 'vendorRegister']);
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:20,1');

        Route::post('forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1');
        Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1');

        // The link inside the verification email
        Route::get('email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware('throttle:10,1')
            ->name('verification.verify');

        Route::middleware(['auth:sanctum', EnsureActiveAccount::class])->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('me', [AuthController::class, 'me']);
            Route::post('email/resend', [EmailVerificationController::class, 'resend'])->middleware('throttle:3,1');
        });
    });

    // Public catalog
    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('categories/{slug}', [CategoryController::class, 'show']);
    Route::get('latest-arrivals', [ProductController::class, 'latestArrivals']);
    Route::get('products', [ProductController::class, 'index']);
    Route::get('products/{slug}', [ProductController::class, 'show']);
    Route::get('products/{slug}/recommendations', [RecommendationController::class, 'related']);
    Route::get('products/{slug}/reviews', [ReviewController::class, 'forProduct']);

    // Any logged-in user: own profile
    Route::middleware(['auth:sanctum', EnsureActiveAccount::class])->group(function () {
        Route::put('profile', [ProfileController::class, 'update']);
        Route::put('profile/password', [ProfileController::class, 'changePassword']);
    });

    // Customers: address book, cart, checkout and orders
    Route::middleware(['auth:sanctum', EnsureActiveAccount::class, 'role:customer'])->group(function () {
        Route::get('returns', [ReturnController::class, 'index']);
        Route::post('returns', [ReturnController::class, 'store']);
        Route::apiResource('addresses', AddressController::class);
        Route::patch('addresses/{address}/default', [AddressController::class, 'setDefault']);

        Route::prefix('cart')->group(function () {
            Route::get('/', [CartController::class, 'show']);
            Route::delete('/', [CartController::class, 'clear']);
            Route::post('items', [CartController::class, 'addItem']);
            Route::put('items/{item}', [CartController::class, 'updateItem']);
            Route::delete('items/{item}', [CartController::class, 'removeItem']);
            Route::post('merge', [CartController::class, 'merge']);
        });

        Route::get('checkout', [CheckoutController::class, 'show']);

        Route::get('orders', [OrderController::class, 'index']);
        Route::post('orders', [OrderController::class, 'store']);
        Route::get('orders/{order}/invoice', [InvoiceController::class, 'show'])->whereNumber('order');
        Route::get('orders/{order}', [OrderController::class, 'show']);
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel']);

        Route::get('recommendations', [RecommendationController::class, 'personalized']);
        Route::get('recently-viewed', [RecentlyViewedController::class, 'index']);
        Route::post('recently-viewed', [RecentlyViewedController::class, 'store']);
        Route::delete('recently-viewed/{product}', [RecentlyViewedController::class, 'destroy'])->whereNumber('product');
        Route::delete('recently-viewed', [RecentlyViewedController::class, 'clear']);

        Route::get('wishlist', [WishlistController::class, 'index']);
        Route::get('wishlist/ids', [WishlistController::class, 'ids']);
        Route::post('wishlist', [WishlistController::class, 'store']);
        Route::post('wishlist/{product}/move-to-cart', [WishlistController::class, 'moveToCart']);
        Route::delete('wishlist/{product}', [WishlistController::class, 'destroy']);

        Route::get('reviews/mine', [ReviewController::class, 'mine']);
        Route::get('reviews/eligible', [ReviewController::class, 'eligible']);
        Route::post('reviews', [ReviewController::class, 'store']);
        Route::put('reviews/{review}', [ReviewController::class, 'update']);
        Route::delete('reviews/{review}', [ReviewController::class, 'destroy']);
    });

    // Vendor (approved vendors only)
    Route::middleware(['auth:sanctum', EnsureActiveAccount::class, 'role:vendor', 'vendor.approved'])
        ->prefix('vendor')
        ->group(function () {
            Route::get('dashboard', [DashboardController::class, 'index']);
            Route::apiResource('products', VendorProductController::class);

            Route::post('products/{product}/images', [VendorProductImageController::class, 'store']);
            Route::patch('products/{product}/images/{image}/primary', [VendorProductImageController::class, 'setPrimary']);
            Route::delete('products/{product}/images/{image}', [VendorProductImageController::class, 'destroy']);

            Route::get('orders/counts', [VendorOrderController::class, 'counts']);
            Route::get('orders', [VendorOrderController::class, 'index']);
            Route::get('orders/{order}', [VendorOrderController::class, 'show']);
            Route::patch('orders/{order}/status', [VendorOrderController::class, 'updateStatus']);

            Route::get('reviews', [VendorReviewController::class, 'index']);
            Route::put('reviews/{review}/reply', [VendorReviewController::class, 'reply']);
            Route::delete('reviews/{review}/reply', [VendorReviewController::class, 'removeReply']);
        });

    // Super admin
    Route::middleware(['auth:sanctum', EnsureActiveAccount::class, 'role:super_admin'])
        ->prefix('admin')
        ->group(function () {
            Route::get('returns', [ReturnController::class, 'index']);
            Route::patch('returns/{id}', [ReturnController::class, 'update'])->whereNumber('id');
            Route::get('customers', [CustomerController::class, 'index']);
            Route::get('customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer');
            Route::patch('customers/{customer}/status', [CustomerController::class, 'update'])->whereNumber('customer');
            Route::get('vendors', [VendorController::class, 'index']);
            Route::get('vendors/{vendor}', [VendorController::class, 'show']);
            Route::patch('vendors/{vendor}/approve', [VendorController::class, 'approve']);
            Route::patch('vendors/{vendor}/reject', [VendorController::class, 'reject']);

            Route::apiResource('categories', AdminCategoryController::class);

            Route::get('products', [AdminProductController::class, 'index']);
            Route::get('products/{product}', [AdminProductController::class, 'show']);
            Route::patch('products/{product}/approve', [AdminProductController::class, 'approve']);
            Route::patch('products/{product}/reject', [AdminProductController::class, 'reject']);

            Route::get('orders', [AdminOrderController::class, 'index']);
            Route::get('orders/{order}/invoice', [InvoiceController::class, 'show'])->whereNumber('order');
            Route::get('orders/{order}', [AdminOrderController::class, 'show']);
            Route::patch('orders/{order}/payment', [AdminOrderController::class, 'updatePayment']);
            Route::patch('orders/{order}/vendor-orders/{vendorOrder}/status', [AdminOrderController::class, 'updateVendorOrderStatus']);

            Route::get('reviews', [AdminReviewController::class, 'index']);
            Route::patch('reviews/{review}/status', [AdminReviewController::class, 'updateStatus']);
            Route::delete('reviews/{review}', [AdminReviewController::class, 'destroy']);

            Route::apiResource('coupons', AdminCouponController::class);

            Route::get('settings/latest-arrivals', [ArrivalSettingsController::class, 'show']);
            Route::put('settings/latest-arrivals', [ArrivalSettingsController::class, 'update']);
            Route::get('dashboard', [AdminDashboardController::class, 'index']);

            Route::prefix('reports')->group(function () {
                Route::get('sales', [AdminReportController::class, 'sales']);
                Route::get('products', [AdminReportController::class, 'products']);
                Route::get('vendors', [AdminReportController::class, 'vendors']);
                Route::get('customers', [AdminReportController::class, 'customers']);
                Route::get('coupons', [AdminReportController::class, 'coupons']);
                Route::get('inventory', [AdminReportController::class, 'inventory']);
            });
        });
});
