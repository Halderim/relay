<?php

use App\Access\Permission;
use App\Attachments\Attachments;
use App\Attachments\AttachmentStorage;
use App\Attachments\UploadLimits;
use App\Events\MessageEdited;
use App\Jobs\GenerateThumbnail;
use App\Models\Attachment;
use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\Member;
use App\Models\Message;
use App\Models\Role;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use League\Flysystem\UnableToWriteFile;

beforeEach(function () {
    Storage::fake(AttachmentStorage::LOCAL);
    Storage::fake(AttachmentStorage::S3);
    $this->channel = Channel::factory()->create();
    $this->member = Member::factory()->create();
    $this->actingAs($this->member);
});

/**
 * A real PNG of the given size, so image detection and thumbnails have something to decode.
 */
function png(string $name, int $width, int $height): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 50, 50));
    ob_start();
    imagepng($image);

    return UploadedFile::fake()->createWithContent($name, (string) ob_get_clean());
}

function postFiles(Channel $channel, array $files, ?string $body = null): TestResponse
{
    return test()->post(route('channels.messages.store', $channel), array_filter(['body' => $body, 'files' => $files], fn ($value) => $value !== null));
}

function denyInChannel(Channel $channel, Permission $permission): void
{
    ChannelOverride::factory()->for($channel)->for(Role::everyone())->create(['deny' => [$permission->value]]);
}

