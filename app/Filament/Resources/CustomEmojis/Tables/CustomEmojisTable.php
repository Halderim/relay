<?php

namespace App\Filament\Resources\CustomEmojis\Tables;

use App\Emoji\CustomEmojis;
use App\Models\CustomEmoji;
use Filament\Actions\DeleteAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CustomEmojisTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('image')
                    ->label(__('emojis.image'))
                    ->state(fn (CustomEmoji $record): string => url($record->url()))
                    ->imageHeight(32)
                    // Neither cropped nor stretched.
                    ->extraImgAttributes(['style' => 'width: auto; max-width: 8rem; object-fit: contain']),
                TextColumn::make('name')
                    ->label(__('emojis.name'))
                    ->formatStateUsing(fn (string $state): string => ":{$state}:")
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label(__('emojis.added'))
                    ->date()
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->emptyStateHeading(__('emojis.none'))
            ->emptyStateDescription(__('emojis.none_description'))
            ->recordActions([
                DeleteAction::make()
                    ->using(fn (CustomEmoji $record, CustomEmojis $emojis): bool => $emojis->delete($record))
                    ->modalHeading(fn (CustomEmoji $record): string => __('emojis.delete_heading', ['name' => $record->name]))
                    ->modalDescription(fn (CustomEmoji $record): string => trans_choice('emojis.delete_description', $record->reactions()->count())),
            ]);
    }
}
