<?php

namespace App\Filament\Resources\Members\Pages;

use App\Access\AccessChanges;
use App\Filament\Resources\Members\MemberResource;
use App\Models\Member;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property Member $record
 */
class EditMember extends EditRecord
{
    protected static string $resource = MemberResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('access.roles_of', ['member' => $this->record->display_name]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ['roles' => $this->record->roles()->pluck('roles.id')->map(fn ($id) => (string) $id)->all()];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Member $record */
        // If the Member loses view of a Channel, their tabs leave it at once.
        app(AccessChanges::class)->around(
            fn () => $record->roles()->sync(array_map('intval', (array) ($data['roles'] ?? []))),
            memberIds: [$record->id],
        );

        return $record;
    }
}
