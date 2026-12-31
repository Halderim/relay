<?php

use App\Access\Permission;
use App\Attachments\AttachmentStorage;
use App\Emoji\CustomEmojis;
use App\Emoji\EmojiImage;
use App\Emoji\InvalidEmojiImage;
use App\Filament\Pages\Settings as SettingsPage;
use App\Filament\Resources\CustomEmojis\CustomEmojiResource;
use App\Filament\Resources\CustomEmojis\Pages\ListCustomEmojis;
use App\Models\CustomEmoji;
use App\Models\Member;
use App\Models\Reaction;
use App\Models\Role;
use App\Settings\Settings;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake(AttachmentStorage::LOCAL);
    Storage::fake(AttachmentStorage::S3);
    $this->actingAs(owner());
});

function emojiFixture(string $fixture, ?string $name = null): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name ?? $fixture, (string) file_get_contents(base_path("tests/Fixtures/emoji/{$fixture}")));
}

function emojiPng(string $name, int $width = 64, int $height = 64): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 60, 30));
    ob_start();
    imagepng($image);

    return UploadedFile::fake()->createWithContent($name, (string) ob_get_clean());
}

/**
 * Add one through the same module as the page.
 */
function customEmoji(string $name, ?UploadedFile $file = null): CustomEmoji
{
    app(CustomEmojis::class)->add(['a' => ['name' => $name, 'file' => $file ?? emojiPng("{$name}.png")]]);

    return CustomEmoji::query()->where('name', $name)->sole();
}

/**
 * Choose files in the upload dialog and go on to their names.
 *
 * @param  array<int, UploadedFile>  $files
 */
function chooseEmojiFiles(array $files): Testable
{
    return Livewire::test(ListCustomEmojis::class)
        ->mountAction('upload')
        ->fillForm(['files' => $files])
        ->goToNextWizardStep();
}

/**
 * @return array<int, string> the row keys, in the order of the files
 */
function emojiRows(Testable $page): array
{
    return array_keys($page->get('mountedActions.0.data.emojis'));
}

test('several files are uploaded at once, with names suggested from the file names', function () {
    $page = chooseEmojiFiles([emojiPng('Party Parrot!.png'), emojiPng('Größe-2.PNG'), emojiFixture('animated.gif')]);
    $rows = emojiRows($page);

    expect(array_column($page->get('mountedActions.0.data.emojis'), 'name'))->toBe(['party_parrot', 'grosse_2', 'animated']);

    $page->set("mountedActions.0.data.emojis.{$rows[2]}.name", 'Spinning')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    // Capitals are lowercased.
    expect(CustomEmoji::query()->orderBy('id')->pluck('name')->all())->toBe(['party_parrot', 'grosse_2', 'spinning']);
});

// The browser gives each file a random key, unlike a list of files in a test.
test('files with the keys of a browser are matched with their names', function () {
    $page = Livewire::test(ListCustomEmojis::class)
        ->mountAction('upload')
        ->set('mountedActions.0.data.files.a3bccec9-a2e0-4e30-b293-34eb0bd740b3', emojiPng('First.png', 40, 20))
        ->set('mountedActions.0.data.files.7fe98b9c-ba53-418a-b9a9-8b12d33c9a58', emojiPng('Second.png', 20, 40))
        ->goToNextWizardStep();

    $page->callMountedAction()->assertHasNoFormErrors();

    expect(CustomEmoji::query()->orderBy('id')->pluck('width', 'name')->all())->toBe(['first' => 40, 'second' => 20]);
});

test('one bad name saves nothing and is shown in its row', function (string $name) {
    customEmoji('taken');
    $page = chooseEmojiFiles([emojiPng('good.png'), emojiPng('bad.png')]);
    [, $bad] = emojiRows($page);

    $page->set("mountedActions.0.data.emojis.{$bad}.name", $name)
        ->callMountedAction()
        ->assertHasFormErrors(["emojis.{$bad}.name"]);

    expect(CustomEmoji::query()->pluck('name')->all())->toBe(['taken'])
        ->and(Storage::disk(AttachmentStorage::LOCAL)->allFiles())->toHaveCount(1);
})->with(['taken' => 'taken', 'taken in capitals' => 'TAKEN', 'repeated' => 'good', 'too short' => 'a', 'a hyphen' => 'a-b', 'an umlaut' => 'grün', 'empty' => '']);

