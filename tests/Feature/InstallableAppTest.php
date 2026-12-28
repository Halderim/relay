<?php

use App\Settings\AppIcons;
use App\Settings\Branding;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(Branding::LOGO_DISK);
});

test('the manifest makes the app installable with the Instance name and built-in icons', function () {
    owner();
    app(Settings::class)->set(Setting::InstanceName, 'Book Club and Friends');

    $manifest = $this->get('/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->json();

    expect($manifest)->toMatchArray([
        'name' => 'Book Club and Friends',
        'short_name' => 'Book Club an',
        'start_url' => '/dashboard',
        'display' => 'standalone',
        'theme_color' => '#171717',
        'lang' => 'en',
    ]);
    expect(collect($manifest['icons'])->pluck('sizes')->all())->toContain('192x192', '512x512');

    foreach ($manifest['icons'] as $icon) {
        expect(File::exists(public_path(ltrim($icon['src'], '/'))))->toBeTrue($icon['src']);
    }
});

test('with a logo and an accent colour, the manifest uses them', function () {
    owner();
    $image = UploadedFile::fake()->image('logo.png', 300, 100);
    Storage::disk(Branding::LOGO_DISK)->put('branding/logo.png', (string) file_get_contents($image->getPathname()));
    app(Settings::class)->setMany([Setting::Logo->value => 'branding/logo.png', Setting::AccentColor->value => '#0e7490']);

    $manifest = $this->get('/manifest.webmanifest')->json();

    expect($manifest['theme_color'])->toBe('#0e7490')
        ->and($manifest['icons'])->toHaveCount(2);

    // Square PNGs, made from the logo on first request.
    foreach ($manifest['icons'] as $icon) {
        $response = $this->get($icon['src'])->assertOk()->assertHeader('Content-Type', 'image/png');
        [$width, $height] = getimagesizefromstring($response->streamedContent());
        expect("{$width}x{$height}")->toBe($icon['sizes']);
    }

    $this->actingAs(owner())->get(route('dashboard'))->assertSee('href="'.app(AppIcons::class)->appleTouchIconUrl().'"', escape: false);
});

test('a new logo drops the icons made from the old one', function () {
    owner();
    Storage::disk(Branding::LOGO_DISK)->put('branding/icons/old-192.png', 'old');

    app(AppIcons::class)->forget();

    Storage::disk(Branding::LOGO_DISK)->assertMissing('branding/icons/old-192.png');
});

test('icons need a logo and a known size', function () {
    owner();

    $this->get(route('branding.icon', ['size' => 192]))->assertNotFound();

    $image = UploadedFile::fake()->image('l.png');
    Storage::disk(Branding::LOGO_DISK)->put('branding/logo.png', (string) file_get_contents($image->getPathname()));
    app(Settings::class)->set(Setting::Logo, 'branding/logo.png');

    $this->get(route('branding.icon', ['size' => 1000]))->assertNotFound();
});

test('every page links the manifest and fits a phone screen', function () {
    $this->actingAs(owner())->get(route('dashboard'))
        ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', escape: false)
        ->assertSee('<meta name="theme-color" content="#171717">', escape: false)
        ->assertSee('viewport-fit=cover', escape: false);
});

test('there is no service worker and no offline caching', function () {
    $client = collect(File::allFiles(resource_path('js')))
        ->map(fn (SplFileInfo $file): string => File::get($file->getPathname()))
        ->implode("\n");

    expect($client)->not->toContain('serviceWorker')
        ->and(File::glob(public_path('*sw*.js')))->toBe([])
        ->and(File::exists(public_path('service-worker.js')))->toBeFalse();
});
