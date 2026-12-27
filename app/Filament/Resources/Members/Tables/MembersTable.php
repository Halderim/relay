<?php

namespace App\Filament\Resources\Members\Tables;

use App\Models\Member;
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
            ])
            ->defaultSort('display_name')
            ->recordActions([
                EditAction::make()->label(__('access.edit_roles')),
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

                        Notification::make()->success()->title(__('admin.members.password_reset', ['member' => $record->display_name]))->send();
                    }),
            ]);
    }
}
