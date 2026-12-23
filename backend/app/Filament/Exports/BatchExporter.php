<?php

namespace App\Filament\Exports;

use App\Models\Batch;
use Filament\Actions\Exports\ExportColumn;

class BatchExporter extends BaseTableExporter
{
    protected static ?string $model = Batch::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('batch_number')->label('Jilid'),
            ExportColumn::make('name')->label('Nama Batch'),
            ExportColumn::make('district.name')->label('Kecamatan'),
            ExportColumn::make('institution_type')->label('Jenis Institusi'),
            ExportColumn::make('education_level')->label('Jenjang'),
            ExportColumn::make('max_capacity')->label('Kapasitas'),
        ];
    }
}
