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

test('the Admin Panel uses the same favicon as the chat', function () {
    $owner = owner();

    $this->actingAs($owner)->get('/admin')->assertOk()
        ->assertSee('<link rel="icon" href="/favicon.svg" />', escape: false);

    $image = UploadedFile::fake()->image('logo.png', 300, 100);
    Storage::disk(Branding::LOGO_DISK)->put('branding/logo.png', (string) file_get_contents($image->getPathname()));
    app(Settings::class)->set(Setting::Logo, 'branding/logo.png');

    $this->actingAs($owner)->get('/admin')->assertOk()
        ->assertSee('<link rel="icon" href="'.e(app(AppIcons::class)->faviconUrl()).'" />', escape: false);
});
