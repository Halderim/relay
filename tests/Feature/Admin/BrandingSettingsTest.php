<?php

use App\Filament\Pages\Settings;
use App\Settings\Branding;
use App\Settings\Setting;
use App\Settings\Settings as InstanceSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake(Branding::LOGO_DISK);
    $this->actingAs(owner());
});

test('without branding the built-in look is used', function () {
    Livewire::test(Settings::class)->assertFormSet(['logo' => null, 'accent_color' => null, 'default_language' => 'en']);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('branding', ['logoUrl' => null, 'accentColor' => null]));
});

test('the accent colour reaches the chat client, its theme and the Admin Panel', function () {
    Livewire::test(Settings::class)
        ->fillForm(['accent_color' => '#0E7490'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(InstanceSettings::class)->get(Setting::AccentColor))->toBe('#0E7490');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('branding.accentColor', '#0e7490'))
        ->assertSee('--primary: #0e7490; --primary-foreground: #ffffff;', escape: false);
    // Filament turns it into its primary palette.
    $this->get('/admin')->assertOk()->assertSee('--primary-500', escape: false);
});

test('the accent colour must be a hex colour', function (string $colour) {
    Livewire::test(Settings::class)
        ->fillForm(['accent_color' => $colour])
        ->call('save')
        ->assertHasFormErrors(['accent_color']);
})->with(['a name' => 'red', 'short form' => '#0e7', 'with CSS' => '#0e7490; color: red']);

test('text on the accent colour is black or white, whichever reads better', function () {
    $branding = app(Branding::class);

    expect($branding->readableTextOn('#0e7490'))->toBe('#ffffff')
        ->and($branding->readableTextOn('#fde047'))->toBe('#000000')
        ->and($branding->readableTextOn('#000000'))->toBe('#ffffff');
});

test('an uploaded logo is served to guests and shown on the login page', function () {
    Livewire::test(Settings::class)
        ->fillForm(['logo' => UploadedFile::fake()->image('logo.png', 200, 80)])
        ->call('save')
        ->assertHasNoFormErrors();

    $path = app(Branding::class)->logoPath();
    expect($path)->toStartWith('branding/');
    Storage::disk(Branding::LOGO_DISK)->assertExists($path);

    $url = app(Branding::class)->logoUrl();
    auth()->logout();

    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('branding.logoUrl', $url));
    $this->get($url)->assertOk()->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
});

test('replacing or removing the logo erases the old file', function () {
    Storage::disk(Branding::LOGO_DISK)->put('branding/old.png', 'old');
    app(InstanceSettings::class)->set(Setting::Logo, 'branding/old.png');

    Livewire::test(Settings::class)
        // The stored logo is removed in the field and a new one uploaded in its place.
        ->set('data.logo', [])
        ->set('data.logo.new', UploadedFile::fake()->image('new.png'))
        ->call('save')
        ->assertHasNoFormErrors();
    $new = app(Branding::class)->logoPath();

    expect($new)->not->toBe('branding/old.png');
    Storage::disk(Branding::LOGO_DISK)->assertMissing('branding/old.png');
    Storage::disk(Branding::LOGO_DISK)->assertExists($new);

    Livewire::test(Settings::class)
        ->fillForm(['logo' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Branding::class)->logoPath())->toBeNull();
    Storage::disk(Branding::LOGO_DISK)->assertMissing($new);
    $this->get(route('branding.logo'))->assertNotFound();
});

test('the logo must be a small raster image', function () {
    Livewire::test(Settings::class)
        ->fillForm(['logo' => UploadedFile::fake()->create('logo.svg', 4, 'image/svg+xml')])
        ->call('save')
        ->assertHasFormErrors(['logo']);

    Livewire::test(Settings::class)
        ->fillForm(['logo' => UploadedFile::fake()->image('huge.png')->size(2048)])
        ->call('save')
        ->assertHasFormErrors(['logo']);
});

test('the default language is English or German', function () {
    Livewire::test(Settings::class)
        ->fillForm(['default_language' => 'de'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(InstanceSettings::class)->get(Setting::DefaultLanguage))->toBe('de');

    Livewire::test(Settings::class)
        ->fillForm(['default_language' => 'fr'])
        ->call('save')
        ->assertHasFormErrors(['default_language']);
});
