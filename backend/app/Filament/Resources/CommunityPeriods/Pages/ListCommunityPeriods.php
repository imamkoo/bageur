<?php

namespace App\Filament\Resources\CommunityPeriods\Pages;

use App\Filament\Resources\CommunityPeriods\CommunityPeriodResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCommunityPeriods extends ListRecords
{
    protected static string $resource = CommunityPeriodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
