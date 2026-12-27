<?php

use App\Filament\Pages\Settings;
use App\Joining\JoinRequestStatus;
use App\Models\JoinRequest;
use App\Settings\Setting;
use App\Settings\Settings as InstanceSettings;
use Livewire\Livewire;

test('rejected requests are erased after the retention Setting; pending and recent ones stay', function () {
    app(InstanceSettings::class)->set(Setting::JoinRequestRetentionDays, 10);
    $old = JoinRequest::factory()->create(['status' => JoinRequestStatus::Rejected, 'decided_at' => now()->subDays(11), 'password' => null]);
    $recent = JoinRequest::factory()->create(['status' => JoinRequestStatus::Rejected, 'decided_at' => now()->subDays(9), 'password' => null]);
    $pending = JoinRequest::factory()->create(['created_at' => now()->subYear()]);

    $this->artisan('join-requests:prune')->assertSuccessful();

    expect(JoinRequest::query()->pluck('id')->sort()->values()->all())->toBe([$recent->id, $pending->id])
        ->and(JoinRequest::query()->whereKey($old->id)->exists())->toBeFalse();
});

test('rejecting erases the password at once', function () {
    $request = JoinRequest::factory()->create();

    $request->reject();

    expect($request->fresh())
        ->status->toBe(JoinRequestStatus::Rejected)
        ->password->toBeNull()
        ->decided_at->not->toBeNull();
});

test('Administrators set the retention in the Admin Panel', function () {
    app(InstanceSettings::class)->set(Setting::RequireAdminTwoFactor, false);
    $this->actingAs(owner());

    Livewire::test(Settings::class)
        ->assertFormSet(['join_request_retention_days' => 30])
        ->fillForm(['join_request_retention_days' => 7])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(InstanceSettings::class)->get(Setting::JoinRequestRetentionDays))->toBe(7);

    Livewire::test(Settings::class)
        ->fillForm(['join_request_retention_days' => 0])
        ->call('save')
        ->assertHasFormErrors(['join_request_retention_days']);
});
