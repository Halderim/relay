<?php

use App\Http\Controllers\Chat\AttachmentController;
use App\Http\Controllers\Chat\CategoryController;
use App\Http\Controllers\Chat\ChannelController;
use App\Http\Controllers\Chat\ChannelOverrideController;
use App\Http\Controllers\Chat\MessageController;
use App\Http\Controllers\Chat\ReactionController;
use App\Http\Controllers\Joining\InviteController;
use App\Http\Controllers\Joining\JoinController;
use App\Http\Controllers\SetupController;
use App\Http\Middleware\EnsureSetupIsPending;
use Illuminate\Support\Facades\Route;

Route::middleware(EnsureSetupIsPending::class)->group(function () {
    Route::get('setup', [SetupController::class, 'show'])->name('setup');
    Route::post('setup', [SetupController::class, 'store'])->middleware('throttle:6,1')->name('setup.store');
});

Route::inertia('/', 'Welcome')->name('home');

Route::middleware('guest')->group(function () {
    Route::get('join', [JoinController::class, 'show'])->name('join');
    Route::post('join', [JoinController::class, 'store'])->middleware('throttle:join')->name('join.store');
    Route::get('invite/{code}', [JoinController::class, 'invite'])->middleware('throttle:invite-lookup')->name('invites.accept');
    Route::post('invite/{code}', [JoinController::class, 'acceptInvite'])->middleware('throttle:join')->name('invites.register');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [ChannelController::class, 'home'])->name('dashboard');

    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::patch('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::post('categories/{category}/move', [CategoryController::class, 'move'])->name('categories.move');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

    Route::post('channels', [ChannelController::class, 'store'])->name('channels.store');
    Route::get('channels/{channel}', [ChannelController::class, 'show'])->name('channels.show');
    Route::post('channels/{channel}/typing', [ChannelController::class, 'typing'])->middleware('throttle:typing')->name('channels.typing');
    Route::post('channels/{channel}/read', [ChannelController::class, 'read'])->middleware('throttle:reactions')->name('channels.read');
    Route::get('channels/{channel}/settings', [ChannelController::class, 'settings'])->name('channels.settings');
    Route::patch('channels/{channel}', [ChannelController::class, 'update'])->name('channels.update');
    Route::post('channels/{channel}/move', [ChannelController::class, 'move'])->name('channels.move');
    Route::delete('channels/{channel}', [ChannelController::class, 'destroy'])->name('channels.destroy');
    Route::put('channels/{channel}/overrides/{role}', [ChannelOverrideController::class, 'update'])->name('channels.overrides.update');
    Route::get('invites', [InviteController::class, 'index'])->name('invites.index');
    Route::post('invites', [InviteController::class, 'store'])->middleware('throttle:invites')->name('invites.store');
    Route::delete('invites/{invite}', [InviteController::class, 'destroy'])->name('invites.destroy');

    Route::post('channels/{channel}/messages', [MessageController::class, 'store'])
        ->middleware('throttle:messages')
        ->name('channels.messages.store');

    // A Message is only found through its own Channel.
    Route::scopeBindings()->group(function () {
        Route::patch('channels/{channel}/messages/{message}', [MessageController::class, 'update'])
            ->middleware('throttle:messages')
            ->name('channels.messages.update');
        Route::delete('channels/{channel}/messages/{message}', [MessageController::class, 'destroy'])
            ->name('channels.messages.destroy');
        Route::post('channels/{channel}/messages/{message}/reactions', [ReactionController::class, 'store'])
            ->middleware('throttle:reactions')
            ->name('channels.messages.reactions.store');
        Route::delete('channels/{channel}/messages/{message}/reactions', [ReactionController::class, 'destroy'])
            ->middleware('throttle:reactions')
            ->name('channels.messages.reactions.destroy');
        Route::get('channels/{channel}/messages/{message}/attachments', [AttachmentController::class, 'index'])
            ->middleware('throttle:reactions')
            ->name('channels.messages.attachments.index');
    });

    // Signed and short-lived; the controller also checks that the viewer can see the Message.
    Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])
        ->middleware('signed:relative')
        ->name('attachments.show');
});

require __DIR__.'/settings.php';
