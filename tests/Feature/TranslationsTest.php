<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/**
 * @return array<string, string> every line of a language file, by dotted key
 */
function languageLines(string $path): array
{
    // An empty group such as validation.attributes has no lines.
    return File::exists($path) ? array_filter(Arr::dot(require $path), fn (mixed $line): bool => $line !== []) : [];
}

/**
 * @return array<int, string>
 */
function placeholders(string $line): array
{
    preg_match_all('/:([a-zA-Z_]+)/', $line, $matches);
    $names = array_unique($matches[1]);
    sort($names);

    return $names;
}

test('German has every line English has, with the same placeholders', function (string $group) {
    $english = languageLines(lang_path("en/{$group}.php"));
    $german = languageLines(lang_path("de/{$group}.php"));

    expect(array_keys($german))->toEqualCanonicalizing(array_keys($english));

    foreach ($english as $key => $line) {
        expect(placeholders($german[$key]))->toBe(placeholders($line), "{$group}.{$key}");
        // Plural lines keep the same number of forms.
        expect(substr_count($german[$key], '|'))->toBe(substr_count($line, '|'), "{$group}.{$key}");
    }
})->with(array_map(fn (string $file): string => basename($file, '.php'), glob(__DIR__.'/../../lang/en/*.php')));

test('German covers Laravel\'s own validation, login and password reset lines', function (string $group) {
    $english = languageLines(base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$group}.php"));
    $german = languageLines(lang_path("de/{$group}.php"));

    $missing = array_diff(array_keys(Arr::except($english, ['custom.attribute-name.rule-name'])), array_keys($german));

    expect($missing)->toBe([]);
})->with(['validation', 'auth', 'passwords', 'pagination']);

test('every sentence the app translates with __() has a German line', function () {
    $german = json_decode(File::get(lang_path('de.json')), true, flags: JSON_THROW_ON_ERROR);

    $used = collect(File::allFiles(app_path()))
        ->flatMap(function (SplFileInfo $file): array {
            preg_match_all("/__\\('([^']+)'/", File::get($file->getPathname()), $matches);

            return $matches[1];
        })
        // Group keys look like "chat.loading"; sentences have spaces.
        ->filter(fn (string $key): bool => str_contains($key, ' '))
        ->unique();

    expect($used)->not->toBeEmpty();
    expect($used->reject(fn (string $key): bool => array_key_exists($key, $german))->values()->all())->toBe([]);
});
