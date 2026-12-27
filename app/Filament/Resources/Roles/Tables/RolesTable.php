<?php

namespace App\Filament\Resources\Roles\Tables;

use App\Access\AccessChanges;
use App\Access\Permission;
use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('access.role_name'))
                    ->weight('medium'),
                TextColumn::make('permissions')
                    ->label(__('access.permissions_label'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Permission::tryFrom($state)?->label() ?? $state)
                    ->limitList(4)
                    ->expandableLimitedList(),
                TextColumn::make('members_count')
                    ->label(__('access.members'))
                    ->counts('members')
                    ->numeric(),
            ])
            // Top of the list is the highest rank; reordering rewrites the ranks.
            ->defaultSort('rank', 'desc')
            ->reorderable('rank', direction: 'desc')
            ->paginated(false)
            ->emptyStateHeading(__('access.no_roles'))
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    // Members who lose view of a Channel with the Role leave it at once.
                    ->using(fn (Role $record, AccessChanges $access): bool => $access->around(fn (): bool => (bool) $record->delete()))
                    ->modalDescription(fn (Role $record): string => __('access.delete_role_description', ['role' => $record->name])),
            ]);
    }
}
