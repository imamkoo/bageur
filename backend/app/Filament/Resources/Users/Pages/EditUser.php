<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected bool $mitraPinChanged = false;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->mitraPinChanged = filled($data['pin'] ?? null);

        if ($this->mitraPinChanged) {
            $data['pin_hash'] = $data['pin'];
        }

        unset($data['pin']);

        return $data;
    }

    protected function afterSave(): void
    {
        if (! $this->mitraPinChanged) {
            return;
        }

        $this->record->forceFill([
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
        ])->save();
    }
}