describe('uploading', function () {
    test('files are stored with the Message and shown with it', function () {
        Queue::fake();

        postFiles($this->channel, [UploadedFile::fake()->create('Report Q4.pdf', 120, 'application/pdf')], 'see attached')
            ->assertSessionHasNoErrors();

        $attachment = Attachment::query()->sole();
        expect($attachment->name)->toBe('Report Q4.pdf')
            ->and($attachment->disk)->toBe(AttachmentStorage::LOCAL)
            ->and($attachment->isImage())->toBeFalse()
            ->and($attachment->message->body)->toBe('see attached');
        Storage::disk(AttachmentStorage::LOCAL)->assertExists($attachment->path);

        $this->get(route('channels.show', $this->channel))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canAttach', true)
                ->where('attachmentRules.maxSize', 10 * 1024 * 1024)
                ->where('messages.data.0.attachments.0.name', 'Report Q4.pdf')
                ->where('messages.data.0.attachments.0.is_image', false)
                ->where('messages.data.0.attachments.0.url', fn (string $url) => str_starts_with($url, '/attachments/') && str_contains($url, 'signature=') && str_contains($url, 'expires='))
                ->where('messages.data.0.attachments.0.thumbnail_url', null));
    });

    test('a Message may be only Attachments', function () {
        postFiles($this->channel, [UploadedFile::fake()->create('notes.txt', 1)])->assertSessionHasNoErrors();

        expect(Message::query()->sole()->body)->toBe('');
    });

    test('a Message needs text or files', function () {
        postFiles($this->channel, [])->assertSessionHasErrors('body');
    });

    test('files larger than the maximum size Setting are refused', function () {
        app(Settings::class)->set(Setting::AttachmentMaxSize, 1);

        postFiles($this->channel, [UploadedFile::fake()->create('big.pdf', 1025)])->assertSessionHasErrors('files.0');
        postFiles($this->channel, [UploadedFile::fake()->create('fits.pdf', 1024)])->assertSessionHasNoErrors();
    });

    test('only the allowed types Setting\'s extensions are accepted', function () {
        app(Settings::class)->set(Setting::AttachmentTypes, ['pdf']);

        postFiles($this->channel, [UploadedFile::fake()->create('tool.exe', 1)])->assertSessionHasErrors('files.0');
        postFiles($this->channel, [png('photo.png', 10, 10)])->assertSessionHasErrors('files.0');
        postFiles($this->channel, [UploadedFile::fake()->create('ok.PDF', 1)])->assertSessionHasNoErrors();

        expect(Attachment::query()->count())->toBe(1);
    });

    test('a Message carries at most as many files as the Setting allows', function () {
        $files = fn (int $count) => array_map(fn (int $i) => UploadedFile::fake()->create("f{$i}.txt", 1), range(1, $count));

        postFiles($this->channel, $files(11))->assertSessionHasErrors('files');

        app(Settings::class)->set(Setting::AttachmentMaxFiles, 2);
        postFiles($this->channel, $files(3))->assertSessionHasErrors('files');
        postFiles($this->channel, $files(2))->assertSessionHasNoErrors();

        $this->get(route('channels.show', $this->channel))
            ->assertInertia(fn (Assert $page) => $page->where('attachmentRules.maxFiles', 2));
    });

    test('all files of one Message together stay within what the server accepts in one request', function () {
        // A server taking 1 MB headroom plus 3 MB of files per request.
        app()->instance(UploadLimits::class, new UploadLimits(fileBytes: 100 * 1024 * 1024, requestBytes: 4 * 1024 * 1024));

        postFiles($this->channel, [UploadedFile::fake()->create('a.pdf', 2048), UploadedFile::fake()->create('b.pdf', 1025)])
            ->assertSessionHasErrors(['files' => __('chat.attachments_too_large_total', ['size' => '3 MB'])]);
        postFiles($this->channel, [UploadedFile::fake()->create('a.pdf', 2048), UploadedFile::fake()->create('b.pdf', 1024)])
            ->assertSessionHasNoErrors();

        $this->get(route('channels.show', $this->channel))
            ->assertInertia(fn (Assert $page) => $page->where('attachmentRules.maxTotal', 3 * 1024 * 1024));
    });

    test('attaching needs the Attach Files Permission in the Channel', function () {
        denyInChannel($this->channel, Permission::AttachFiles);

        postFiles($this->channel, [UploadedFile::fake()->create('a.pdf', 1)], 'hi')->assertForbidden();
        $this->post(route('channels.messages.store', $this->channel), ['body' => 'text still works'])->assertSessionHasNoErrors();

        $this->get(route('channels.show', $this->channel))->assertInertia(fn (Assert $page) => $page->where('canAttach', false));
        expect(Attachment::query()->count())->toBe(0);
    });

    test('a file name is kept for display without any path', function () {
        postFiles($this->channel, [UploadedFile::fake()->create('../../etc/passwd.txt', 1)])->assertSessionHasNoErrors();

        $attachment = Attachment::query()->sole();
        expect($attachment->name)->toBe('passwd.txt')
            ->and($attachment->path)->toMatch('/^[0-9a-z]{26}\.txt$/');
    });

    test('a broken storage is reported as a validation error and leaves nothing behind', function () {
        $failing = Mockery::mock(FilesystemAdapter::class);
        $failing->shouldReceive('putFileAs')->andThrow(UnableToWriteFile::atLocation('x', 'bucket gone'));
        $failing->shouldReceive('delete')->andReturnTrue();
        Storage::set(AttachmentStorage::LOCAL, $failing);

        postFiles($this->channel, [UploadedFile::fake()->create('a.pdf', 1)], 'hi')
            ->assertSessionHasErrors(['files' => __('chat.attachment_storage_failed')]);

        expect(Message::query()->count())->toBe(0);
    });
});

