<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use App\Models\Role;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    /**
     * New Roles start at the bottom, just above Everyone, so creating one never
     * changes who outranks whom.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var list<string> $permissions */
        $permissions = array_values($data['permissions'] ?? []);

        return Role::createLowest((string) $data['name'], $permissions);
    }
}
