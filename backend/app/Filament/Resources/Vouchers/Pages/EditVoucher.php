<?php

namespace App\Filament\Resources\Vouchers\Pages;

use App\Filament\Resources\Vouchers\VoucherResource;
use App\Models\Voucher;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditVoucher extends EditRecord
{
    protected static string $resource = VoucherResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('batalkan')
                ->label('Batalkan voucher')
                ->color('danger')
                ->requiresConfirmation()
                ->form([
                    Textarea::make('notes')
                        ->label('Alasan pembatalan')
                        ->rows(2),
                ])
                ->visible(fn (Voucher $record): bool => $record->status !== Voucher::STATUS_BATAL)
                ->action(function (Voucher $record, array $data): void {
                    $record->markAsCancelled($data['notes'] ?? null);

                    Notification::make()
                        ->title('Voucher dibatalkan')
                        ->success()
                        ->send();
                }),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
