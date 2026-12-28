<?php

use Illuminate\Support\Facades\File;

test('native form controls follow the dark theme', function () {
    // Without it, a select's list stays white while its text turns white (ticket 41).
    $css = File::get(resource_path('css/app.css'));

    expect($css)->toMatch('/\.dark\s*\{[^}]*color-scheme:\s*dark;/')
        ->and($css)->toMatch('/:root\s*\{[^}]*color-scheme:\s*light;/')
        ->and($css)->toMatch('/option,\s*optgroup\s*\{\s*@apply bg-popover text-popover-foreground;/');
});
