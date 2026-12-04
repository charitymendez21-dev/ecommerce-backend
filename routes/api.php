<?php

use App\Http\Controllers\Api\Admin\BrandController;
use App\Http\Controllers\Api\Admin\CategoryController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\Admin\ProductController;
use App\Http\Controllers\Api\Admin\ReportController;
use App\Http\Controllers\Api\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PublicCatalogController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:10,1')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
});

Route::get('/categories', [PublicCatalogController::class, 'categories'])->name('catalog.categories');
Route::get('/brands', [PublicCatalogController::class, 'brands'])->name('catalog.brands');
Route::get('/session', [AuthController::class, 'session'])->middleware('user.active');
Route::get('/products/filters', [PublicCatalogController::class, 'filters'])->name('catalog.products.filters');
Route::get('/products/featured', [PublicCatalogController::class, 'featured'])->name('catalog.products.featured');
Route::get('/products/{slug}/reviews', [PublicCatalogController::class, 'reviews'])->name('catalog.products.reviews');
Route::get('/products/{product}/review-eligibility', [ReviewController::class, 'eligibility'])
    ->middleware('auth:sanctum')
    ->whereNumber('product');
Route::get('/products', [PublicCatalogController::class, 'index'])->name('catalog.products.index');
Route::get('/products/{slug}', [PublicCatalogController::class, 'show'])->name('catalog.products.show');

Route::middleware(['auth:sanctum', 'user.active'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', fn (Request $request) => new UserResource($request->user()));
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/avatar', [ProfileController::class, 'uploadAvatar']);
    Route::delete('/profile/avatar', [ProfileController::class, 'deleteAvatar']);
    Route::put('/profile/password', [ProfileController::class, 'changePassword']);
    Route::post('/products/{product}/reviews', [ReviewController::class, 'store'])->whereNumber('product');
    Route::put('/reviews/{review}', [ReviewController::class, 'update'])->whereNumber('review');
    Route::patch('/reviews/{review}', [ReviewController::class, 'update'])->whereNumber('review');
    Route::delete('/reviews/{review}', [ReviewController::class, 'destroy'])->whereNumber('review');
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy']);

    Route::middleware('role.customer')->group(function (): void {
        Route::get('/cart', [CartController::class, 'show']);
        Route::post('/cart/items', [CartController::class, 'addItem']);
        Route::patch('/cart/items/{item}', [CartController::class, 'updateItem'])->whereNumber('item');
        Route::delete('/cart/items/{item}', [CartController::class, 'removeItem'])->whereNumber('item');
        Route::delete('/cart', [CartController::class, 'clear']);
        Route::get('/checkout/summary', [CheckoutController::class, 'summary']);
        Route::post('/checkout', [CheckoutController::class, 'store']);
        Route::get('/orders', [OrderController::class, 'index']);
        Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->whereNumber('order');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order');
    });

    Route::prefix('admin')
        ->middleware('role:admin')
        ->name('admin.')
        ->group(function (): void {
            Route::get('/dashboard', DashboardController::class)->name('dashboard');
            Route::get('/reports/{type}/export', [ReportController::class, 'export'])
                ->whereIn('type', ['sales', 'product', 'inventory', 'customer'])
                ->name('reports.export');
            Route::get('/reports/{type}', [ReportController::class, 'index'])
                ->whereIn('type', ['sales', 'product', 'inventory', 'customer'])
                ->name('reports.index');
            Route::patch('/users/{user}/toggle-active', [AdminUserController::class, 'toggleActive'])->whereNumber('user');
            Route::patch('/users/{id}/restore', [AdminUserController::class, 'restore'])->whereNumber('id');
            Route::apiResource('users', AdminUserController::class);
            Route::get('/reviews', [AdminReviewController::class, 'index'])->name('reviews.index');
            Route::delete('/reviews/{review}', [AdminReviewController::class, 'destroy'])
                ->whereNumber('review')
                ->name('reviews.destroy');
            Route::get('/orders/status-counts', [AdminOrderController::class, 'statusCounts'])->name('orders.status-counts');
            Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
            Route::patch('/orders/{order}/status', [AdminOrderController::class, 'updateStatus'])
                ->whereNumber('order')
                ->name('orders.status');

            Route::patch('/categories/{id}/restore', [CategoryController::class, 'restore'])
                ->whereNumber('id')
                ->name('categories.restore');
            Route::apiResource('categories', CategoryController::class);

            Route::get('/brands', [BrandController::class, 'index'])->name('brands.index');
            Route::post('/brands', [BrandController::class, 'store'])->name('brands.store');

            Route::patch('/products/{id}/restore', [ProductController::class, 'restore'])
                ->whereNumber('id')
                ->name('products.restore');
            Route::patch('/products/{product}/stock', [ProductController::class, 'adjustStock'])
                ->name('products.stock');
            Route::delete('/products/{product}/images/{image}', [ProductController::class, 'deleteImage'])
                ->name('products.images.destroy');
            Route::patch('/products/{product}/images/{image}/primary', [ProductController::class, 'setPrimaryImage'])
                ->name('products.images.primary');
            Route::apiResource('products', ProductController::class);
        });
});
