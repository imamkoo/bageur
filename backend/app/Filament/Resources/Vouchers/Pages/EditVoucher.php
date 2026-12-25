<?php

namespace App\Filament\Resources\Vouchers\Pages;

use App\Exceptions\VoucherException;
use App\Filament\Resources\Vouchers\VoucherResource;
use App\Models\Voucher;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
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
                ->visible(fn (Voucher $record): bool => in_array($record->status, [Voucher::STATUS_TERSEDIA, Voucher::STATUS_TERBIT], true))
                ->action(function (Voucher $record, array $data): void {
                    try {
                        $record->markAsCancelled($data['notes'] ?? null);
                    } catch (VoucherException $e) {
                        Notification::make()
                            ->title($e->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Voucher dibatalkan')
                        ->success()
                        ->send();
                }),
            Action::make('resetRedemption')
                ->label('Kembalikan jadi tersedia')
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription('Voucher yang terpakai akan dikembalikan berstatus Terbit (tersedia) dan tautan ke pendaftaran dilepas. Pendaftaran yang sudah ada tidak dihapus.')
                ->visible(fn (Voucher $record): bool => $record->isRedeemed())
                ->action(function (Voucher $record): void {
                    try {
                        $record->resetRedemption();
                    } catch (VoucherException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Voucher dikembalikan jadi tersedia')->success()->send();
                }),
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