test('files that can\'t be used are refused before the names', function (UploadedFile $file) {
    chooseEmojiFiles([emojiPng('good.png'), $file])->assertHasFormErrors(['files']);

    expect(CustomEmoji::query()->count())->toBe(0);
})->with([
    'an SVG' => fn () => UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
    'an SVG called PNG' => fn () => UploadedFile::fake()->createWithContent('a.png', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
    'a JPEG' => fn () => UploadedFile::fake()->image('a.jpg'),
    'a cut off PNG' => fn () => UploadedFile::fake()->createWithContent('a.png', substr((string) emojiPng('b.png')->get(), 0, 40)),
    'a large animation' => fn () => emojiFixture('animated-600x300.gif'),
]);

test('the file size Setting applies', function () {
    app(Settings::class)->setMany(['custom_emoji_max_size' => 16]);

    chooseEmojiFiles([UploadedFile::fake()->createWithContent('a.png', emojiPng('a.png')->get().str_repeat('x', 17 * 1024))])
        ->assertHasFormErrors(['files']);
});

test('the number per Instance is a Setting, also when one upload would exceed it', function () {
    app(Settings::class)->setMany(['custom_emoji_max_count' => 2]);
    customEmoji('first');

    $page = chooseEmojiFiles([emojiPng('second.png'), emojiPng('third.png')]);
    [, $third] = emojiRows($page);
    $page->callMountedAction()->assertHasFormErrors(["emojis.{$third}.name"]);
    expect(CustomEmoji::query()->count())->toBe(1);

    // Lowering it deletes nothing.
    app(Settings::class)->setMany(['custom_emoji_max_count' => 1]);
    expect(CustomEmoji::query()->count())->toBe(1);
});

test('both limits are changed on the Settings page', function () {
    Livewire::test(SettingsPage::class)
        ->assertFormSet(['custom_emoji_max_size' => 512, 'custom_emoji_max_count' => 200])
        ->fillForm(['custom_emoji_max_size' => 0, 'custom_emoji_max_count' => 0])
        ->call('save')
        ->assertHasFormErrors(['custom_emoji_max_size', 'custom_emoji_max_count'])
        ->fillForm(['custom_emoji_max_size' => 256, 'custom_emoji_max_count' => 50])
        ->call('save')
        ->assertHasNoFormErrors();
});

test('a still image is scaled down to WebP with its proportions kept', function () {
    $wide = customEmoji('wide', emojiPng('a.png', 600, 300));
    $small = customEmoji('small', emojiPng('b.png', 20, 30));

    expect([$wide->width, $wide->height, $wide->mime, $wide->still_path])->toBe([EmojiImage::SIZE, 64, 'image/webp', null])
        ->and([$small->width, $small->height])->toBe([20, 30])
        ->and($wide->stillUrl())->toBe($wide->url());
});

test('an animated image is kept as uploaded, with its first frame beside it', function (string $fixture, string $mime) {
    $file = emojiFixture($fixture);
    $emoji = customEmoji('moving', $file);

    $this->get($emoji->url())->assertOk()->assertHeader('Content-Type', $mime)
        ->assertStreamedContent((string) $file->get());

    $still = $this->get($emoji->stillUrl())->assertOk()->assertHeader('Content-Type', 'image/webp')->streamedContent();
    $image = imagecreatefromstring($still);
    $centre = imagecolorsforindex($image, imagecolorat($image, 24, 28));
    $corner = imagecolorsforindex($image, imagecolorat($image, 90, 60));

    // The fixtures show a disc on a transparent ground; it is red in the first frame only.
    expect([imagesx($image), imagesy($image)])->toBe([96, 64])
        ->and($centre['red'])->toBeGreaterThan(230)
        ->and($centre['green'])->toBeLessThan(70)
        ->and($centre['alpha'])->toBeLessThan(10)
        ->and($corner['alpha'])->toBe(127);
})->with([
    'GIF' => ['animated.gif', 'image/gif'],
    'PNG' => ['animated.png', 'image/png'],
    'lossy WebP' => ['animated-lossy.webp', 'image/webp'],
    'lossless WebP' => ['animated-lossless.webp', 'image/webp'],
]);

test('a GIF with one frame counts as still', function () {
    expect(customEmoji('still', emojiFixture('still.gif'))->still_path)->toBeNull();
});

test('damaged animations are refused, not run into', function (string $fixture) {
    $contents = (string) emojiFixture($fixture)->get();

    foreach (range(1, strlen($contents), 97) as $length) {
        try {
            EmojiImage::fromUpload(substr($contents, 0, $length));
        } catch (InvalidEmojiImage) {
            // Refused, which is fine; anything else fails the test.
        }
    }
})->with(['animated.gif', 'animated.png', 'animated-lossy.webp', 'animated-lossless.webp'])->throwsNoExceptions();

test('images are for signed-in Members and cached by their browser only', function () {
    $emoji = customEmoji('wave');

    $this->actingAs(Member::factory()->create());
    $response = $this->get($emoji->url())->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Cache-Control'))->toContain('private')->toContain('immutable');
    $this->get(route('emojis.show', [$emoji, 'other']))->assertNotFound();
    $this->get(route('emojis.still', [$emoji, $emoji->version()]))->assertNotFound();

    $this->actingAs(Member::factory()->create()->forceFill(['banned_at' => now()]));
    $this->get($emoji->url())->assertRedirect();

    auth()->logout();
    $this->get($emoji->url())->assertRedirect(route('login'));
});

test('one uploaded before the storage changed is still served', function () {
    $emoji = customEmoji('local');
    app(Settings::class)->setMany(['attachment_storage' => 's3', 's3_bucket' => 'b', 's3_key' => 'k', 's3_secret' => 's']);
    // Applying the Settings rebuilds the disk, so fake it again.
    Storage::fake(AttachmentStorage::S3);
    $new = customEmoji('remote');

    expect([$emoji->disk, $new->disk])->toBe([AttachmentStorage::LOCAL, AttachmentStorage::S3]);
    $this->get($emoji->url())->assertOk();
    $this->get($new->url())->assertOk();
});

test('deleting one removes its files and frees its name', function () {
    $emoji = customEmoji('gone', emojiFixture('animated.gif'));
    expect(Storage::disk(AttachmentStorage::LOCAL)->allFiles())->toHaveCount(2);

    Livewire::test(ListCustomEmojis::class)
        ->assertCanSeeTableRecords([$emoji])
        ->callAction(TestAction::make(DeleteAction::class)->table($emoji))
        ->assertHasNoErrors();

    expect(CustomEmoji::query()->count())->toBe(0)
        ->and(Storage::disk(AttachmentStorage::LOCAL)->allFiles())->toBe([]);
    customEmoji('gone');
});

test('the confirmation says how many Reactions go with it', function (int $count, string $text) {
    $emoji = customEmoji('wave');
    Reaction::factory()->count($count)->create(['emoji' => ':wave:']);
    Reaction::factory()->create(['emoji' => '👋']);

    $page = Livewire::test(ListCustomEmojis::class)->mountAction(TestAction::make(DeleteAction::class)->table($emoji));

    expect($page->instance()->getMountedAction()?->getModalDescription())->toContain($text);
})->with([[0, 'No Reactions use it'], [1, '1 Reaction is deleted'], [3, '3 Reactions are deleted']]);

test('the list is searchable by name', function () {
    $cat = customEmoji('cat');
    $dog = customEmoji('dog');

    Livewire::test(ListCustomEmojis::class)
        ->searchTable('cat')
        ->assertCanSeeTableRecords([$cat])
        ->assertCanNotSeeTableRecords([$dog]);
});

test('every Administrator may open the page, other Members may not', function () {
    app(Settings::class)->setMany(['require_admin_two_factor' => false]);

    $this->actingAs(memberWith(Role::factory()->create(['permissions' => [Permission::AccessAdminPanel]])));
    $this->get(CustomEmojiResource::getUrl())->assertOk();

    $this->actingAs(Member::factory()->create());
    $this->get(CustomEmojiResource::getUrl())->assertForbidden();
});
