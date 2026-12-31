<?php

use App\Events\DataExportReady;
use App\Jobs\ExportMemberData;
use App\Members\DataExportStatus;
use App\Models\Attachment;
use App\Models\Channel;
use App\Models\DataExport;
use App\Models\DirectConversation;
use App\Models\Member;
use App\Models\Message;
use App\Models\Reaction;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake(DataExport::DISK);
    $this->member = Member::factory()->create(['username' => 'ada', 'display_name' => 'Ada', 'email' => 'ada@example.com']);
});

/**
 * The export file of the Member's latest export, decoded.
 *
 * @return array<string, mixed>
 */
function exportedData(Member $member): array
{
    $export = DataExport::query()->where('member_id', $member->id)->latest('id')->firstOrFail();

    return json_decode(Storage::disk(DataExport::DISK)->get($export->path), true, flags: JSON_THROW_ON_ERROR);
}

test('asking for an export queues it once', function () {
    Queue::fake();

    $this->actingAs($this->member)->post(route('exports.store'))->assertRedirect();
    $this->post(route('exports.store'));

    Queue::assertPushed(ExportMemberData::class, 1);
    expect(DataExport::query()->sole()->status)->toBe(DataExportStatus::Pending);
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('dataExport.status', 'pending'));
});

test('the export holds the profile and only the Member\'s own Messages, Attachments by name', function () {
    Event::fake([DataExportReady::class]);
    $channel = Channel::factory()->create(['name' => 'general']);
    $own = Message::factory()->for($channel)->for($this->member, 'author')->create(['body' => 'my words']);
    Attachment::factory()->for($own)->create(['name' => 'plan.pdf']);
    $direct = DirectConversation::factory()->between($this->member, Member::factory()->create())->create();
    Message::factory()->inDirect($direct)->for($this->member, 'author')->create(['body' => 'privately']);
    Message::factory()->for($channel)->create(['body' => 'someone else\'s words']);
    Reaction::factory()->for($this->member)->for($own)->create(['emoji' => '👍']);
    Reaction::factory()->for($this->member)->for($own)->create(['emoji' => ':wave:']);

    $this->actingAs($this->member)->post(route('exports.store'));

    $data = exportedData($this->member);
    expect($data['profile'])->toMatchArray(['username' => 'ada', 'display_name' => 'Ada', 'email' => 'ada@example.com', 'is_owner' => false])
        ->and(array_column($data['messages'], 'body'))->toBe(['my words', 'privately'])
        ->and($data['messages'][0]['conversation'])->toBe(['type' => 'channel', 'id' => $channel->id, 'name' => 'general'])
        ->and($data['messages'][0]['attachments'][0])->toMatchArray(['name' => 'plan.pdf'])
        ->and($data['messages'][1]['conversation'])->toBe(['type' => 'direct', 'id' => $direct->id])
        ->and($data['reactions'][0])->toMatchArray(['message_id' => $own->id, 'emoji' => '👍'])
        ->and($data['reactions'][1])->toMatchArray(['message_id' => $own->id, 'emoji' => ':wave:'])
        ->and(json_encode($data))->not->toContain('someone else');
    Event::assertDispatched(DataExportReady::class, fn (DataExportReady $event): bool => $event->broadcastOn()->name === 'private-members.'.$this->member->id);
});

test('the finished export is offered through a signed link, to its Member only', function () {
    $this->actingAs($this->member)->post(route('exports.store'));

    $url = null;
    $this->get(route('profile.edit'))->assertInertia(function (Assert $page) use (&$url) {
        $page->where('dataExport.status', 'ready');
        $url = $page->toArray()['props']['dataExport']['url'];
    });

    $download = $this->get($url)->assertOk()->assertDownload('chat-export-ada-'.now()->format('Y-m-d').'.json');
    expect(json_decode($download->streamedContent(), true)['profile']['username'])->toBe('ada');

    // Without the signature, or for someone else, there is nothing.
    $export = DataExport::query()->sole();
    $this->get('/exports/'.$export->id)->assertForbidden();
    $this->actingAs(Member::factory()->create())->get($url)->assertNotFound();
});

