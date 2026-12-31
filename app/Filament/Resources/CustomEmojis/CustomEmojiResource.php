<?php

namespace App\Filament\Resources\CustomEmojis;

use App\Filament\Resources\CustomEmojis\Pages\ListCustomEmojis;
use App\Filament\Resources\CustomEmojis\Tables\CustomEmojisTable;
use App\Models\CustomEmoji;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * The Instance's Custom Emojis: uploaded several at a time and deleted, never
 * edited (ADR 0005).
 */
class CustomEmojiResource extends Resource
{
    protected static ?string $model = CustomEmoji::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFaceSmile;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'custom-emojis';

    public static function getModelLabel(): string
    {
        return __('emojis.custom_emoji');
    }

    public static function getPluralModelLabel(): string
    {
        return __('emojis.custom_emojis');
    }

    public static function table(Table $table): Table
    {
        return CustomEmojisTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomEmojis::route('/'),
        ];
    }
}
