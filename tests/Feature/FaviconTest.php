<?php

use App\Settings\AppIcons;
use App\Settings\Branding;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(Branding::LOGO_DISK);
});

function uploadLogo(): void
{
    $image = UploadedFile::fake()->image('logo.png', 300, 100);
    Storage::disk(Branding::LOGO_DISK)->put('branding/logo.png', (string) file_get_contents($image->getPathname()));
    app(Settings::class)->set(Setting::Logo, 'branding/logo.png');
}

test('without a logo, pages use the built-in favicon', function () {
    $this->actingAs(owner())->get(route('home'))
        ->assertSee('<link rel="icon" href="/favicon.ico" sizes="any">', escape: false)
        ->assertSee('<link rel="icon" href="/favicon.svg" type="image/svg+xml">', escape: false);
});

test('the built-in favicon is the speech bubble, not the Laravel logo', function () {
    expect(file_get_contents(public_path('favicon.svg')))->not->toContain('#FF2D20')
        ->and(file_get_contents(public_path('favicon.ico')))->toStartWith("\x00\x00\x01\x00")
        ->and(file_exists(public_path('apple-touch-icon.png')))->toBeFalse();
});

test('with a logo, pages use an icon made from it as the favicon', function () {
    $owner = owner();
    uploadLogo();
    $favicon = app(AppIcons::class)->faviconUrl();

    expect($favicon)->not->toBeNull();

    $this->actingAs($owner)->get(route('home'))
        ->assertSee('<link rel="icon" href="'.e($favicon).'" type="image/png">', escape: false)
        ->assertDontSee('/favicon.svg', escape: false);

    $this->get($favicon)->assertOk()->assertHeader('Content-Type', 'image/png');
});
