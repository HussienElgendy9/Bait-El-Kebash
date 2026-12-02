<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Api\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Api\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\Admin\CustomerController;
use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\Admin\UserRoleController;
use App\Http\Controllers\Api\Admin\SiteContentController;
use App\Http\Controllers\Api\LegalDocumentController;
use App\Http\Controllers\Api\Admin\LegalDocumentController as AdminLegalDocumentController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');

Route::get('/site-content', [SiteContentController::class, 'show']);

Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product}', [ProductController::class, 'show']);

Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/categories/{category}', [CategoryController::class, 'show']);

Route::get('/legal-documents/{slug}', [LegalDocumentController::class, 'show']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'user']);
    Route::patch('/user', [AuthController::class, 'update']);
    // Route::post('/user/phone/request', [AuthController::class, 'requestPhoneChange']);
    // Route::post('/user/phone/verify', [AuthController::class, 'verifyPhoneChange']);
    
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);
    Route::post('/orders/{order}/payment-reference', [OrderController::class, 'submitPaymentReference']);
});


Route::middleware(['auth:sanctum', 'admin'])
    ->prefix('admin')
    ->group(function () {

            Route::get('/dashboard', [DashboardController::class, 'index']);
            Route::get('/products', [AdminProductController::class, 'index']);
            Route::post('/products', [AdminProductController::class, 'store']);
            Route::get('/products/{product}', [AdminProductController::class, 'show']);
            Route::patch('/products/{product}', [AdminProductController::class, 'update']);
            Route::delete('/products/{product}', [AdminProductController::class, 'destroy']);

            Route::get('/categories', [AdminCategoryController::class, 'index']);
            Route::post('/categories', [AdminCategoryController::class, 'store']);
            Route::get('/categories/{category}', [AdminCategoryController::class, 'show']);
            Route::put('/categories/{category}', [AdminCategoryController::class, 'update']);
            Route::delete('/categories/{category}', [AdminCategoryController::class, 'destroy']);

            Route::get('/orders', [AdminOrderController::class, 'index']);
            Route::get('/orders/{order}', [AdminOrderController::class, 'show']);
            Route::patch('/orders/{order}', [AdminOrderController::class, 'update']);
            Route::patch('/orders/{order}/payment', [AdminOrderController::class, 'reviewPayment']);

            Route::get('/customers', [CustomerController::class, 'index']);
            Route::get('/customers/{customer}', [CustomerController::class, 'show']);

            Route::get('/admins', [AdminUserController::class, 'index']);
            Route::get('/admins/{admin}', [AdminUserController::class, 'show']);
            
            Route::middleware('super_admin')->group(function () {
                Route::patch('/users/{user}/role', [UserRoleController::class, 'updateRole']);
                
                Route::post('/site-settings', [SiteContentController::class, 'updateSettings']);
                Route::post('/hero', [SiteContentController::class, 'updateHero']);

                Route::get('/legal-documents', [AdminLegalDocumentController::class, 'index']);
                Route::get('/legal-documents/{legalDocument}', [AdminLegalDocumentController::class, 'show']);
                Route::post('/legal-documents/{legalDocument}/versions', [AdminLegalDocumentController::class, 'storeVersion']);
                Route::post('/legal-document-versions/{version}/publish', [AdminLegalDocumentController::class, 'publishVersion']);
                Route::patch('/legal-document-versions/{version}', [
                    AdminLegalDocumentController::class,
                    'updateVersion',
                ]);

            });
        });
