<?php

namespace App\Filament\Resources\CustomEmojis\Pages;

use App\Emoji\CustomEmojis;
use App\Emoji\EmojiImage;
use App\Emoji\InvalidEmojiImage;
use App\Filament\Resources\CustomEmojis\CustomEmojiResource;
use App\Models\CustomEmoji;
use App\Settings\Setting;
use App\Settings\Settings;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use LogicException;

class ListCustomEmojis extends ListRecords
{
    protected static string $resource = CustomEmojiResource::class;

    /** Files per upload. Livewire takes 60 a minute. */
    private const MAX_FILES = 50;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')
                ->label(__('emojis.upload'))
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->authorize(fn (): bool => Gate::allows('create', CustomEmoji::class))
                ->steps([
                    Step::make(__('emojis.step_files'))
                        ->schema([$this->filesField()])
                        ->afterValidation($this->suggestNames(...)),
                    Step::make(__('emojis.step_names'))
                        ->schema([$this->namesField()]),
                ])
                // Filament only holds back the last button while files upload; going
                // on earlier would leave the rest behind without a word.
                ->modifyWizardUsing(fn (Wizard $wizard): Wizard => $wizard->nextAction(
                    fn (Action $action): Action => $action->extraAttributes([
                        'x-data' => '{ uploading: false }',
                        // The button is outside the step's form, and the events don't bubble.
                        'x-on:form-processing-started.window.capture' => 'uploading = true',
                        'x-on:form-processing-finished.window.capture' => 'uploading = false',
                        'x-bind:disabled' => 'uploading',
                        'x-bind:class' => "{ 'fi-disabled': uploading }",
                    ]),
                ))
                ->modalSubmitActionLabel(__('emojis.add'))
                ->action(fn (array $data, CustomEmojis $emojis) => $this->add($data, $emojis))
                ->successNotificationTitle(__('emojis.added_notification')),
        ];
    }

    private function filesField(): FileUpload
    {
        return FileUpload::make('files')
            ->label(__('emojis.files'))
            ->helperText(fn (Settings $settings): string => __('emojis.files_help', [
                'max' => $settings->int(Setting::CustomEmojiMaxSize),
                'size' => EmojiImage::MAX_ANIMATED_SIZE,
            ]))
            ->multiple()
            ->imagePreviewHeight('64')
            ->maxParallelUploads(4)
            ->maxFiles(self::MAX_FILES)
            ->maxSize(fn (Settings $settings): int => $settings->int(Setting::CustomEmojiMaxSize))
            ->acceptedFileTypes(['image/png', 'image/gif', 'image/webp'])
            // Says what is wrong before any names are typed; CustomEmojis checks again.
            ->rules([
                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof TemporaryUploadedFile) {
                        return;
                    }

                    try {
                        EmojiImage::fromUpload((string) $value->get());
                    } catch (InvalidEmojiImage $exception) {
                        $fail($value->getClientOriginalName().': '.$exception->getMessage());
                    }
                },
            ])
            // CustomEmojis stores them, all or none.
            ->storeFiles(false)
            ->required();
    }

    private function namesField(): Repeater
    {
        return Repeater::make('emojis')
            ->hiddenLabel()
            ->helperText(__('emojis.names_help'))
            ->schema([
                Hidden::make('file'),
                TextInput::make('name')
                    ->label(__('emojis.name'))
                    ->prefix(':')
                    ->suffix(':')
                    ->maxLength(32)
                    ->autocomplete(false)
                    ->required(),
            ])
            ->itemLabel(fn (array $state): ?string => ($this->files()[$state['file'] ?? ''] ?? null)?->getClientOriginalName())
            ->addable(false)
            ->reorderable(false)
            ->defaultItems(0)
            ->minItems(1)
            ->grid(2);
    }

    /**
     * One row per file. Names already typed are kept when going back to the files.
     */
    private function suggestNames(Get $get, Set $set): void
    {
        $typed = collect((array) $get('emojis'))->pluck('name', 'file');

        $set('emojis', collect($this->files())
            ->map(fn (TemporaryUploadedFile $file, string $key): array => [
                'file' => $key,
                'name' => $typed->get($key) ?? CustomEmojis::suggestName($file->getClientOriginalName()),
            ])
            ->all());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function add(array $data, CustomEmojis $emojis): void
    {
        $files = $this->files();
        $uploads = [];

        foreach ((array) $data['emojis'] as $row) {
            // The rows come from the browser: each names one of the files just uploaded.
            if (isset($files[$row['file']])) {
                $uploads[(string) $row['file']] = ['name' => (string) $row['name'], 'file' => $files[$row['file']]];
            }
        }

        // Never report success for files that got lost on the way.
        if (count($uploads) !== count((array) $data['emojis'])) {
            throw new LogicException('The names don\'t match the uploaded files.');
        }

        try {
            $emojis->add($uploads);
        } catch (ValidationException $exception) {
            // Shown at the name in the row at fault, which has the file's key.
            $path = $this->getMountedActionSchema()?->getStatePath().'.emojis';

            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $key): array => ["{$path}.{$key}.name" => $messages])
                ->all());
        }
    }

    /**
     * The files by the keys the rows refer to them by, which Filament's own ways
     * to read the field leave out.
     *
     * @return array<string, TemporaryUploadedFile>
     */
    private function files(): array
    {
        return array_filter(
            (array) data_get($this->getMountedActionSchema()?->getRawState(), 'files'),
            fn (mixed $file): bool => $file instanceof TemporaryUploadedFile,
        );
    }
}
