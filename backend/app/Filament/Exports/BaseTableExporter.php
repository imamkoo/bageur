<?php

namespace App\Filament\Exports;

use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

abstract class BaseTableExporter extends Exporter
{
    public static function getCompletedNotificationBody(Export $export): string
    {
        return 'Ekspor tabel selesai dan siap diunduh.';
    }
}
