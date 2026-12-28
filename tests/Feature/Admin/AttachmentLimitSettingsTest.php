<?php

use App\Attachments\UploadLimits;
use App\Filament\Pages\Settings as SettingsPage;
use App\Settings\Setting;
use App\Settings\Settings;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(owner());
    // A server taking 50 MB per file and 64 MB per request: 63 MB of files after the headroom.
    app()->instance(UploadLimits::class, new UploadLimits(fileBytes: 50 * 1024 * 1024, requestBytes: 64 * 1024 * 1024));
});

test('the attachment fields name what this server accepts', function () {
    Livewire::test(SettingsPage::class)
        ->assertSee(__('admin.settings.attachment_max_size_help', ['max' => 50]))
        ->assertSee(__('admin.settings.attachment_max_files_help', ['total' => 63]));
});

test('a file size above the server\'s per-file limit is refused', function () {
    Livewire::test(SettingsPage::class)
        ->fillForm(['attachment_max_size' => 51, 'attachment_max_files' => 1])
        ->call('save')
        ->assertHasFormErrors(['attachment_max_size' => __('admin.settings.attachment_max_size_over_server', ['max' => 50])]);

    expect(app(Settings::class)->int(Setting::AttachmentMaxSize))->toBe(10);
});

test('a size and count whose files together exceed one request are refused, and one that fits is saved', function () {
    Livewire::test(SettingsPage::class)
        ->fillForm(['attachment_max_size' => 10, 'attachment_max_files' => 7])
        ->call('save')
        ->assertHasFormErrors(['attachment_max_files' => __('admin.settings.attachment_total_over_server', ['count' => 7, 'size' => 10, 'total' => 63])]);

    Livewire::test(SettingsPage::class)
        ->fillForm(['attachment_max_size' => 10, 'attachment_max_files' => 6])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->int(Setting::AttachmentMaxFiles))->toBe(6);
});

test('PHP\'s size shorthand is read in bytes, and zero means no limit', function () {
    expect(UploadLimits::bytes('256M'))->toBe(256 * 1024 * 1024)
        ->and(UploadLimits::bytes('1G'))->toBe(1024 ** 3)
        ->and(UploadLimits::bytes('512k'))->toBe(512 * 1024)
        ->and(UploadLimits::bytes('1000'))->toBe(1000)
        ->and(UploadLimits::bytes('0'))->toBe(PHP_INT_MAX)
        ->and(UploadLimits::bytes(false))->toBe(PHP_INT_MAX);
});
