<?php

namespace App\Filament\Resources\VoucherOrders\Tables;

use App\Models\VoucherOrder;
use App\Models\VoucherOrderItem;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class VoucherOrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('order_code')
                    ->label('Kode pesanan')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        VoucherOrder::STATUS_MENUNGGU => 'warning',
                        VoucherOrder::STATUS_LUNAS => 'success',
                        VoucherOrder::STATUS_GAGAL => 'danger',
                        VoucherOrder::STATUS_KEDALUWARSA => 'gray',
                        default => 'gray',
                    }),
                TextColumn::make('user.name')
                    ->label('Mitra')
                    ->searchable()
                    ->placeholder('-')
                    ->description(fn (VoucherOrder $record): ?string => $record->user?->phone_number),
                TextColumn::make('quantity')
                    ->label('Jumlah'),
                TextColumn::make('items_summary')
                    ->label('Jenis')
                    ->state(fn (VoucherOrder $record): string => $record->items
                        ->map(fn (VoucherOrderItem $item): string => ($item->categoryName() ?? $item->price_category_slug).' ×'.$item->quantity)
                        ->join(', '))
                    ->placeholder('-'),
                TextColumn::make('total_amount')
                    ->label('Total bayar')
                    ->money('IDR', locale: 'id'),
                TextColumn::make('paid_at')
                    ->label('Dibayar')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        VoucherOrder::STATUS_MENUNGGU => 'Menunggu pembayaran',
                        VoucherOrder::STATUS_LUNAS => 'Lunas',
                        VoucherOrder::STATUS_GAGAL => 'Gagal',
                        VoucherOrder::STATUS_KEDALUWARSA => 'Kedaluwarsa',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
