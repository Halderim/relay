<?php

namespace App\Filament\Resources\Members\Tables;

use App\Models\Member;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MembersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('roles'))
            ->columns([
                TextColumn::make('display_name')
                    ->label(__('members.display_name'))
                    ->description(fn (Member $record): string => '@'.$record->username)
                    ->searchable(['display_name', 'username'])
                    ->sortable(),
                TextColumn::make('email')
                    ->label(__('access.email'))
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label(__('access.roles'))
                    ->badge()
                    ->state(fn (Member $record): array => $record->isOwner()
                        ? [__('access.owner'), ...$record->roles->sortByDesc('rank')->pluck('name')->all()]
                        : $record->roles->sortByDesc('rank')->pluck('name')->all()),
            ])
            ->defaultSort('display_name')
            ->recordActions([
                EditAction::make()->label(__('access.edit_roles')),
            ]);
    }
}
