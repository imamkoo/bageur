<?php

namespace App\Filament\Resources\SupportComplaints\Pages;

use App\Filament\Resources\SupportComplaints\SupportComplaintResource;
use App\Models\SupportComplaint;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewSupportComplaint extends ViewRecord
{
    protected static string $resource = SupportComplaintResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('markHandled')
                ->label('Tandai ditangani')
                ->icon('heroicon-m-check-circle')
                ->color('success')
                ->visible(fn (SupportComplaint $record): bool => ! $record->isHandled())
                ->action(fn (SupportComplaint $record): bool => $record->update(['handled_at' => now()]))
                ->successNotificationTitle('Pengaduan ditandai sudah ditangani'),
            Action::make('markUnhandled')
                ->label('Buka lagi')
                ->icon('heroicon-m-arrow-uturn-left')
                ->color('gray')
                ->visible(fn (SupportComplaint $record): bool => $record->isHandled())
                ->action(fn (SupportComplaint $record): bool => $record->update(['handled_at' => null]))
                ->successNotificationTitle('Pengaduan dibuka kembali'),
        ];
    }
}
