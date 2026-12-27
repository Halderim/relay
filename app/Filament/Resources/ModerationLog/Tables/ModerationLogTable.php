<?php

namespace App\Filament\Resources\ModerationLog\Tables;

use App\Models\ModerationLogEntry;
use App\Moderation\ModerationAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ModerationLogTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['actor', 'target']))
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('moderation.time'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('action')
                    ->label(__('moderation.action'))
                    ->badge()
                    ->formatStateUsing(fn (ModerationAction $state): string => $state->label())
                    ->color(fn (ModerationAction $state): string => match ($state) {
                        ModerationAction::Ban => 'danger',
                        ModerationAction::Timeout, ModerationAction::DeleteMessage => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('actor.display_name')
                    ->label(__('moderation.actor'))
                    ->default(__('moderation.deleted_member')),
                TextColumn::make('target.display_name')
                    ->label(__('moderation.target'))
                    ->description(fn (ModerationLogEntry $record): ?string => $record->target === null ? null : '@'.$record->target->username)
                    ->default(__('moderation.deleted_member'))
                    ->searchable(['display_name', 'username']),
                TextColumn::make('until')
                    ->label(__('moderation.until'))
                    ->dateTime()
                    ->placeholder('—'),
                TextColumn::make('reason')
                    ->label(__('moderation.reason'))
                    ->wrap()
                    ->placeholder('—'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('action')
                    ->label(__('moderation.action'))
                    ->options(ModerationAction::options()),
            ]);
    }
}
