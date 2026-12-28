<?php

use App\Attachments\AttachmentStorage;
use App\Members\DataExportStatus;
use App\Models\Attachment;
use App\Models\Channel;
use App\Models\DataExport;
use App\Models\DirectConversation;
use App\Models\Member;
use App\Models\Message;
use App\Models\Reaction;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake(AttachmentStorage::LOCAL);
    Storage::fake(DataExport::DISK);
    $this->member = Member::factory()->create(['password' => 'Correct-Horse-7', 'email' => 'leaving@example.com']);
    $this->other = Member::factory()->create();
    $this->channel = Channel::factory()->create();
});

function deleteAccount(Member $member, array $data = []): TestResponse
{
    return test()->actingAs($member)->delete(route('profile.destroy'), ['password' => 'Correct-Horse-7', ...$data]);
}

test('by default the Messages stay, under the Deleted Member, while profile and email are gone', function () {
    $message = Message::factory()->for($this->channel)->for($this->member, 'author')->create(['body' => 'still useful']);

    deleteAccount($this->member)->assertRedirect('/');

    $this->assertGuest();
    expect(Member::query()->whereKey($this->member->id)->exists())->toBeFalse()
        ->and(Member::query()->where('email', 'leaving@example.com')->exists())->toBeFalse()
        ->and($message->fresh()->member_id)->toBeNull()
        ->and($message->fresh()->body)->toBe('still useful');
});

test('the Member may delete their Messages with the account instead', function () {
    $message = Message::factory()->for($this->channel)->for($this->member, 'author')->create();
    $reply = Message::factory()->for($this->channel)->for($this->other, 'author')->create(['reply_to_id' => $message->id, 'is_reply' => true]);

    deleteAccount($this->member, ['delete_messages' => '1'])->assertRedirect('/');

    expect(Message::query()->whereKey($message->id)->exists())->toBeFalse()
        // Others' Replies stay; they show the original as deleted.
        ->and($reply->fresh()->reply_to_id)->toBeNull()
        ->and($reply->fresh()->is_reply)->toBeTrue();
});

test('Attachments and their files are always erased, also when the Messages are kept', function (bool $deleteMessages) {
    $message = Message::factory()->for($this->channel)->for($this->member, 'author')->create(['body' => 'see file']);
    $attachment = Attachment::factory()->for($message)->create();
    Storage::disk(AttachmentStorage::LOCAL)->put($attachment->path, 'secret');

    deleteAccount($this->member, ['delete_messages' => $deleteMessages ? '1' : '0']);

    expect(Attachment::query()->count())->toBe(0);
    Storage::disk(AttachmentStorage::LOCAL)->assertMissing($attachment->path);
})->with(['keeping Messages' => false, 'deleting Messages' => true]);

test('a kept Message that was only Attachments goes with them', function () {
    $message = Message::factory()->for($this->channel)->for($this->member, 'author')->create(['body' => '']);
    Attachment::factory()->for($message)->create();

    deleteAccount($this->member);

    expect(Message::query()->whereKey($message->id)->exists())->toBeFalse();
});

test('the avatar file is erased', function () {
    Storage::disk(AttachmentStorage::LOCAL)->put('avatars/me.webp', 'image');
    $this->member->forceFill(['avatar_disk' => AttachmentStorage::LOCAL, 'avatar_path' => 'avatars/me.webp'])->save();

    deleteAccount($this->member);

    Storage::disk(AttachmentStorage::LOCAL)->assertMissing('avatars/me.webp');
});

test('Reactions, exports and sessions go too', function () {
    config(['session.driver' => 'database']);
    Reaction::factory()->for($this->member)->create();
    $export = DataExport::query()->forceCreate(['member_id' => $this->member->id, 'status' => DataExportStatus::Ready, 'path' => 'exports/x.json', 'completed_at' => now()]);
    Storage::disk(DataExport::DISK)->put('exports/x.json', '{}');
    DB::table('sessions')->insert(['id' => 'elsewhere', 'user_id' => $this->member->id, 'payload' => '', 'last_activity' => time()]);

    deleteAccount($this->member);

    expect(Reaction::query()->count())->toBe(0)
        ->and(DataExport::query()->whereKey($export->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'elsewhere')->exists())->toBeFalse();
    Storage::disk(DataExport::DISK)->assertMissing('exports/x.json');
});

test('a Direct Conversation left empty goes; one with others left stays', function () {
    $alone = DirectConversation::factory()->between($this->member)->create();
    $shared = DirectConversation::factory()->between($this->member, $this->other)->create();

    deleteAccount($this->member);

    expect(DirectConversation::query()->whereKey($alone->id)->exists())->toBeFalse()
        ->and(DirectConversation::query()->whereKey($shared->id)->exists())->toBeTrue();
});

test('needs the current password', function () {
    deleteAccount($this->member, ['password' => 'wrong'])->assertSessionHasErrors('password');

    expect(Member::query()->whereKey($this->member->id)->exists())->toBeTrue();
});

test('the Owner can\'t delete their account before handing over ownership', function () {
    $owner = owner();
    $owner->forceFill(['password' => 'Correct-Horse-7'])->save();

    deleteAccount($owner)->assertSessionHasErrors(['account' => __('members.deletion.owner_first')]);

    expect(Member::owner()?->id)->toBe($owner->id);
    $this->actingAs($owner)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('isOwner', true));
});

test('a pending password reset goes with the account, and expired tokens are cleared daily', function () {
    Password::broker()->createToken($this->member);
    Password::broker()->createToken($this->other);

    deleteAccount($this->member)->assertRedirect();

    expect(DB::table('password_reset_tokens')->pluck('email')->all())->toBe([$this->other->email])
        ->and(collect(app(Schedule::class)->events())->contains(fn ($event) => str_contains((string) $event->command, 'auth:clear-resets')))->toBeTrue();
});
