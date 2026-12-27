<?php

use App\Attachments\AttachmentStorage;
use App\Members\Avatars;
use App\Models\Channel;
use App\Models\Member;
use App\Models\Message;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake(AttachmentStorage::LOCAL);
    Storage::fake(AttachmentStorage::S3);
    $this->member = Member::factory()->create(['display_name' => 'Ada']);
    $this->actingAs($this->member);
});

/**
 * A real image of the given size and format, so the avatar has something to decode.
 */
function image(string $name, int $width, int $height): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 120, 200));
    ob_start();
    str_ends_with($name, '.jpg') ? imagejpeg($image) : imagepng($image);

    return UploadedFile::fake()->createWithContent($name, (string) ob_get_clean());
}

function avatarFile(Member $member): string
{
    return (string) Storage::disk((string) $member->avatar_disk)->get((string) $member->avatar_path);
}

test('an uploaded avatar is cropped to a square, scaled down and stored as WebP', function () {
    $this->post(route('avatar.update'), ['avatar' => image('me.jpg', 1200, 800)])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $member = $this->member->fresh();
    $size = getimagesizefromstring(avatarFile($member));
    expect($member->avatar_disk)->toBe(AttachmentStorage::LOCAL)
        ->and([$size[0], $size[1], $size['mime']])->toBe([Avatars::SIZE, Avatars::SIZE, 'image/webp'])
        ->and($member->avatar)->toStartWith('/avatars/'.$member->id.'/');
});

test('a small avatar keeps its size', function () {
    $this->post(route('avatar.update'), ['avatar' => image('tiny.png', 40, 60)])->assertSessionHasNoErrors();

    $size = getimagesizefromstring(avatarFile($this->member->fresh()));
    expect([$size[0], $size[1]])->toBe([40, 40]);
});

test('replacing the avatar deletes the old file and changes its URL', function () {
    $this->post(route('avatar.update'), ['avatar' => image('one.png', 300, 300)]);
    $first = $this->member->fresh();

    $this->post(route('avatar.update'), ['avatar' => image('two.png', 300, 300)]);
    $second = $this->member->fresh();

    expect($second->avatar)->not->toBe($first->avatar);
    Storage::disk(AttachmentStorage::LOCAL)->assertMissing($first->avatar_path);
    Storage::disk(AttachmentStorage::LOCAL)->assertExists($second->avatar_path);
});

test('removing the avatar deletes the file', function () {
    $this->post(route('avatar.update'), ['avatar' => image('one.png', 300, 300)]);
    $path = $this->member->fresh()->avatar_path;

    $this->delete(route('avatar.destroy'))->assertRedirect(route('profile.edit'));

    expect($this->member->fresh()->avatar)->toBeNull();
    Storage::disk(AttachmentStorage::LOCAL)->assertMissing($path);
});

test('only raster images up to the default 5 MB are accepted', function (UploadedFile $file) {
    $this->post(route('avatar.update'), ['avatar' => $file])->assertSessionHasErrors('avatar');

    expect($this->member->fresh()->avatar)->toBeNull();
})->with([
    'SVG' => fn () => UploadedFile::fake()->createWithContent('me.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'PDF' => fn () => UploadedFile::fake()->create('me.pdf', 10, 'application/pdf'),
    'too large' => fn () => UploadedFile::fake()->image('me.png')->size(5 * 1024 + 1),
    'not decodable' => fn () => UploadedFile::fake()->createWithContent('me.png', "\x89PNG\r\n\x1a\nbroken"),
]);

test('the maximum upload size follows the Setting', function () {
    $file = fn () => UploadedFile::fake()->image('me.png', 300, 300)->size(2 * 1024 + 1);

    app(Settings::class)->set(Setting::AvatarMaxSize, 2);
    $this->post(route('avatar.update'), ['avatar' => $file()])->assertSessionHasErrors('avatar');

    app(Settings::class)->set(Setting::AvatarMaxSize, 3);
    $this->post(route('avatar.update'), ['avatar' => $file()])->assertSessionHasNoErrors();
    expect($this->member->fresh()->avatar)->not->toBeNull();
});

test('the profile page names the maximum upload size', function () {
    app(Settings::class)->set(Setting::AvatarMaxSize, 8);

    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('avatarMaxSize', 8));
});

test('the avatar goes to the storage the Setting selects', function () {
    app(Settings::class)->setMany(['attachment_storage' => 's3', 's3_bucket' => 'b', 's3_key' => 'k', 's3_secret' => 's']);
    // The runtime override would replace the fake; keep it for the test.
    Storage::fake(AttachmentStorage::S3);

    $this->post(route('avatar.update'), ['avatar' => image('me.png', 300, 300)])->assertSessionHasNoErrors();

    $member = $this->member->fresh();
    expect($member->avatar_disk)->toBe(AttachmentStorage::S3);
    Storage::disk(AttachmentStorage::S3)->assertExists($member->avatar_path);
});

test('signed-in Members see avatars; guests and old URLs don\'t', function () {
    $this->post(route('avatar.update'), ['avatar' => image('me.png', 300, 300)]);
    $url = $this->member->fresh()->avatar;

    $this->actingAs(Member::factory()->create());
    $response = $this->get($url)->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('image/webp')
        ->and($response->headers->get('Cache-Control'))->toContain('immutable');

    $this->get(preg_replace('#/[^/]+$#', '/0000000000000000', $url))->assertNotFound();

    auth()->logout();
    $this->get($url)->assertRedirect(route('login'));
});

test('Messages show the author\'s current Display Name and avatar', function () {
    $channel = Channel::factory()->create();
    Message::factory()->for($channel)->for($this->member, 'author')->create();
    $this->post(route('avatar.update'), ['avatar' => image('me.png', 300, 300)]);
    $this->patch(route('profile.update'), ['username' => 'ada_l', 'display_name' => 'Ada Lovelace', 'email' => $this->member->email]);

    $member = $this->member->fresh();
    $this->get(route('channels.show', $channel))
        ->assertInertia(fn (Assert $page) => $page
            ->where('messages.data.0.author.display_name', 'Ada Lovelace')
            ->where('messages.data.0.author.username', 'ada_l')
            ->where('messages.data.0.author.avatar', $member->avatar)
            ->where('auth.member.avatar', $member->avatar)
            ->missing('auth.member.avatar_path'));
});

test('deleting the account erases the avatar', function () {
    $this->post(route('avatar.update'), ['avatar' => image('me.png', 300, 300)]);
    $path = $this->member->fresh()->avatar_path;

    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

    Storage::disk(AttachmentStorage::LOCAL)->assertMissing($path);
});
