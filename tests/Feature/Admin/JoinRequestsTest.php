<?php

use App\Access\Permission;
use App\Filament\Resources\JoinRequests\JoinRequestResource;
use App\Filament\Resources\JoinRequests\Pages\ListJoinRequests;
use App\Models\JoinRequest;
use App\Models\Member;
use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

describe('as an Administrator', function () {
    beforeEach(function () {
        $this->actingAs(memberWith(Role::factory()->granting(Permission::AccessAdminPanel)->create()));
    });

    test('lists pending Join Requests by default', function () {
        $pending = JoinRequest::factory()->create();
        $rejected = JoinRequest::factory()->rejected()->create();

        $this->get('/admin/join-requests')->assertOk();

        Livewire::test(ListJoinRequests::class)
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$rejected])
            ->filterTable('status', 'rejected')
            ->assertCanSeeTableRecords([$rejected])
            ->assertCanNotSeeTableRecords([$pending]);
    });

    test('approving creates a verified Member with the requested data and removes the request', function () {
        $request = JoinRequest::factory()->create([
            'email' => 'ada@example.com',
            'username' => 'ada',
            'display_name' => 'Ada Lovelace',
            'password' => 'Correct-Horse-Battery-9',
        ]);

        Livewire::test(ListJoinRequests::class)
            ->callAction(TestAction::make('approve')->table($request))
            ->assertNotified();

        $member = Member::query()->where('email', 'ada@example.com')->sole();
        expect($member->username)->toBe('ada')
            ->and($member->display_name)->toBe('Ada Lovelace')
            ->and($member->email_verified_at)->not->toBeNull()
            ->and(Hash::check('Correct-Horse-Battery-9', $member->password))->toBeTrue()
            ->and(JoinRequest::query()->find($request->id))->toBeNull();
    });

    test('rejecting keeps the request as rejected and creates no Member', function () {
        $request = JoinRequest::factory()->create(['email' => 'ada@example.com']);

        Livewire::test(ListJoinRequests::class)
            ->callAction(TestAction::make('reject')->table($request))
            ->assertNotified();

        expect($request->fresh()->isPending())->toBeFalse()
            ->and($request->fresh()->decided_at)->not->toBeNull();
        $this->assertDatabaseMissing('members', ['email' => 'ada@example.com']);
    });

    test('a rejected request can no longer be approved, only deleted', function () {
        $request = JoinRequest::factory()->rejected()->create();

        Livewire::test(ListJoinRequests::class)
            ->filterTable('status', 'rejected')
            ->assertActionHidden(TestAction::make('approve')->table($request))
            ->assertActionHidden(TestAction::make('reject')->table($request))
            ->callAction(TestAction::make(DeleteAction::class)->table($request));

        expect(JoinRequest::query()->find($request->id))->toBeNull();
    });

    test('shows the number of pending requests in the navigation', function () {
        JoinRequest::factory()->count(2)->create();
        JoinRequest::factory()->rejected()->create();

        expect(JoinRequestResource::getNavigationBadge())->toBe('2');
    });
});

test('Members without Admin Panel access cannot see Join Requests', function () {
    $this->actingAs(Member::factory()->create())->get('/admin/join-requests')->assertForbidden();
});
