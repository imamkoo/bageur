<?php

namespace App\Filament\Resources\RegistrationCampaigns\Pages;

use App\Filament\Resources\RegistrationCampaigns\RegistrationCampaignResource;
use Filament\Resources\Pages\ListRecords;

class ListRegistrationCampaigns extends ListRecords
{
    protected static string $resource = RegistrationCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
