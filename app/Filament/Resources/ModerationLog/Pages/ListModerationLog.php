<?php

namespace App\Filament\Resources\ModerationLog\Pages;

use App\Filament\Resources\ModerationLog\ModerationLogResource;
use Filament\Resources\Pages\ListRecords;

class ListModerationLog extends ListRecords
{
    protected static string $resource = ModerationLogResource::class;
}
