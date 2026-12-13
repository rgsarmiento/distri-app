<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CustomerDetailController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RouteController;
use App\Http\Middleware\VerifyErpApiToken;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

/* PRODUCTS */
Route::post('/products/store', [ProductController::class, 'store']);
Route::post('/products/deactivate', [ProductController::class, 'deactivateByCodes'])->middleware(VerifyErpApiToken::class);
/* Route::get('/products/get', [ProductController::class, 'getProducts']); */

/* CUSTOMERS */
Route::post('customer-details/create-customers', [CustomerDetailController::class, 'storeCustomers']);

/* ROUTES */
Route::post('/routes/store', [RouteController::class, 'syncRoutes']);
Route::get('/routes/{companyId?}', [RouteController::class, 'getCompanyRoutes']);

/* ORDERS */
Route::get('/orders/search/{companyId?}/{status?}', [OrderController::class, 'downloadOrders']);
Route::match(['get', 'post'], '/orders/update/{orderId}', [OrderController::class, 'updateOrderStatus']);
Route::post('/orders/update-multiple', [OrderController::class, 'updateMultipleOrderStatus']);
Route::post('/orders/{id}/substitute-item', [OrderController::class, 'substituteItem']);
