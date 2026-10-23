<?php

namespace App\Translations;

use Illuminate\Support\Facades\File;

/**
 * The app's own translation files (lang/{locale}/*.php), keyed by file name,
 * so the Vue client can look up "group.key" with t() just like __() does.
 */
class ClientTranslations
{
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
            $lines = trans($group, [], $locale);

            if (is_array($lines)) {
                $translations[$group] = $lines;
            }
        }

        return $translations;
    }
}
