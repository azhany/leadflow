<?php

use App\Http\Controllers\CustomerChatController;
use App\Http\Controllers\Internal\InternalActionsController;
use App\Http\Controllers\Internal\InternalContextController;
use App\Http\Controllers\SimulatedMessagingController;
use App\Http\Middleware\AuthenticateCustomerSession;
use App\Http\Middleware\VerifySimulatedWebhookSignature;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/simulated-messaging', SimulatedMessagingController::class)
    ->middleware([VerifySimulatedWebhookSignature::class, 'throttle:webhook'])
    ->name('webhooks.simulated-messaging');

Route::prefix('internal/v1')
    ->middleware(['internal.service', 'throttle:internal'])
    ->group(function () {
        Route::get('/events/{eventId}/context', [InternalContextController::class, 'context']);
        Route::post('/faq/search', [InternalContextController::class, 'faqSearch']);
        Route::post('/conversations/{conversationId}/actions', [InternalActionsController::class, 'commit']);
    });

Route::post('/demo/sessions', [CustomerChatController::class, 'start'])->middleware('throttle:demo-session');
Route::prefix('/demo/sessions/{sessionId}')
    ->whereUuid('sessionId')
    ->middleware(['throttle:demo-chat-traffic', AuthenticateCustomerSession::class])
    ->group(function () {
        Route::post('/messages', [CustomerChatController::class, 'send'])->middleware('throttle:demo-chat-write');
        Route::get('/messages', [CustomerChatController::class, 'timeline'])->middleware('throttle:demo-chat-read');
    });
