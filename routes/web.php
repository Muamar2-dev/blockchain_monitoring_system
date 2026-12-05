<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExplorerController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\NetworkController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

// Public Dashboard dan Explorer
Route::get('/', [DashboardController::class, 'index'])->name('home');
Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

Route::get('/explorer', [ExplorerController::class, 'index'])->name('explorer');
Route::get('/explorer/search', [ExplorerController::class, 'search'])->name('explorer.search');

// Authentication
Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);

    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

// Private Features (User & Admin)
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::resource('wallets', WalletController::class)->except(['show']);

    Route::get('/monitoring', [MonitoringController::class, 'index'])->name('monitoring');
    Route::post('/monitoring/sync/{wallet?}', [MonitoringController::class, 'sync'])->name('monitoring.sync');

    Route::get('/transactions/{hash}', [MonitoringController::class, 'show'])->name('transactions.show');
});

// Admin Only
Route::middleware(['auth', 'admin'])->group(function () {
    Route::resource('networks', NetworkController::class)->except(['show']);
});
