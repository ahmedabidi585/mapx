<?php

use App\Http\Controllers\Api\AdminWalletController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\OrderMessageController;
use App\Http\Controllers\Api\PublicController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\TokenPackageController;
use App\Http\Controllers\Api\TokenPurchaseController;
use App\Http\Controllers\Api\WalletController;
use Illuminate\Support\Facades\Route;

// Public commercial homepage catalog & contact endpoints
Route::prefix('public')->middleware('throttle:api')->group(function () {
    Route::get('/services', [PublicController::class, 'services']);
    Route::get('/token-packages', [PublicController::class, 'tokenPackages']);
    Route::get('/file-config', [PublicController::class, 'fileConfig']);
    Route::post('/contact', [PublicController::class, 'contact'])->middleware('throttle:contact');
});

// Public authentication (strictly rate-limited against brute-force & spam)
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

// Authenticated server-side payment provider callback (HMAC verified, no session, rate-limited)
Route::post('/payments/webhook', [TokenPurchaseController::class, 'webhook'])
    ->middleware('throttle:webhook')
    ->name('api.payments.webhook');

// Temporary signed ECU file download endpoint (cryptographic signature + user authorization checked)
Route::get('/orders/files/signed/{order}/{type}', [OrderController::class, 'signedDownload'])
    ->middleware(['signed', 'throttle:api'])
    ->name('api.orders.files.signed');

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/logout-all', [AuthController::class, 'logoutAll']);
    Route::post('/auth/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:login');

    // In-app notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);

    // Customer wallet & packages
    Route::get('/wallet', [WalletController::class, 'index']);
    Route::get('/wallet/transactions', [WalletController::class, 'transactions']);
    Route::get('/token-packages', [TokenPackageController::class, 'index']);
    Route::get('/services', [ServiceController::class, 'index']);

    // Token purchases & invoices
    Route::get('/token-purchases', [TokenPurchaseController::class, 'index']);
    Route::post('/token-purchases', [TokenPurchaseController::class, 'store']);
    Route::get('/token-purchases/{purchase}', [TokenPurchaseController::class, 'show']);
    Route::get('/token-purchases/{purchase}/invoice', [TokenPurchaseController::class, 'invoice']);
    Route::post('/token-purchases/{purchase}/mock-complete', [TokenPurchaseController::class, 'mockComplete']);

    // Orders (backend token reservation + secure file exchange + messaging)
    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders/quote', [OrderController::class, 'quote']);
    Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:uploads');
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::post('/orders/{order}/assign', [OrderController::class, 'assign']);
    Route::post('/orders/{order}/start-processing', [OrderController::class, 'startProcessing']);
    Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus']);
    Route::patch('/orders/{order}/notes', [OrderController::class, 'updateNotes']);
    Route::post('/orders/{order}/files/original', [OrderController::class, 'uploadOriginal'])->middleware('throttle:uploads');
    Route::post('/orders/{order}/files/result', [OrderController::class, 'uploadResult'])->middleware('throttle:uploads');
    Route::get('/orders/{order}/files/{type}', [OrderController::class, 'downloadFile']);
    Route::get('/orders/{order}/files/{type}/signed-url', [OrderController::class, 'signedDownloadUrl']);
    Route::post('/orders/{order}/deliver', [OrderController::class, 'deliver'])->middleware('throttle:uploads');
    Route::post('/orders/{order}/complete', [OrderController::class, 'complete']);
    Route::post('/orders/{order}/reject', [OrderController::class, 'reject']);
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);
    Route::post('/orders/{order}/request-information', [OrderController::class, 'requestInformation']);
    Route::get('/orders/{order}/messages', [OrderMessageController::class, 'index']);
    Route::post('/orders/{order}/messages', [OrderMessageController::class, 'store']);

    // Administrator token management & operations
    Route::prefix('admin')->middleware('role:admin')->group(function () {
        Route::get('/dashboard', [AdminWalletController::class, 'dashboard']);
        Route::get('/technicians', [AdminWalletController::class, 'technicians']);
        Route::get('/wallets', [AdminWalletController::class, 'wallets']);
        Route::get('/wallets/{wallet}', [AdminWalletController::class, 'wallet']);
        Route::post('/wallets/{wallet}/adjust', [AdminWalletController::class, 'adjust']);

        Route::get('/token-packages', [AdminWalletController::class, 'tokenPackages']);
        Route::post('/token-packages', [AdminWalletController::class, 'storeTokenPackage']);
        Route::put('/token-packages/{package}', [AdminWalletController::class, 'updateTokenPackage']);
        Route::delete('/token-packages/{package}', [AdminWalletController::class, 'deleteTokenPackage']);

        Route::get('/token-transactions', [AdminWalletController::class, 'transactions']);
        Route::get('/pending-payments', [AdminWalletController::class, 'pendingPayments']);
        Route::get('/services', [AdminWalletController::class, 'services']);
        Route::post('/services', [AdminWalletController::class, 'storeService']);
        Route::put('/services/{service}', [AdminWalletController::class, 'updateService']);
        Route::post('/quotations', [AdminWalletController::class, 'quotations']);
        Route::get('/audit-logs', [AdminWalletController::class, 'auditLogs']);
    });
});
