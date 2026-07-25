<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LoginController;
use App\Livewire\Dashboard\Overview;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| PocketOps routes
|--------------------------------------------------------------------------
|
| Only routes whose feature actually exists are registered. Navigation entries
| for unbuilt phases render as disabled rather than pointing at a 404.
|
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', Overview::class)->name('dashboard');
});
