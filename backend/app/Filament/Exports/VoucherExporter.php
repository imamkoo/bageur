<?php

namespace App\Filament\Exports;

use App\Models\Voucher;
use Filament\Actions\Exports\ExportColumn;

class VoucherExporter extends BaseTableExporter
{
    protected static ?string $model = Voucher::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('code')->label('Kode'),
            ExportColumn::make('status')->label('Status'),
            ExportColumn::make('amount')->label('Nominal'),
            ExportColumn::make('price_category_slug')->label('Edisi'),
            ExportColumn::make('volunteer.name')->label('Relawan'),
            ExportColumn::make('used_by_registration.name')->label('Dipakai oleh'),
            ExportColumn::make('used_at')->label('Terpakai'),
            ExportColumn::make('expired_at')->label('Kadaluarsa'),
        ];
    }
}
