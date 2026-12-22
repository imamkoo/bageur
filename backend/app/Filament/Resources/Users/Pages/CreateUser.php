<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (filled($data['pin'] ?? null)) {
            $data['volunteer_pin_hash'] = $data['pin'];
        }

        unset($data['pin']);

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->record->volunteer_pin_hash === null) {
            return;
        }

        $this->record->forceFill(['volunteer_approved_at' => now()])->save();
    }
}
