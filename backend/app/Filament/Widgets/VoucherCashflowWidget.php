<?php

namespace App\Filament\Widgets;

use App\Models\Voucher;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

class VoucherCashflowWidget extends StatsOverviewWidget
{
    protected ?string $heading = 'Cashflow Voucher Tunai';

    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $redeemed = Voucher::query()->where('status', Voucher::STATUS_TERPAKAI)->count();

        $linkedCash = (int) DB::table('vouchers')
            ->join('registrations', 'vouchers.used_by_registration_id', '=', 'registrations.id')
            ->where('vouchers.status', Voucher::STATUS_TERPAKAI)
            ->sum('registrations.total_payment');

        $unlinkedCash = (int) Voucher::query()
            ->where('status', Voucher::STATUS_TERPAKAI)
            ->whereNull('used_by_registration_id')
            ->sum('amount');

        $expectedCash = $linkedCash + $unlinkedCash;

        return [
            Stat::make('Voucher Terpakai', number_format($redeemed, 0, ',', '.'))
                ->description('Voucher yang sudah dipakai peserta')
                ->descriptionIcon('heroicon-m-ticket')
                ->color('success'),

            Stat::make('Cash Tunai Diharapkan', 'Rp '.number_format($expectedCash, 0, ',', '.'))
                ->description('Total uang tunai yang harusnya ada dari voucher terpakai')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('primary'),
        ];
    }
}
