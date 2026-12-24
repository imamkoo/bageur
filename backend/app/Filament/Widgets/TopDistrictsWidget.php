<?php

namespace App\Filament\Widgets;

use App\Models\District;
use App\Models\Registration;
use App\Support\RegistrationIdentity;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class TopDistrictsWidget extends BaseWidget
{
    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('10 Kecamatan dengan Pendaftar Terbanyak')
            ->description('Diurutkan dari total pendaftar aktif. Jumlah batch mengikuti batch yang diikuti pendaftar di kecamatan tersebut.')
            ->query(
                District::query()
                    // selectSub menggantikan daftar kolom default (`*`); id tetap
                    // dibutuhkan Filament untuk kunci baris (getTableRecordKey).
                    ->select('districts.*')
                    ->selectSub(
                        Registration::query()
                            ->whereColumn('registrations.district_id', 'districts.id')
                            ->whereNull('registrations.deleted_at')
                            ->whereIn('registrations.payment_status', RegistrationIdentity::BLOCKING_STATUSES)
                            ->selectRaw('COUNT(*)'),
                        'total_registrations'
                    )
                    ->selectSub(
                        Registration::query()
                            ->whereColumn('registrations.district_id', 'districts.id')
                            ->whereNull('registrations.deleted_at')
                            ->whereIn('registrations.payment_status', RegistrationIdentity::BLOCKING_STATUSES)
                            ->whereUmum()
                            ->selectRaw('COUNT(*)'),
                        'umum_registrations_count'
                    )
                    ->selectSub(
                        Registration::query()
                            ->whereColumn('registrations.district_id', 'districts.id')
                            ->whereNull('registrations.deleted_at')
                            ->whereIn('registrations.payment_status', RegistrationIdentity::BLOCKING_STATUSES)
                            ->whereNonUmum()
                            ->selectRaw('COUNT(*)'),
                        'non_umum_registrations_count'
                    )
                    ->selectSub(
                        Registration::query()
                            ->whereColumn('registrations.district_id', 'districts.id')
                            ->whereNull('registrations.deleted_at')
                            ->whereIn('registrations.payment_status', RegistrationIdentity::BLOCKING_STATUSES)
                            ->whereLegacyOrUnknownLevel()
                            ->selectRaw('COUNT(*)'),
                        'legacy_registrations_count'
                    )
                    // Batch dihitung dari batch yang benar-benar diikuti pendaftar
                    // aktif kecamatan ini, termasuk batch global (VIP/Uji Coba)
                    // yang tidak punya district_id sendiri.
                    ->selectSub(
                        Registration::query()
                            ->join('batches', 'batches.id', '=', 'registrations.batch_id')
                            ->whereColumn('registrations.district_id', 'districts.id')
                            ->whereNull('registrations.deleted_at')
                            ->whereNull('batches.deleted_at')
                            ->whereIn('registrations.payment_status', RegistrationIdentity::BLOCKING_STATUSES)
                            ->selectRaw('COUNT(DISTINCT registrations.batch_id)'),
                        'batches_count'
                    )
                    ->orderByDesc('total_registrations')
                    ->limit(10)
            )
            ->columns([
                TextColumn::make('name')
                    ->label('Kecamatan')
                    ->weight('bold'),
                TextColumn::make('code')
                    ->label('Kode')
                    ->placeholder('-'),
                TextColumn::make('batches_count')
                    ->label('Jumlah Batch')
                    ->numeric()
                    ->badge()
                    ->color('info'),
                TextColumn::make('total_registrations')
                    ->label('Total Pendaftar')
                    ->numeric()
                    ->badge()
                    ->color('success'),
                TextColumn::make('umum_registrations_count')
                    ->label('UMUM')
                    ->numeric()
                    ->badge()
                    ->color('danger'),
                TextColumn::make('non_umum_registrations_count')
                    ->label('Non-UMUM')
                    ->numeric()
                    ->badge()
                    ->color('primary'),
                TextColumn::make('legacy_registrations_count')
                    ->label('Data Lama')
                    ->numeric()
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->paginated(false);
    }
}
