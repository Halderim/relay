<?php

namespace App\Translations;

use Illuminate\Support\Facades\File;

/**
 * The app's own translation files (lang/{locale}/*.php), keyed by file name,
 * so the Vue client can look up "group.key" with t() just like __() does.
 */
class ClientTranslations
{
    /** Laravel's own groups: validation and auth messages are rendered on the server. */
    private const SERVER_ONLY = ['validation', 'auth', 'passwords', 'pagination'];

    /**
     * @return array<string, array<mixed>>
     */
    public function forLocale(string $locale): array
    {
        $directory = lang_path($locale);

        if (! File::isDirectory($directory)) {
            return [];
        }

        $translations = [];

        foreach (File::files($directory) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $group = $file->getFilenameWithoutExtension();

            if (in_array($group, self::SERVER_ONLY, true)) {
                continue;
            }
            $lines = trans($group, [], $locale);

            if (is_array($lines)) {
                $translations[$group] = $lines;
            }
        }

        return $translations;
    }
}
