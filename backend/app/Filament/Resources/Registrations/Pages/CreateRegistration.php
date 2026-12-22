<?php

namespace App\Filament\Resources\Registrations\Pages;

use App\Exceptions\DuplicateRegistrationException;
use App\Filament\Resources\Registrations\RegistrationResource;
use App\Services\RegistrationService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateRegistration extends CreateRecord
{
    protected static string $resource = RegistrationResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            // Panggil Service Utama untuk memproses pendaftaran & penentuan buku
            return RegistrationService::register($data);
        } catch (DuplicateRegistrationException $exception) {
            // Resource form memakai state path `data`, jadi error ditempel di
            // field nama agar terlihat admin.
            throw ValidationException::withMessages([
                'data.name' => [$exception->getMessage()],
            ]);
        }
    }
}
