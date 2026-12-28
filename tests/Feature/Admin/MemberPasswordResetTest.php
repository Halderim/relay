<?php

use App\Access\Permission;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Mail\MailSettings;
use App\Members\Sessions;
use App\Models\Member;
use App\Models\Role;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

test('the Owner can set a new password for a Member, which ends remembered logins', function () {
    $member = Member::factory()->create(['remember_token' => 'old-token']);
    $this->actingAs(owner());

    Livewire::test(ListMembers::class)
        ->callAction(TestAction::make('resetPassword')->table($member), [
            'password' => 'New-Correct-Horse-7',
            'password_confirmation' => 'New-Correct-Horse-7',
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $member->refresh();
    expect(Hash::check('New-Correct-Horse-7', $member->password))->toBeTrue()
        ->and($member->remember_token)->not->toBe('old-token');

    auth()->logout();
    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'New-Correct-Horse-7'])
        ->assertRedirect(route('dashboard'));
});

test('a password reset ends the Member\'s open sessions', function () {
    $member = Member::factory()->create();
    $handler = app('session')->driver()->getHandler();
    $handler->write('phone', serialize(['_token' => 'x']));
    app(Sessions::class)->remember($member->id, 'phone');
    $this->actingAs(owner());

    Livewire::test(ListMembers::class)
        ->callAction(TestAction::make('resetPassword')->table($member), [
            'password' => 'New-Correct-Horse-7',
            'password_confirmation' => 'New-Correct-Horse-7',
        ])
        ->assertHasNoFormErrors();

    expect($handler->read('phone'))->toBe('')
        ->and(app(Sessions::class)->ids($member->id))->toBe([]);
});

test('works without any SMTP configuration', function () {
    expect(app(MailSettings::class)->isConfigured())->toBeFalse();
    $member = Member::factory()->create();
    $this->actingAs(owner());

    Livewire::test(ListMembers::class)
        ->callAction(TestAction::make('resetPassword')->table($member), [
            'password' => 'New-Correct-Horse-7',
            'password_confirmation' => 'New-Correct-Horse-7',
        ])
        ->assertHasNoFormErrors();

    expect(Hash::check('New-Correct-Horse-7', $member->fresh()->password))->toBeTrue();
});

test('the new password must be strong and confirmed', function (array $data) {
    $member = Member::factory()->create();
    $this->actingAs(owner());

    Livewire::test(ListMembers::class)
        ->callAction(TestAction::make('resetPassword')->table($member), $data)
        ->assertHasFormErrors(['password']);
})->with([
    'weak' => [['password' => 'short', 'password_confirmation' => 'short']],
    'unconfirmed' => [['password' => 'New-Correct-Horse-7', 'password_confirmation' => 'Something-Else-8']],
]);

test('needs a rank above the Member, so nobody resets a superior\'s or their own password', function () {
    $manager = Role::factory()->granting(Permission::AccessAdminPanel, Permission::ManageRoles)->create();
    $actor = memberWith($manager);
    $equal = memberWith($manager);
    $below = Member::factory()->create();
    $this->actingAs($actor);

    Livewire::test(ListMembers::class)
        ->assertActionVisible(TestAction::make('resetPassword')->table($below))
        ->assertActionHidden(TestAction::make('resetPassword')->table($equal))
        ->assertActionHidden(TestAction::make('resetPassword')->table($actor))
        ->assertActionHidden(TestAction::make('resetPassword')->table(owner()));
});
