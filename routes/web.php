<?php

use App\Http\Controllers\Chat\CategoryController;
use App\Http\Controllers\Chat\ChannelController;
use App\Http\Controllers\Chat\MessageController;
use App\Http\Controllers\SetupController;
use App\Http\Middleware\EnsureSetupIsPending;
use Illuminate\Support\Facades\Route;

Route::middleware(EnsureSetupIsPending::class)->group(function () {
    Route::get('setup', [SetupController::class, 'show'])->name('setup');
    Route::post('setup', [SetupController::class, 'store'])->middleware('throttle:6,1')->name('setup.store');
});

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [ChannelController::class, 'home'])->name('dashboard');

    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::post('channels', [ChannelController::class, 'store'])->name('channels.store');
    Route::get('channels/{channel}', [ChannelController::class, 'show'])->name('channels.show');
    Route::post('channels/{channel}/messages', [MessageController::class, 'store'])
        ->middleware('throttle:messages')
        ->name('channels.messages.store');
});

require __DIR__.'/settings.php';
