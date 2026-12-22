<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected bool $volunteerPinChanged = false;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('setujuiRelawan')
                ->label('Setujui relawan')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->record->volunteer_pin_hash !== null
                    && $this->record->volunteer_approved_at === null)
                ->action(function (): void {
                    $this->record->forceFill(['volunteer_approved_at' => now()])->save();
                }),
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->volunteerPinChanged = filled($data['pin'] ?? null);

        if ($this->volunteerPinChanged) {
            $data['volunteer_pin_hash'] = $data['pin'];
        }

        unset($data['pin']);

        return $data;
    }

    protected function afterSave(): void
    {
        if (! $this->volunteerPinChanged) {
            return;
        }

        $this->record->forceFill([
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
            'volunteer_approved_at' => now(),
        ])->save();
    }
}
