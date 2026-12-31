<?php

use App\Http\Controllers\BrandingController;
use App\Http\Controllers\Chat\AttachmentController;
use App\Http\Controllers\Chat\BlockController;
use App\Http\Controllers\Chat\CategoryController;
use App\Http\Controllers\Chat\ChannelController;
use App\Http\Controllers\Chat\ChannelOverrideController;
use App\Http\Controllers\Chat\ConversationController;
use App\Http\Controllers\Chat\CustomEmojiController;
use App\Http\Controllers\Chat\DirectConversationController;
use App\Http\Controllers\Chat\MemberSearchController;
use App\Http\Controllers\Chat\MessageController;
use App\Http\Controllers\Chat\ModerationController;
use App\Http\Controllers\Chat\ReactionController;
use App\Http\Controllers\Chat\SearchController;
use App\Http\Controllers\Joining\InviteController;
use App\Http\Controllers\Joining\JoinController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\SetupController;
use App\Http\Middleware\EnsureSetupIsPending;
use Illuminate\Support\Facades\Route;

Route::middleware(EnsureSetupIsPending::class)->group(function () {
    Route::get('setup', [SetupController::class, 'show'])->name('setup');
    Route::post('setup', [SetupController::class, 'store'])->middleware('throttle:6,1')->name('setup.store');
});

Route::get('branding/logo', [BrandingController::class, 'logo'])->name('branding.logo');
Route::get('branding/icon-{size}.png', [ManifestController::class, 'icon'])->whereNumber('size')->name('branding.icon');
Route::get('manifest.webmanifest', [ManifestController::class, 'manifest'])->name('manifest');

// The chat moved from /dashboard to /: old links and installed apps keep working.
Route::redirect('dashboard', '/');

Route::middleware('guest')->group(function () {
    Route::get('join', [JoinController::class, 'show'])->name('join');
    Route::post('join', [JoinController::class, 'store'])->middleware('throttle:join')->name('join.store');
    Route::get('invite/{code}', [JoinController::class, 'invite'])->middleware('throttle:invite-lookup')->name('invites.accept');
    Route::post('invite/{code}', [JoinController::class, 'acceptInvite'])->middleware('throttle:join')->name('invites.register');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/', [ChannelController::class, 'home'])->name('home');

    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::patch('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::post('categories/{category}/move', [CategoryController::class, 'move'])->name('categories.move');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

    Route::post('channels', [ChannelController::class, 'store'])->name('channels.store');
    Route::get('channels/{channel}', [ChannelController::class, 'show'])->name('channels.show');
    Route::post('channels/{channel}/typing', [ConversationController::class, 'typing'])->middleware('throttle:typing')->name('channels.typing');
    Route::post('channels/{channel}/read', [ConversationController::class, 'read'])->middleware('throttle:reactions')->name('channels.read');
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

    // Direct Conversations: the same Message routes as Channels, on the same controllers.
    Route::post('direct', [DirectConversationController::class, 'store'])->middleware('throttle:invites')->name('direct.store');
    Route::get('direct/{conversation}', [DirectConversationController::class, 'show'])->name('direct.show');
    Route::post('direct/{conversation}/participants', [DirectConversationController::class, 'addParticipants'])->name('direct.participants.store');
    Route::delete('direct/{conversation}/participants', [DirectConversationController::class, 'leave'])->name('direct.leave');
    Route::post('direct/{conversation}/typing', [ConversationController::class, 'typing'])->middleware('throttle:typing')->name('direct.typing');
    Route::post('direct/{conversation}/read', [ConversationController::class, 'read'])->middleware('throttle:reactions')->name('direct.read');
    Route::post('direct/{conversation}/messages', [MessageController::class, 'store'])
        ->middleware('throttle:messages')
        ->name('direct.messages.store');

    Route::scopeBindings()->group(function () {
        Route::patch('direct/{conversation}/messages/{message}', [MessageController::class, 'update'])
            ->middleware('throttle:messages')
            ->name('direct.messages.update');
        Route::delete('direct/{conversation}/messages/{message}', [MessageController::class, 'destroy'])
            ->name('direct.messages.destroy');
        Route::post('direct/{conversation}/messages/{message}/reactions', [ReactionController::class, 'store'])
            ->middleware('throttle:reactions')
            ->name('direct.messages.reactions.store');
        Route::delete('direct/{conversation}/messages/{message}/reactions', [ReactionController::class, 'destroy'])
            ->middleware('throttle:reactions')
            ->name('direct.messages.reactions.destroy');
        Route::get('direct/{conversation}/messages/{message}/attachments', [AttachmentController::class, 'index'])
            ->middleware('throttle:reactions')
            ->name('direct.messages.attachments.index');
    });

    Route::post('members/{member}/timeout', [ModerationController::class, 'timeout'])->middleware('throttle:moderation')->name('members.timeout');
    Route::post('members/{member}/ban', [ModerationController::class, 'ban'])->middleware('throttle:moderation')->name('members.ban');
    Route::post('members/{member}/block', [BlockController::class, 'store'])->middleware('throttle:moderation')->name('members.block');
    Route::delete('members/{member}/block', [BlockController::class, 'destroy'])->middleware('throttle:moderation')->name('members.unblock');
    Route::get('settings/blocked', [BlockController::class, 'index'])->name('blocked.index');
    Route::get('search', SearchController::class)->middleware('throttle:reactions')->name('search');
    Route::get('members/search', MemberSearchController::class)->middleware('throttle:reactions')->name('members.search');

    // Only signed-in Members see Custom Emojis.
    Route::get('emojis/{emoji}/{version}', [CustomEmojiController::class, 'show'])->name('emojis.show');
    Route::get('emojis/{emoji}/{version}/still', [CustomEmojiController::class, 'still'])->name('emojis.still');

    // Signed and short-lived; the controller also checks that the viewer can see the Message.
    Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])
        ->middleware('signed:relative')
        ->name('attachments.show');
});

require __DIR__.'/settings.php';
