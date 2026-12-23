<?php

namespace App\Filament\Exports;

use App\Models\User;
use Filament\Actions\Exports\ExportColumn;

class UserExporter extends BaseTableExporter
{
    protected static ?string $model = User::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name')->label('Nama'),
            ExportColumn::make('email')->label('Email'),
            ExportColumn::make('phone_number')->label('WhatsApp'),
            ExportColumn::make('role')->label('Hak Akses'),
        ];
    }
}
