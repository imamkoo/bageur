<?php

namespace App\Filament\Exports;

use App\Models\Registration;
use Filament\Actions\Exports\ExportColumn;

class RegistrationExporter extends BaseTableExporter
{
    protected static ?string $model = Registration::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('registration_code')->label('Kode Booking'),
            ExportColumn::make('voucher.code')->label('Kode Voucher'),
            ExportColumn::make('name')->label('Nama'),
            ExportColumn::make('phone_number')->label('WhatsApp'),
            ExportColumn::make('edition')->label('Kategori'),
            ExportColumn::make('education_level')->label('Jenjang'),
            ExportColumn::make('institution_type')->label('Jenis Institusi'),
            ExportColumn::make('payment_status')->label('Status'),
            ExportColumn::make('total_payment')->label('Tagihan'),
        ];
    }
}
