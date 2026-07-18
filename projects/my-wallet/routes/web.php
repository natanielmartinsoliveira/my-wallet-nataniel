<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/login'));

Route::get('/register', [RegisterController::class, 'create']);
Route::get('/login', [LoginController::class, 'create'])->name('login');

Route::middleware('throttle:6,1')->group(function () {
    Route::post('/register', [RegisterController::class, 'store']);
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy']);
    Route::get('/dashboard', [DashboardController::class, 'show']);
    Route::post('/dashboard/deposit', [DashboardController::class, 'deposit']);
    Route::post('/dashboard/transfer', [DashboardController::class, 'transfer']);
    Route::post('/dashboard/transactions/{transaction}/reverse', [DashboardController::class, 'reverse']);
});