describe('images and thumbnails', function () {
    test('an image is recognised by its content and gets a thumbnail from the queue', function () {
        Queue::fake();

        postFiles($this->channel, [png('wide.png', 1600, 800)])->assertSessionHasNoErrors();

        $attachment = Attachment::query()->sole();
        expect($attachment->isImage())->toBeTrue()
            ->and([$attachment->width, $attachment->height])->toBe([1600, 800]);
        Queue::assertPushed(GenerateThumbnail::class, fn (GenerateThumbnail $job) => $job->attachmentId === $attachment->id);
    });

    test('small images and GIFs need no thumbnail', function () {
        Queue::fake();

        postFiles($this->channel, [png('icon.png', 64, 64)])->assertSessionHasNoErrors();

        Queue::assertNotPushed(GenerateThumbnail::class);
    });

    test('a file that only claims to be an image is a download', function () {
        postFiles($this->channel, [UploadedFile::fake()->createWithContent('fake.png', 'not an image')])->assertSessionHasNoErrors();

        expect(Attachment::query()->sole()->isImage())->toBeFalse();
    });

    test('the thumbnail job scales the image down and tells the Channel', function () {
        Queue::fake();
        postFiles($this->channel, [png('wide.png', 1600, 800)]);
        $attachment = Attachment::query()->sole();
        Event::fake([MessageEdited::class]);

        (new GenerateThumbnail($attachment->id))->handle(app(AttachmentStorage::class));

        $attachment->refresh();
        expect($attachment->thumbnail_path)->not->toBeNull();
        $size = getimagesizefromstring(Storage::disk(AttachmentStorage::LOCAL)->get($attachment->thumbnail_path));
        expect([$size[0], $size[1]])->toBe([640, 320]);
        Event::assertDispatched(MessageEdited::class, fn (MessageEdited $event) => $event->broadcastWith()['message']['attachments'][0]['thumbnail_url'] !== null);
    });

    test('a thumbnail written while its Message is deleted is erased too', function () {
        Queue::fake();
        postFiles($this->channel, [png('wide.png', 1600, 800)]);
        $attachment = Attachment::query()->sole();
        $fake = Storage::disk(AttachmentStorage::LOCAL);
        // Deletes the Message just before the thumbnail is written, after decoding.
        $disk = new class($fake->getDriver(), $fake->getAdapter(), $fake->getConfig()) extends FilesystemAdapter
        {
            public ?Closure $beforePut = null;

            public function put($path, $contents, $options = []): string|bool
            {
                if ($this->beforePut !== null) {
                    ($this->beforePut)();
                }

                return parent::put($path, $contents, $options);
            }
        };
        $disk->beforePut = fn () => $attachment->message->delete();
        Storage::set(AttachmentStorage::LOCAL, $disk);

        (new GenerateThumbnail($attachment->id))->handle(app(AttachmentStorage::class));

        expect(Attachment::query()->count())->toBe(0)
            ->and($fake->allFiles())->toBe([]);
    });

    test('deleting an Attachment loaded before its thumbnail was saved erases the thumbnail too', function () {
        Queue::fake();
        postFiles($this->channel, [png('wide.png', 1600, 800)]);
        $stale = Attachment::query()->sole();

        (new GenerateThumbnail($stale->id))->handle(app(AttachmentStorage::class));
        expect($stale->thumbnail_path)->toBeNull();
        $stale->delete();

        expect(Storage::disk(AttachmentStorage::LOCAL)->allFiles())->toBe([]);
    });

    test('the thumbnail job ends quietly when the Message is gone', function () {
        (new GenerateThumbnail(999))->handle(app(AttachmentStorage::class));

        expect(Attachment::query()->count())->toBe(0);
    });
});

describe('serving', function () {
    beforeEach(function () {
        Queue::fake();
        postFiles($this->channel, [UploadedFile::fake()->createWithContent('notes.txt', 'secret notes'), png('photo.png', 20, 10)]);
        [$this->file, $this->image] = Attachment::query()->orderBy('id')->get()->all();
    });

    test('a signed URL serves the file to a Member who can see the Message', function () {
        $response = $this->get(Attachments::url($this->file))->assertOk();

        expect($response->streamedContent())->toBe('secret notes')
            ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment')
            ->and($response->headers->get('Content-Type'))->toBe('application/octet-stream')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    });

    test('safe images are shown inline with their type', function () {
        $response = $this->get(Attachments::url($this->image))->assertOk();

        expect($response->headers->get('Content-Disposition'))->toStartWith('inline')
            ->and($response->headers->get('Content-Type'))->toBe('image/png');
    });

    test('the signed URL works through any host the Instance is reached by', function () {
        $this->get('http://chat.example.org'.Attachments::url($this->file))->assertOk();
    });

    test('an unsigned, tampered or expired URL is refused', function () {
        $this->get(route('attachments.show', $this->file))->assertForbidden();
        $this->get(Attachments::url($this->file).'0')->assertForbidden();

        $url = Attachments::url($this->file);
        $this->travel(31)->minutes();
        $this->get($url)->assertForbidden();
    });

    test('a signed URL is refused to a Member who can\'t see the Message', function () {
        $url = Attachments::url($this->file);
        denyInChannel($this->channel, Permission::ViewChannel);

        $this->get($url)->assertNotFound();
    });

    test('a signed URL is refused to guests', function () {
        $url = Attachments::url($this->file);
        auth()->logout();

        $this->get($url)->assertRedirect(route('login'));
    });

    test('fresh URLs are handed out only to those who can see the Message', function () {
        $message = $this->file->message;

        $this->getJson(route('channels.messages.attachments.index', [$this->channel, $message]))
            ->assertOk()
            ->assertJsonCount(2, 'attachments')
            ->assertJsonPath('attachments.0.name', 'notes.txt');

        denyInChannel($this->channel, Permission::ViewChannel);
        $this->getJson(route('channels.messages.attachments.index', [$this->channel, $message]))->assertNotFound();
    });
});

