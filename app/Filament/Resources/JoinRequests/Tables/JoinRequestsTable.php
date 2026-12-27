<?php

namespace App\Filament\Resources\JoinRequests\Tables;

use App\Joining\JoinRequestStatus;
use App\Models\JoinRequest;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class JoinRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('display_name')
                    ->label(__('members.display_name'))
                    ->description(fn (JoinRequest $record): string => '@'.$record->username)
                    ->searchable(['display_name', 'username']),
                TextColumn::make('email')
                    ->label(__('access.email'))
                    ->searchable(),
                TextColumn::make('status')
                    ->label(__('joining.status'))
                    ->badge()
                    ->formatStateUsing(fn (JoinRequestStatus $state): string => $state->label())
                    ->color(fn (JoinRequestStatus $state): string => $state === JoinRequestStatus::Pending ? 'warning' : 'danger'),
                TextColumn::make('created_at')
                    ->label(__('joining.requested_at'))
                    ->since()
                    ->sortable(),
            ])
            ->defaultSort('created_at')
            ->filters([
                SelectFilter::make('status')
                    ->label(__('joining.status'))
                    ->options(collect(JoinRequestStatus::cases())->mapWithKeys(fn (JoinRequestStatus $status): array => [$status->value => $status->label()])->all())
                    ->default(JoinRequestStatus::Pending->value),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('joining.approve'))
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (JoinRequest $record): bool => Gate::allows('decide', $record))
                    ->action(function (JoinRequest $record): void {
                        Gate::authorize('decide', $record);
                        $member = $record->approve();

                        Notification::make()->success()->title(__('joining.approved', ['member' => $member->display_name]))->send();
                    }),
                Action::make('reject')
                    ->label(__('joining.reject'))
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (JoinRequest $record): bool => Gate::allows('decide', $record))
                    ->action(function (JoinRequest $record): void {
                        Gate::authorize('decide', $record);
                        $record->reject();

                        Notification::make()->success()->title(__('joining.rejected'))->send();
                    }),
                DeleteAction::make(),
            ]);
    }
}
