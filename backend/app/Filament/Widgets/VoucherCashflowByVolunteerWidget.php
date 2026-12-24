<?php

namespace App\Filament\Widgets;

use App\Models\Voucher;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Model;

class VoucherCashflowByVolunteerWidget extends TableWidget
{
    /**
     * @param  Model|array<string, mixed>  $record
     */
    public function getTableRecordKey(Model|array $record): string
    {
        if (is_array($record)) {
            return (string) ($record['record_key'] ?? '');
        }

        return (string) ($record->getAttribute('record_key') ?? $record->getKey());
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Cashflow per Relawan')
            ->query(
                Voucher::query()
                    ->selectRaw('COALESCE(vouchers.volunteer_id, 0) as record_key')
                    ->selectRaw('vouchers.volunteer_id as volunteer_id')
                    ->selectRaw('MAX(users.name) as volunteer_name')
                    ->selectRaw("SUM(CASE WHEN vouchers.status IN ('tersedia', 'terbit') THEN 1 ELSE 0 END) as voucher_tersisa")
                    ->selectRaw("SUM(CASE WHEN vouchers.status = 'terpakai' THEN 1 ELSE 0 END) as voucher_terpakai")
                    ->selectRaw("SUM(CASE WHEN vouchers.status = 'terpakai' THEN COALESCE(registrations.total_payment, vouchers.amount) ELSE 0 END) as voucher_uang")
                    ->leftJoin('users', 'vouchers.volunteer_id', '=', 'users.id')
                    ->leftJoin('registrations', 'vouchers.used_by_registration_id', '=', 'registrations.id')
                    ->groupBy('vouchers.volunteer_id')
            )
            ->columns([
                TextColumn::make('volunteer_name')
                    ->label('Relawan')
                    ->placeholder('Tanpa relawan'),
                TextColumn::make('voucher_tersisa')
                    ->label('Voucher Tersisa')
                    ->description('Tersedia + terbit'),
                TextColumn::make('voucher_terpakai')
                    ->label('Voucher Terpakai'),
                TextColumn::make('voucher_uang')
                    ->label('Uang Tunai')
                    ->money('IDR', locale: 'id'),
            ])
            ->paginated([10, 25, 50])
            ->defaultKeySort(false)
            ->defaultSort('voucher_uang', 'desc');
    }
}
