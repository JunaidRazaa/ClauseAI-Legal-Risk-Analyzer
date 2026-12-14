<?php

use App\Http\Controllers\BotApiController;
use App\Http\Controllers\SignatureController;
use Illuminate\Support\Facades\Route;

// Health & Bot Telemetry Endpoints
Route::get('/health', [BotApiController::class, 'health'])->name('api.health');
Route::get('/bot/summary', [BotApiController::class, 'summary'])->name('api.bot.summary');

// DocuSign Connect Webhook Endpoint
Route::post('/webhooks/docusign', [SignatureController::class, 'webhook'])->name('api.webhooks.docusign');
