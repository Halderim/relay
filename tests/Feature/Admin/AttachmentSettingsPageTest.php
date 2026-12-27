<?php

use App\Attachments\AttachmentStorage;
use App\Filament\Pages\Settings as SettingsPage;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(owner());
});

test('the maximum size, files per Message and allowed types are saved, the types normalised', function () {
    Livewire::test(SettingsPage::class)
        ->fillForm(['attachment_max_size' => 25, 'attachment_max_files' => 4, 'attachment_types' => ['.PDF', 'png', 'pdf']])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(Settings::class);
    expect($settings->int(Setting::AttachmentMaxSize))->toBe(25)
        ->and($settings->int(Setting::AttachmentMaxFiles))->toBe(4)
        ->and($settings->attachmentTypes())->toBe(['pdf', 'png']);
});

test('the maximum size and files per Message stay within what the server accepts', function () {
    Livewire::test(SettingsPage::class)
        ->fillForm(['attachment_max_size' => 101, 'attachment_max_files' => 21])
        ->call('save')
        ->assertHasFormErrors(['attachment_max_size', 'attachment_max_files']);

    Livewire::test(SettingsPage::class)
        ->fillForm(['attachment_max_files' => 0])
        ->call('save')
        ->assertHasFormErrors(['attachment_max_files']);
});

test('the S3 fields show only for S3 storage', function () {
    Livewire::test(SettingsPage::class)
        ->assertFormFieldHidden('s3_bucket')
        ->fillForm(['attachment_storage' => 's3'])
        ->assertFormFieldVisible('s3_bucket')
        ->assertFormFieldVisible('s3_secret');
});

test('S3 storage is saved with its credentials, the secret encrypted and kept when left empty', function () {
    Livewire::test(SettingsPage::class)
        ->fillForm([
            'attachment_storage' => 's3',
            's3_bucket' => 'chat-files',
            's3_region' => 'eu-central-1',
            's3_endpoint' => 'https://minio.example.com',
            's3_path_style' => true,
            's3_key' => 'AKIA',
            's3_secret' => 'shh',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('data.s3_secret', null);

    expect(DB::table('settings')->where('key', 's3_secret')->value('value'))->not->toContain('shh')
        ->and(config('filesystems.disks.attachments_s3.bucket'))->toBe('chat-files')
        ->and(app(AttachmentStorage::class)->uploadDisk())->toBe(AttachmentStorage::S3);

    Livewire::test(SettingsPage::class)
        ->assertSet('data.s3_secret', null)
        ->fillForm(['s3_bucket' => 'other'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->nullableString(Setting::S3Secret))->toBe('shh');
});

test('S3 storage needs a bucket and credentials', function () {
    Livewire::test(SettingsPage::class)
        ->fillForm(['attachment_storage' => 's3'])
        ->call('save')
        ->assertHasFormErrors(['s3_bucket', 's3_key', 's3_secret']);

    expect(app(Settings::class)->string(Setting::AttachmentStorage))->toBe('local');
});

test('switching back to the volume keeps the S3 Settings for later', function () {
    app(Settings::class)->setMany(['attachment_storage' => 's3', 's3_bucket' => 'b', 's3_key' => 'k', 's3_secret' => 's']);

    Livewire::test(SettingsPage::class)
        ->fillForm(['attachment_storage' => 'local'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(AttachmentStorage::class)->uploadDisk())->toBe(AttachmentStorage::LOCAL)
        ->and(app(Settings::class)->nullableString(Setting::S3Bucket))->toBe('b');
});
