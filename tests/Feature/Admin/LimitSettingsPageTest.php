<?php

use App\Filament\Pages\Settings as SettingsPage;
use App\Settings\Setting;
use App\Settings\Settings;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(owner());
});

test('the avatar upload size and Reactions per Message show today\'s defaults and are saved', function () {
    Livewire::test(SettingsPage::class)
        ->assertFormSet(['avatar_max_size' => 5, 'reaction_max_emoji' => 20])
        ->fillForm(['avatar_max_size' => 12, 'reaction_max_emoji' => 8])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(Settings::class);
    expect($settings->int(Setting::AvatarMaxSize))->toBe(12)
        ->and($settings->int(Setting::ReactionMaxEmoji))->toBe(8);
});

test('both stay within bounds', function (array $values, array $errors) {
    Livewire::test(SettingsPage::class)
        ->fillForm($values)
        ->call('save')
        ->assertHasFormErrors($errors);
})->with([
    'zero' => [['avatar_max_size' => 0, 'reaction_max_emoji' => 0], ['avatar_max_size', 'reaction_max_emoji']],
    'above what the server accepts' => [['avatar_max_size' => 101, 'reaction_max_emoji' => 101], ['avatar_max_size', 'reaction_max_emoji']],
]);
