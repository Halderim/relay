<?php

use App\Filament\Pages\Settings as SettingsPage;
use App\Settings\Setting;
use App\Settings\Settings;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(owner());
});

test('the data export retention shows its default of 7 days and is saved', function () {
    Livewire::test(SettingsPage::class)
        ->assertFormSet(['data_export_retention_days' => 7, 'join_request_retention_days' => 30])
        ->fillForm(['data_export_retention_days' => 3])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->int(Setting::DataExportRetentionDays))->toBe(3);
});

test('the data export retention stays between 1 and 30 days', function (int $days) {
    Livewire::test(SettingsPage::class)
        ->fillForm(['data_export_retention_days' => $days])
        ->call('save')
        ->assertHasFormErrors(['data_export_retention_days']);
})->with([0, 31]);
