<?php

namespace App\Filament\Resources\Vouchers\Tables;

use App\Filament\Exports\VoucherExporter;
use App\Models\PriceCategory;
use App\Models\Voucher;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class VouchersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['priceCategory', 'mitra', 'usedByRegistration']))
            ->columns([
                TextColumn::make('code')
                    ->label('Kode')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Voucher::statusLabel($state))
                    ->color(fn (string $state): string => match ($state) {
                        Voucher::STATUS_TERSEDIA => 'gray',
                        Voucher::STATUS_TERBIT => 'info',
                        Voucher::STATUS_TERPAKAI => 'success',
                        Voucher::STATUS_BATAL => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('amount')
                    ->label('Nominal')
                    ->money('IDR', locale: 'id'),
                TextColumn::make('priceCategory.name')
                    ->label('Jenis')
                    ->placeholder('-'),
                TextColumn::make('mitra.name')
                    ->label('Mitra')
                    ->placeholder('-'),
                TextColumn::make('usedByRegistration.name')
                    ->label('Dipakai oleh')
                    ->placeholder('-')
                    ->description(fn (Voucher $record): ?string => $record->usedByRegistration?->phone_number)
                    ->toggleable(),
                TextColumn::make('usedByRegistration.registration_code')
                    ->label('Kode Pendaftaran')
                    ->searchable()
                    ->copyable()
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('expired_at')
                    ->label('Kadaluarsa')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-'),
                TextColumn::make('used_at')
                    ->label('Terpakai')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'available' => 'Tersedia',
                        Voucher::STATUS_TERPAKAI => 'Terpakai',
                        Voucher::STATUS_BATAL => 'Batal',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'available' => $query->whereIn('status', [Voucher::STATUS_TERSEDIA, Voucher::STATUS_TERBIT]),
                            Voucher::STATUS_TERPAKAI, Voucher::STATUS_BATAL => $query->where('status', $data['value']),
                            default => $query,
                        };
                    }),
                SelectFilter::make('price_category_slug')
                    ->label('Jenis')
                    ->options(fn (): array => PriceCategory::query()->voucherEligible()->orderBy('sort_order')->pluck('name', 'slug')->all()),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('cetak')
                    ->label('Cetak')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->modalWidth('4xl')
                    ->modalSubmitAction(false)
                    ->modalContent(fn (Voucher $record) => view('filament.vouchers.print', ['vouchers' => [$record]])),
            ])
            ->toolbarActions([
                ExportAction::make()->exporter(VoucherExporter::class),
                BulkAction::make('cetak')
                    ->label('Cetak voucher')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->modalWidth('4xl')
                    ->modalSubmitAction(false)
                    ->modalContent(fn (Collection $records) => view('filament.vouchers.print', ['vouchers' => $records->values()])),
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
