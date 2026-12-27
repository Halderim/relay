<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Access\AccessChanges;
use App\Filament\Resources\Roles\RoleResource;
use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->using(fn (Role $record, AccessChanges $access): bool => $access->around(fn (): bool => (bool) $record->delete())),
        ];
    }

    /**
     * Members who lose view of a Channel with the Role's Permissions leave it at once.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(AccessChanges::class)->around(fn (): Model => parent::handleRecordUpdate($record, $data));
    }
}
