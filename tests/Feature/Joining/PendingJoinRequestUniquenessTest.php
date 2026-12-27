<?php

use App\Joining\Joining;
use App\Joining\JoinPolicy;
use App\Models\JoinRequest;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    app(Settings::class)->set(Setting::JoinPolicy, JoinPolicy::Approval->value);
});

test('the database refuses a second pending request with the same email or username', function (array $second) {
    JoinRequest::factory()->create(['email' => 'ada@example.com', 'username' => 'ada']);

    expect(fn () => JoinRequest::factory()->create($second))->toThrow(UniqueConstraintViolationException::class);
})->with([
    'email' => [['email' => 'ada@example.com', 'username' => 'other']],
    'username' => [['email' => 'other@example.com', 'username' => 'ada']],
]);

test('rejected requests may repeat, and a new pending one may follow them', function () {
    JoinRequest::factory()->rejected()->count(2)->create(['email' => 'ada@example.com', 'username' => 'ada']);

    JoinRequest::factory()->create(['email' => 'ada@example.com', 'username' => 'ada']);

    expect(JoinRequest::query()->where('email', 'ada@example.com')->count())->toBe(3);
});

test('a request sent at the same moment as an identical one is a validation error, not a crash', function () {
    $input = ['email' => 'ada@example.com', 'username' => 'ada', 'display_name' => 'Ada', 'password' => 'Correct-Horse-Battery-9'];
    // Both passed validation; the first is stored before the second.
    app(Joining::class)->requestToJoin($input);

    expect(fn () => app(Joining::class)->requestToJoin($input))->toThrow(ValidationException::class);
    expect(JoinRequest::query()->count())->toBe(1);
});

test('rolling the Join Request migrations back works with rejected duplicates present', function () {
    JoinRequest::factory()->rejected()->count(2)->create(['email' => 'ada@example.com', 'username' => 'ada']);
    JoinRequest::factory()->create(['email' => 'ada@example.com', 'username' => 'ada']);

    // Newest first, as migrate:rollback runs them; the test's transaction undoes the schema change.
    (require database_path('migrations/2026_12_28_700000_unique_pending_join_requests.php'))->down();
    (require database_path('migrations/2026_12_28_600000_join_request_retention.php'))->down();

    expect(JoinRequest::query()->pluck('email')->all())->toBe(['ada@example.com']);
});
