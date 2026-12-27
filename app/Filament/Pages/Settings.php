<?php

namespace App\Filament\Pages;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Joining\JoinPolicy;
use App\Models\Member;
use App\Settings\Setting;
use App\Settings\Settings as InstanceSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;

/**
 * Edits the Instance's Settings through the Settings module (ADR 0003).
 *
 * @property-read Schema $form
 */
class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $slug = 'settings';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $member = Auth::user();

        return $member instanceof Member && app(Authorisation::class)->can($member, Permission::AccessAdminPanel);
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.title');
    }

    public function getTitle(): string|Htmlable
    {
        return __('admin.settings.title');
    }

    public function mount(InstanceSettings $settings): void
    {
        $this->form->fill([
            Setting::InstanceName->value => $settings->string(Setting::InstanceName),
            Setting::JoinPolicy->value => $settings->joinPolicy()->value,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                TextInput::make(Setting::InstanceName->value)
                    ->label(__(Setting::InstanceName->label()))
                    ->rules(Setting::InstanceName->rules())
                    ->required(),
                Radio::make(Setting::JoinPolicy->value)
                    ->label(__(Setting::JoinPolicy->label()))
                    ->options(collect(JoinPolicy::cases())->mapWithKeys(fn (JoinPolicy $policy): array => [$policy->value => $policy->label()])->all())
                    ->descriptions(collect(JoinPolicy::cases())->mapWithKeys(fn (JoinPolicy $policy): array => [$policy->value => __('joining.policy_descriptions.'.$policy->value)])->all())
                    ->disableOptionWhen(fn (string $value): bool => ! JoinPolicy::from($value)->isAvailable())
                    ->rules(Setting::JoinPolicy->rules())
                    ->required(),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label(__('admin.settings.save'))
                            ->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(InstanceSettings $settings): void
    {
        /** @var array<string, mixed> $state */
        $state = $this->form->getState();

        $settings->setMany($state);

        Notification::make()
            ->success()
            ->title(__('admin.settings.saved'))
            ->send();
    }
}
