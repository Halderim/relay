<?php

namespace App\Filament\Resources\Roles\Schemas;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Models\Member;
use App\Models\Role;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('name')
                    ->label(__('access.role_name'))
                    ->required()
                    ->maxLength(100),
                self::permissions(fn (?Role $record): array => $record->permissions ?? []),
            ]);
    }

    /**
     * The Permissions checkboxes. Members may only grant or take away Permissions they
     * hold themselves, so managing Roles can't hand out more than they have.
     *
     * @param  Closure(?Role): list<string>  $currentPermissions
     */
    public static function permissions(Closure $currentPermissions): CheckboxList
    {
        return CheckboxList::make('permissions')
            ->label(__('access.permissions_label'))
            ->helperText(__('access.permissions_hint'))
            ->options(Permission::options())
            ->columns(2)
            ->bulkToggleable()
            ->rule(fn (?Role $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record, $currentPermissions): void {
                /** @var Member $actor */
                $actor = Auth::user();
                $before = $currentPermissions($record);
                $after = array_values(array_filter((array) $value, 'is_string'));
                $changed = array_merge(array_diff($after, $before), array_diff($before, $after));

                foreach ($changed as $value) {
                    $permission = Permission::tryFrom($value);

                    if ($permission !== null && ! app(Authorisation::class)->can($actor, $permission)) {
                        $fail(__('access.cannot_change_permission', ['permission' => $permission->label()]));
                    }
                }
            });
    }
}
