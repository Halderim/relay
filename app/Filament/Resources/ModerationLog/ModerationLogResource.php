<?php

namespace App\Filament\Resources\ModerationLog;

use App\Filament\Resources\ModerationLog\Pages\ListModerationLog;
use App\Filament\Resources\ModerationLog\Tables\ModerationLogTable;
use App\Models\ModerationLogEntry;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The Moderation Log, read-only: entries are written by the actions themselves
 * and never changed. Bans and Timeouts are lifted on the Members page.
 */
class ModerationLogResource extends Resource
{
    protected static ?string $model = ModerationLogEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'moderation-log';

    public static function getModelLabel(): string
    {
        return __('moderation.log_entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('moderation.log');
    }

    public static function getNavigationLabel(): string
    {
        return __('moderation.log');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return ModerationLogTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListModerationLog::route('/'),
        ];
    }
}
