<?php

namespace App\Filament\Resources\Members\Schemas;

use App\Access\Authorisation;
use App\Models\Member;
use App\Models\Role;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class MemberForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                CheckboxList::make('roles')
                    ->label(__('access.roles'))
                    ->helperText(__('access.roles_hint'))
                    ->options(fn (): array => Role::query()->assignable()->orderByDesc('rank')->pluck('name', 'id')->all())
                    // Roles at or above the Member's own highest Role can't be given or taken away.
                    ->disableOptionWhen(fn (string $value): bool => ! self::mayAssign((int) $value))
                    ->rule(fn (Member $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $before = $record->roles()->pluck('roles.id')->all();
                        $after = array_map('intval', (array) $value);
                        $changed = array_merge(array_diff($after, $before), array_diff($before, $after));

                        foreach ($changed as $roleId) {
                            if (! self::mayAssign($roleId)) {
                                $fail(__('access.cannot_assign_role'));

                                return;
                            }
                        }
                    }),
            ]);
    }

    private static function mayAssign(int $roleId): bool
    {
        /** @var Member $actor */
        $actor = Auth::user();
        $role = Role::query()->assignable()->find($roleId);

        return $role !== null && app(Authorisation::class)->ranksAbove($actor, $role);
    }
}
