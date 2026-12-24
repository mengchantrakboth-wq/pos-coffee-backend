<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderItemController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductVariantController;
use App\Http\Controllers\TableController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Role ids: 1 = Super Admin, 2 = Manager, 3 = Cashier, 4 = Inventory
|--------------------------------------------------------------------------
| - Catalog writes (products, categories, variants): 1, 2, 4
| - Order writes (create, update, items):           1, 2, 3
| - Order delete:                                    1, 2
| - Staff registration:                              1, 2 (admin middleware)
*/

// Public
Route::post('/login', [AuthController::class, 'login']);

// Logged in
Route::middleware('auth:api')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Orders - read (all roles)
    // today/status must stay above {order_id}
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/today', [OrderController::class, 'getTodayOrders']);
    Route::get('/orders/status/{status}', [OrderController::class, 'getByStatus']);
    Route::get('/orders/{order_id}', [OrderController::class, 'show']);
    Route::get('/orders/{order_id}/items', [OrderItemController::class, 'index']);

    // Orders - write (Cashier, Manager, Super Admin)
    Route::middleware('role:1,2,3')->group(function () {
        Route::post('/orders', [OrderController::class, 'store']);
        Route::match(['put', 'patch'], '/orders/{order_id}', [OrderController::class, 'update']);

        Route::post('/orders/{order_id}/items', [OrderItemController::class, 'store']);
        Route::match(['put', 'patch'], '/orders/{order_id}/items/{item_id}', [OrderItemController::class, 'update']);
        Route::delete('/orders/{order_id}/items/{item_id}', [OrderItemController::class, 'destroy']);
    });

    // Orders - delete (Manager, Super Admin)
    Route::delete('/orders/{order_id}', [OrderController::class, 'destroy'])
        ->middleware('role:1,2');

    // Customers & tables - read (all roles)
    Route::get('/customers', [CustomerController::class, 'index']);
    Route::get('/customers/{customer}', [CustomerController::class, 'show']);
    Route::get('/tables', [TableController::class, 'index']);
    Route::get('/tables/{table}', [TableController::class, 'show']);

    // Customers & tables - write (Cashier, Manager, Super Admin)
    Route::middleware('role:1,2,3')->group(function () {
        Route::post('/customers', [CustomerController::class, 'store']);
        Route::match(['put', 'patch'], '/customers/{customer}', [CustomerController::class, 'update']);
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy']);

        Route::post('/tables', [TableController::class, 'store']);
        Route::match(['put', 'patch'], '/tables/{table}', [TableController::class, 'update']);
        Route::delete('/tables/{table}', [TableController::class, 'destroy']);
    });

    // Products, categories, variants - read (all roles)
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/{product}', [ProductController::class, 'show']);
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/categories/{category}', [CategoryController::class, 'show']);
    Route::get('/variants', [ProductVariantController::class, 'index']);
    Route::get('/variants/{variant_id}', [ProductVariantController::class, 'show']);

    // Catalog - write (Inventory, Manager, Super Admin)
    Route::middleware('role:1,2,4')->group(function () {
        Route::post('/products', [ProductController::class, 'store']);
        // POST route allows image upload on update (_method=PUT + multipart)
        Route::post('/products/{product}', [ProductController::class, 'update']);
        Route::match(['put', 'patch'], '/products/{product}', [ProductController::class, 'update']);
        Route::delete('/products/{product}', [ProductController::class, 'destroy']);

        Route::post('/categories', [CategoryController::class, 'store']);
        Route::match(['put', 'patch'], '/categories/{category}', [CategoryController::class, 'update']);
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);

        Route::post('/variants', [ProductVariantController::class, 'store']);
        Route::match(['put', 'patch'], '/variants/{variant_id}', [ProductVariantController::class, 'update']);
        Route::delete('/variants/{variant_id}', [ProductVariantController::class, 'destroy']);
    });
});

// Admin only (Super Admin / Manager)
Route::middleware(['auth:api', 'admin'])->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
});
