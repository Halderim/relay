<?php

namespace App\Filament\Resources\Members\Tables;

use App\Members\Ownership;
use App\Members\Sessions;
use App\Models\Member;
use App\Moderation\Moderation;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class MembersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('roles'))
            ->columns([
                TextColumn::make('display_name')
                    ->label(__('members.display_name'))
                    ->description(fn (Member $record): string => '@'.$record->username)
                    ->searchable(['display_name', 'username'])
                    ->sortable(),
                TextColumn::make('email')
                    ->label(__('access.email'))
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label(__('access.roles'))
                    ->badge()
                    ->state(fn (Member $record): array => $record->isOwner()
                        ? [__('access.owner'), ...$record->roles->sortByDesc('rank')->pluck('name')->all()]
                        : $record->roles->sortByDesc('rank')->pluck('name')->all()),
                TextColumn::make('moderation_status')
                    ->label(__('moderation.status'))
                    ->badge()
                    ->state(fn (Member $record): ?string => match (true) {
                        $record->isBanned() => (string) __('moderation.status_banned'),
                        $record->isInTimeout() => (string) __('moderation.status_timeout', ['time' => $record->timeout_until?->toDayDateTimeString()]),
                        default => null,
                    })
                    ->color(fn (Member $record): string => $record->isBanned() ? 'danger' : 'warning'),
            ])
            ->defaultSort('display_name')
            ->recordActions([
                EditAction::make()
                    ->label(__('access.edit_roles'))
                    ->visible(fn (Member $record): bool => Gate::allows('update', $record)),
                Action::make('handOverOwnership')
                    ->label(__('members.ownership.hand_over'))
                    ->icon(Heroicon::OutlinedKey)
                    ->color('danger')
                    ->visible(fn (Member $record): bool => auth()->user() instanceof Member
                        && auth()->user()->isOwner()
                        && app(Ownership::class)->canReceive($record))
                    ->modalDescription(fn (Member $record): string => __('members.ownership.hand_over_description', ['member' => $record->display_name]))
                    ->schema([
                        TextInput::make('password')
                            ->label(__('members.ownership.password'))
                            ->password()
                            ->revealable()
                            ->required()
                            ->currentPassword()
                            ->autocomplete('current-password'),
                    ])
                    ->action(function (Member $record): void {
                        /** @var Member $owner */
                        $owner = auth()->user();
                        app(Ownership::class)->handOver($owner, $record);

                        Notification::make()->success()->title(__('members.ownership.handed_over', ['member' => $record->display_name]))->send();
                    })
                    // The former Owner may have no Admin Panel access left.
                    ->successRedirectUrl(fn (): string => route('dashboard')),
                Action::make('liftTimeout')
                    ->label(__('moderation.lift_timeout'))
                    ->icon(Heroicon::OutlinedSpeakerWave)
                    ->color('warning')
                    ->visible(fn (Member $record): bool => Gate::allows('liftTimeout', $record))
                    ->requiresConfirmation()
                    ->modalDescription(fn (Member $record): string => __('moderation.lift_timeout_description', ['member' => $record->display_name]))
                    ->action(function (Member $record): void {
                        Gate::authorize('liftTimeout', $record);
                        /** @var Member $moderator */
                        $moderator = auth()->user();
                        app(Moderation::class)->liftTimeout($moderator, $record);

                        Notification::make()->success()->title(__('moderation.timeout_lifted', ['member' => $record->display_name]))->send();
                    }),
                Action::make('liftBan')
                    ->label(__('moderation.lift_ban'))
                    ->icon(Heroicon::OutlinedLockOpen)
                    ->color('danger')
                    ->visible(fn (Member $record): bool => Gate::allows('liftBan', $record))
                    ->requiresConfirmation()
                    ->modalDescription(fn (Member $record): string => __('moderation.lift_ban_description', ['member' => $record->display_name]))
                    ->action(function (Member $record): void {
                        Gate::authorize('liftBan', $record);
                        /** @var Member $moderator */
                        $moderator = auth()->user();
                        app(Moderation::class)->liftBan($moderator, $record);

                        Notification::make()->success()->title(__('moderation.ban_lifted', ['member' => $record->display_name]))->send();
                    }),
                Action::make('resetPassword')
                    ->label(__('admin.members.reset_password'))
                    ->icon(Heroicon::OutlinedKey)
                    ->color('gray')
                    ->visible(fn (Member $record): bool => Gate::allows('resetPassword', $record))
                    ->modalDescription(__('admin.members.reset_password_description'))
                    ->schema([
                        TextInput::make('password')
                            ->label(__('admin.members.new_password'))
                            ->password()
                            ->revealable()
                            ->required()
                            ->rule(Password::default())
                            ->confirmed()
                            ->autocomplete('new-password'),
                        TextInput::make('password_confirmation')
                            ->label(__('setup.password_confirmation'))
                            ->password()
                            ->revealable()
                            ->required()
                            ->autocomplete('new-password'),
                    ])
                    ->action(function (Member $record, array $data): void {
                        Gate::authorize('resetPassword', $record);

                        $record->forceFill([
                            'password' => $data['password'],
                            // Ends "remember me" logins on the Member's other devices.
                            'remember_token' => Str::random(60),
                        ])->save();
                        // A reset often follows a compromised account: its open sessions end too.
                        app(Sessions::class)->end($record->id);

                        Notification::make()->success()->title(__('admin.members.password_reset', ['member' => $record->display_name]))->send();
                    }),
            ]);
    }
}
