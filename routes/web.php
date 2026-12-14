<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ObligationController;
use App\Http\Controllers\SignatureController;
use Illuminate\Support\Facades\Route;

// Public Guest Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.post');
});

// Sandbox E-Signature Signing Page (accessible by external signers & evaluators)
Route::get('/sign/sandbox/{envelopeId}', [SignatureController::class, 'showSandbox'])->name('signatures.sandbox.show');
Route::post('/sign/sandbox/{envelopeId}', [SignatureController::class, 'completeSandbox'])->name('signatures.sandbox.complete');

// Authenticated Workspace Routes
Route::middleware('auth')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/check-renewals', [DashboardController::class, 'runRenewalCheck'])->name('dashboard.check-renewals');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Contracts Module
    Route::get('/contracts', [ContractController::class, 'index'])->name('contracts.index');
    Route::get('/contracts/create', [ContractController::class, 'create'])->name('contracts.create');
    Route::post('/contracts', [ContractController::class, 'store'])->name('contracts.store');
    Route::get('/contracts/{contract}', [ContractController::class, 'show'])->name('contracts.show');
    Route::post('/contracts/{contract}/reanalyze', [ContractController::class, 'reanalyze'])->name('contracts.reanalyze');
    Route::get('/contracts/{contract}/report', [ContractController::class, 'report'])->name('contracts.report');
    Route::get('/contracts/{contract}/download', [ContractController::class, 'download'])->name('contracts.download');
    Route::delete('/contracts/{contract}', [ContractController::class, 'destroy'])->name('contracts.destroy');

    // E-Signature Dispatch & Management
    Route::post('/contracts/{contract}/signatures', [SignatureController::class, 'dispatch'])->name('signatures.dispatch');
    Route::post('/signatures/{signatureRequest}/void', [SignatureController::class, 'void'])->name('signatures.void');

    // Proactive Obligations & Renewals Tracker
    Route::get('/obligations', [ObligationController::class, 'index'])->name('obligations.index');
    Route::post('/obligations', [ObligationController::class, 'store'])->name('obligations.store');
    Route::patch('/obligations/{obligation}/complete', [ObligationController::class, 'complete'])->name('obligations.complete');
    Route::delete('/obligations/{obligation}', [ObligationController::class, 'destroy'])->name('obligations.destroy');

    // Immutable Audit Trail
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit.index');

    // In-App Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
});