test('a failed export says so', function () {
    $export = DataExport::query()->forceCreate(['member_id' => $this->member->id, 'status' => DataExportStatus::Pending]);

    (new ExportMemberData($export->id))->failed(new RuntimeException('disk full'));

    expect($export->fresh()->status)->toBe(DataExportStatus::Failed);
});

test('expired exports and their files are erased daily', function () {
    Storage::disk(DataExport::DISK)->put('exports/old.json', '{}');
    $old = DataExport::query()->forceCreate(['member_id' => $this->member->id, 'status' => DataExportStatus::Ready, 'path' => 'exports/old.json', 'completed_at' => now()->subDays(8)]);
    $fresh = DataExport::query()->forceCreate(['member_id' => $this->member->id, 'status' => DataExportStatus::Ready, 'path' => 'exports/new.json', 'completed_at' => now()]);

    $this->artisan('exports:prune')->assertSuccessful();

    expect(DataExport::query()->pluck('id')->all())->toBe([$fresh->id]);
    Storage::disk(DataExport::DISK)->assertMissing('exports/old.json');
    expect($old->exists)->toBeTrue();
});

test('pruning and the profile page follow the retention Setting', function () {
    app(Settings::class)->set(Setting::DataExportRetentionDays, 2);
    $old = DataExport::query()->forceCreate(['member_id' => $this->member->id, 'status' => DataExportStatus::Ready, 'path' => 'exports/old.json', 'completed_at' => now()->subDays(3)]);
    $kept = DataExport::query()->forceCreate(['member_id' => $this->member->id, 'status' => DataExportStatus::Ready, 'path' => 'exports/kept.json', 'completed_at' => now()->subDay()]);

    $this->artisan('exports:prune')->assertSuccessful();

    expect(DataExport::query()->pluck('id')->all())->toBe([$kept->id])
        ->and($kept->expiresAt()?->toDateString())->toBe(now()->addDay()->toDateString());
    $this->actingAs($this->member)->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('exportKeepDays', 2));
    expect($old->exists)->toBeTrue();
});

test('an export whose row is deleted while its file is written leaves no file behind', function () {
    Message::factory()->for(Channel::factory())->for($this->member, 'author')->create();
    $export = DataExport::query()->forceCreate(['member_id' => $this->member->id, 'status' => DataExportStatus::Pending]);

    // The account deletion commits while the job is reading the Messages.
    Message::retrieved(function () use ($export): void {
        DataExport::query()->whereKey($export->id)->delete();
    });

    (new ExportMemberData($export->id))->handle();

    expect(Storage::disk(DataExport::DISK)->allFiles('exports'))->toBe([]);
});

test('deleting an export erases the file its job saved after the export was loaded', function () {
    $export = DataExport::query()->forceCreate(['member_id' => $this->member->id, 'status' => DataExportStatus::Pending]);
    $loaded = DataExport::query()->findOrFail($export->id);

    Storage::disk(DataExport::DISK)->put('exports/late.json', '{}');
    DataExport::query()->whereKey($export->id)->update(['status' => DataExportStatus::Ready, 'path' => 'exports/late.json']);

    $loaded->delete();

    Storage::disk(DataExport::DISK)->assertMissing('exports/late.json');
});

test('pruning erases old export files no export points at, and keeps the rest', function () {
    $disk = Storage::disk(DataExport::DISK);
    $disk->put('exports/9/orphan.json', '{}');
    $disk->put('exports/9/recent-orphan.json', '{}');
    $disk->put('exports/9/kept.json', '{}');
    touch($disk->path('exports/9/orphan.json'), now()->subDays(8)->getTimestamp());
    touch($disk->path('exports/9/kept.json'), now()->subDays(8)->getTimestamp());
    DataExport::query()->forceCreate(['member_id' => $this->member->id, 'status' => DataExportStatus::Ready, 'path' => 'exports/9/kept.json', 'completed_at' => now()]);

    $this->artisan('exports:prune')->assertSuccessful();

    $disk->assertMissing('exports/9/orphan.json');
    $disk->assertExists('exports/9/recent-orphan.json');
    $disk->assertExists('exports/9/kept.json');
});
