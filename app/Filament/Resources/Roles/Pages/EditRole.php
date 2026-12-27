<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Access\Roles;
use App\Filament\Resources\Roles\RoleResource;
use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected Roles $roles;

    public function boot(Roles $roles): void
    {
        $this->roles = $roles;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->using(fn (Role $record): bool => $this->roles->delete($record)),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Role $record */
        return $this->roles->update($record, $data);
    }
}
