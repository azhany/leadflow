<?php

use App\Http\Controllers\MetricsController;
use App\Http\Controllers\Sales\SalesAuthController;
use App\Http\Controllers\Sales\SalesInboxController;
use App\Http\Controllers\Sales\SalesReplyController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/health/live', fn () => response()->json(['status' => 'live']));

Route::get('/health/ready', function () {
    try {
        DB::connection()->getPdo();

        return response()->json(['status' => 'ready']);
    } catch (Throwable) {
        return response()->json(['status' => 'unavailable'], 503);
    }
});

Route::get('/metrics', MetricsController::class)->name('metrics');

Route::prefix('sales/api')->group(function () {
    Route::get('/session', [SalesAuthController::class, 'session'])->name('sales.session');
    Route::post('/login', [SalesAuthController::class, 'login'])->name('sales.login');
    Route::post('/logout', [SalesAuthController::class, 'logout'])->name('sales.logout');

    Route::middleware('sales.auth')->group(function () {
        Route::get('/handoffs', [SalesInboxController::class, 'index'])->name('sales.handoffs.index');
        Route::get('/conversations/{conversationId}', [SalesInboxController::class, 'show'])->name('sales.conversations.show');
        Route::post('/conversations/{conversationId}/messages', [SalesReplyController::class, 'send'])
            ->whereUuid('conversationId');
        Route::post('/conversations/{conversationId}/messages/{messageId}/retry', [SalesReplyController::class, 'retry'])
            ->whereUuid(['conversationId', 'messageId']);
        Route::post('/handoffs/{handoffId}/claim', [SalesInboxController::class, 'claim'])->name('sales.handoffs.claim');
        Route::post('/handoffs/{handoffId}/close', [SalesInboxController::class, 'close'])->name('sales.handoffs.close');
    });
});
