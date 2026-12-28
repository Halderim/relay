<?php

use App\Providers\Filament\AdminPanelProvider;
use Illuminate\Support\Facades\File;

test('the chat uses Inter, defined once', function () {
    $css = File::get(resource_path('css/app.css'));

    expect(substr_count($css, '--font-sans:'))->toBe(1)
        ->and($css)->toMatch('/--font-sans:\s*Inter,/')
        ->and(File::get(base_path('vite.config.ts')))->toContain("bunny('Inter'")
        ->not->toContain('Instrument Sans');
});

test('the Admin Panel keeps its built-in Inter, served locally', function () {
    // Setting a font on the panel would switch Filament to the Bunny Fonts CDN.
    expect(File::get((new ReflectionClass(AdminPanelProvider::class))->getFileName()))->not->toContain('->font(');
});
