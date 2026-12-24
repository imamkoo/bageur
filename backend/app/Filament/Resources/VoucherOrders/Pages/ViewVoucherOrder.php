<?php

namespace App\Filament\Resources\VoucherOrders\Pages;

use App\Filament\Resources\VoucherOrders\VoucherOrderResource;
use App\Models\VoucherOrder;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewVoucherOrder extends ViewRecord
{
    protected static string $resource = VoucherOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('cetak')
                ->label('Cetak voucher')
                ->icon(Heroicon::OutlinedPrinter)
                ->modalWidth('4xl')
                ->modalSubmitAction(false)
                ->modalContent(fn (VoucherOrder $record) => view('filament.vouchers.print', [
                    'vouchers' => $record->vouchers()->orderBy('id')->get(),
                ])),
        ];
    }
}
