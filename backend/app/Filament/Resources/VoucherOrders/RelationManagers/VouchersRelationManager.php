<?php

namespace App\Filament\Resources\VoucherOrders\RelationManagers;

use App\Models\Voucher;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class VouchersRelationManager extends RelationManager
{
    protected static string $relationship = 'vouchers';

    protected static ?string $title = 'Voucher';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('code')
            ->stackedOnMobile()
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
                TextColumn::make('priceCategory.name')
                    ->label('Jenis')
                    ->placeholder('-'),
                TextColumn::make('usedByRegistration.name')
                    ->label('Dipakai oleh')
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i'),
            ]);
    }
}
