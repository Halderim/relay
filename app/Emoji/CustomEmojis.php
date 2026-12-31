<?php

namespace App\Emoji;

use App\Attachments\AttachmentStorage;
use App\Chat\LiveUpdates;
use App\Events\CustomEmojiDeleted;
use App\Events\CustomEmojisAdded;
use App\Models\CustomEmoji;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;

/**
 * Adding and deleting the Instance's Custom Emojis. There is no changing one:
 * Messages refer to it by name (ADR 0005).
 */
class CustomEmojis
{
    public function __construct(
        private readonly AttachmentStorage $storage,
        private readonly Settings $settings,
    ) {}

    /**
     * The name to offer for a file: "Party Parrot.gif" becomes party_parrot.
     */
    public static function suggestName(string $fileName): string
    {
        $name = Str::lower(Str::ascii(pathinfo($fileName, PATHINFO_FILENAME)));

        return trim(substr(trim((string) preg_replace('/[^a-z0-9]+/', '_', $name), '_'), 0, 32), '_');
    }

    /**
     * Add all of them, or none if anything is wrong with one.
     *
     * @param  array<string, array{name: string, file: UploadedFile}>  $uploads
     *
     * @throws ValidationException with messages under the key of the upload at fault
     */
    public function add(array $uploads): void
    {
        // One at a time, so that two Administrators can't exceed the limit or take the same name.
        Cache::lock('custom-emojis', 60)->block(10, function () use ($uploads): void {
            $names = array_map(fn (array $upload): string => Str::lower(trim($upload['name'])), $uploads);
            $images = $this->validate($uploads, $names);

            foreach (array_chunk($this->store($names, $images), CustomEmojisAdded::PER_EVENT) as $emojis) {
                LiveUpdates::send(new CustomEmojisAdded($emojis));
            }
        });
    }

    /**
     * All of them for the client, by name.
     *
     * @return array<int, array{name: string, url: string, still_url: string, width: int, height: int}>
     */
    public function forClient(): array
    {
        return CustomEmoji::query()->orderBy('name')->get()->map(fn (CustomEmoji $emoji): array => $emoji->forClient())->all();
    }

    /**
     * Different after every adding and deleting, as ids are never used again.
     */
    public function version(): string
    {
        return CustomEmoji::query()->max('id').'-'.CustomEmoji::query()->count();
    }

    /**
     * Also deletes the Reactions with it. Messages keep its name as text.
     */
    public function delete(CustomEmoji $emoji): bool
    {
        DB::transaction(function () use ($emoji): void {
            // The entry goes first: that waits for Reactions being added with it
            // (ReactionController), and later ones find it gone.
            $emoji->delete();
            $emoji->reactions()->delete();

            DB::afterCommit(function () use ($emoji): void {
                LiveUpdates::send(new CustomEmojiDeleted($emoji->name));
                $this->deleteFiles($emoji->disk, array_filter([$emoji->path, $emoji->still_path]));
            });
        });

        return true;
    }

    /**
     * @param  array<string, array{name: string, file: UploadedFile}>  $uploads
     * @param  array<string, string>  $names
     * @return array<string, EmojiImage>
     */
    private function validate(array $uploads, array $names): array
    {
        $taken = CustomEmoji::query()->whereIn('name', $names)->pluck('name')->all();
        $uses = array_count_values($names);
        $room = $this->settings->int(Setting::CustomEmojiMaxCount) - CustomEmoji::query()->count();
        $maxSize = $this->settings->int(Setting::CustomEmojiMaxSize);
        $errors = [];
        $images = [];

        foreach ($uploads as $key => ['file' => $file]) {
            $name = $names[$key];

            try {
                $errors[$key] = match (true) {
                    preg_match(CustomEmoji::NAME_PATTERN, $name) !== 1 => __('emojis.name_rule'),
                    in_array($name, $taken, true) => __('emojis.name_taken', ['name' => $name]),
                    $uses[$name] > 1 => __('emojis.name_repeated', ['name' => $name]),
                    $file->getSize() > $maxSize * 1024 => __('emojis.too_large', ['max' => $maxSize]),
                    $room-- <= 0 => __('emojis.too_many', ['max' => $this->settings->int(Setting::CustomEmojiMaxCount)]),
                    default => null,
                };
                $images[$key] = EmojiImage::fromUpload((string) $file->get());
            } catch (InvalidEmojiImage $exception) {
                $errors[$key] ??= $exception->getMessage();
            }
        }

        if (array_filter($errors) !== []) {
            throw ValidationException::withMessages(array_filter($errors));
        }

        return $images;
    }

    /**
     * @param  array<string, string>  $names
     * @param  array<string, EmojiImage>  $images
     * @return array<int, CustomEmoji>
     */
    private function store(array $names, array $images): array
    {
        $disk = $this->storage->uploadDisk();
        $written = [];

        $put = function (string $contents, string $extension) use ($disk, &$written): string {
            $path = 'emojis/'.Str::lower((string) Str::ulid()).'.'.$extension;
            $written[] = $path;
            $this->storage->disk($disk)->put($path, $contents);

            return $path;
        };

        try {
            return DB::transaction(function () use ($names, $images, $disk, $put): array {
                $emojis = [];

                foreach ($images as $key => $image) {
                    $emojis[] = $emoji = (new CustomEmoji)->forceFill([
                        'name' => $names[$key],
                        'disk' => $disk,
                        'path' => $put($image->contents, $image->extension),
                        'mime' => $image->mime,
                        'still_path' => $image->still === null ? null : $put($image->still, 'webp'),
                        'width' => $image->width,
                        'height' => $image->height,
                    ]);
                    $emoji->save();
                }

                return $emojis;
            });
        } catch (\Throwable $exception) {
            $this->deleteFiles($disk, $written);

            if (! $exception instanceof FilesystemException) {
                throw $exception;
            }

            // The storage Settings point at storage that doesn't work right now.
            report($exception);

            throw ValidationException::withMessages([(string) array_key_first($names) => __('emojis.storage_failed')]);
        }
    }

    /**
     * @param  array<int, string>  $paths
     */
    private function deleteFiles(string $disk, array $paths): void
    {
        foreach ($paths as $path) {
            rescue(fn () => $this->storage->disk($disk)->delete($path));
        }
    }
}
