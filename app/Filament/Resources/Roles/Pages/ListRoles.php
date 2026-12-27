<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Access\AccessChanges;
use App\Access\Authorisation;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Models\Member;
use App\Models\Role;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class ListRoles extends ListRecords
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('everyone')
                ->label(__('access.everyone_permissions'))
                ->icon(Heroicon::OutlinedUserGroup)
                ->color('gray')
                ->modalHeading(__('access.everyone_permissions'))
                ->modalDescription(__('access.everyone_description'))
                ->authorize(fn (): bool => Gate::allows('update', Role::everyone()))
                ->fillForm(fn (): array => ['permissions' => Role::everyone()->permissions])
                ->schema([
                    RoleForm::permissions(fn (): array => Role::everyone()->permissions),
                ])
                ->action(function (array $data, AccessChanges $access): void {
                    $access->around(function () use ($data): void {
                        $everyone = Role::everyone();
                        $everyone->permissions = array_values($data['permissions'] ?? []);
                        $everyone->save();
                    });
                })
                ->successNotificationTitle(__('access.everyone_saved')),
            CreateAction::make(),
        ];
    }

    /**
     * Applies a new order (highest rank first) only if the Roles at or above the
     * Member's own highest Role stay at the top in the same order, so nothing is
     * moved up to their rank and nothing at or above it is moved at all. Filament
     * renumbers every rank, so the check compares positions, not rank values.
     *
     * @param  array<int|string>  $order
     */
    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        Gate::authorize('reorder', Role::class);

        /** @var Member $actor */
        $actor = Auth::user();
        $rank = app(Authorisation::class)->rank($actor);

        $locked = Role::query()->assignable()
            ->where('rank', '>=', $rank)
            ->orderByDesc('rank')
            ->pluck('id')
            ->all();

        $top = array_map('intval', array_slice(array_values($order), 0, count($locked)));

        if ($top !== $locked) {
            Notification::make()
                ->danger()
                ->title(__('access.cannot_reorder'))
                ->send();

            $this->flushCachedTableRecords();

            return;
        }

        parent::reorderTable($order, $draggedRecordKey);
    }
}
