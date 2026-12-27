<?php

namespace App\Filament\Resources\JoinRequests;

use App\Filament\Resources\JoinRequests\Pages\ListJoinRequests;
use App\Filament\Resources\JoinRequests\Tables\JoinRequestsTable;
use App\Joining\JoinRequestStatus;
use App\Models\JoinRequest;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Join Requests under the Approval Join Policy: approving one creates the Member,
 * rejecting one keeps it so the applicant is told when they log in.
 */
class JoinRequestResource extends Resource
{
    protected static ?string $model = JoinRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('joining.join_request');
    }

    public static function getPluralModelLabel(): string
    {
        return __('joining.join_requests');
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = JoinRequest::query()->where('status', JoinRequestStatus::Pending)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return JoinRequestsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJoinRequests::route('/'),
        ];
    }
}