describe('erasure', function () {
    test('deleting the Message erases its files', function () {
        postFiles($this->channel, [UploadedFile::fake()->create('a.pdf', 1)], 'x');
        $attachment = Attachment::query()->sole();

        $this->deleteJson(route('channels.messages.destroy', [$this->channel, $attachment->message]))->assertOk();

        expect(Attachment::query()->count())->toBe(0);
        Storage::disk(AttachmentStorage::LOCAL)->assertMissing($attachment->path);
    });

    test('deleting the Channel erases the files of all its Messages', function () {
        postFiles($this->channel, [UploadedFile::fake()->create('a.pdf', 1)], 'x');
        $attachment = Attachment::query()->sole();
        $this->actingAs(owner());

        $this->delete(route('channels.destroy', $this->channel))->assertRedirect();

        expect(Attachment::query()->count())->toBe(0);
        Storage::disk(AttachmentStorage::LOCAL)->assertMissing($attachment->path);
    });
});

describe('storage Setting', function () {
    test('S3 storage applies the S3 Settings to the disk at runtime', function () {
        app(Settings::class)->setMany([
            'attachment_storage' => 's3',
            's3_bucket' => 'chat-files',
            's3_region' => 'eu-central-1',
            's3_endpoint' => 'https://minio.example.com',
            's3_path_style' => true,
            's3_key' => 'AKIA',
            's3_secret' => 'shh',
        ]);

        app(AttachmentStorage::class)->apply(app('filesystem'));

        expect(config('filesystems.disks.attachments_s3'))->toMatchArray([
            'bucket' => 'chat-files',
            'region' => 'eu-central-1',
            'endpoint' => 'https://minio.example.com',
            'use_path_style_endpoint' => true,
            'key' => 'AKIA',
            'secret' => 'shh',
        ])->and(app(AttachmentStorage::class)->uploadDisk())->toBe(AttachmentStorage::S3);
    });

    test('new uploads go to S3 while earlier ones stay served from the volume', function () {
        postFiles($this->channel, [UploadedFile::fake()->createWithContent('old.txt', 'old')]);
        app(Settings::class)->setMany(['attachment_storage' => 's3', 's3_bucket' => 'b', 's3_key' => 'k', 's3_secret' => 's']);
        // The runtime override would replace the fake; keep it for the test.
        Storage::fake(AttachmentStorage::S3);

        postFiles($this->channel, [UploadedFile::fake()->createWithContent('new.txt', 'new')]);

        [$old, $new] = Attachment::query()->orderBy('id')->get()->all();
        expect($old->disk)->toBe(AttachmentStorage::LOCAL)->and($new->disk)->toBe(AttachmentStorage::S3);
        Storage::disk(AttachmentStorage::S3)->assertExists($new->path);
        expect($this->get(Attachments::url($old))->streamedContent())->toBe('old')
            ->and($this->get(Attachments::url($new))->streamedContent())->toBe('new');
    });

    test('a changed S3 Setting reaches a long-running worker before its next job', function () {
        app(Settings::class)->setMany(['attachment_storage' => 's3', 's3_bucket' => 'first', 's3_key' => 'k', 's3_secret' => 's']);
        app(AttachmentStorage::class)->apply(app('filesystem'));
        app(Settings::class)->set(Setting::S3Bucket, 'second');

        // Any job, run by the (sync) queue in tests.
        dispatch(fn () => null);

        expect(config('filesystems.disks.attachments_s3.bucket'))->toBe('second');
    });

    test('S3 storage can\'t be chosen without bucket and credentials', function () {
        expect(fn () => app(Settings::class)->set(Setting::AttachmentStorage, 's3'))
            ->toThrow(ValidationException::class);
    });
});
