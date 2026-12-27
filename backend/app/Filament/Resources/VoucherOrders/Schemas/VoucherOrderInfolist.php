<?php

namespace App\Filament\Resources\VoucherOrders\Schemas;

use App\Models\VoucherOrder;
use App\Models\VoucherOrderItem;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;

class VoucherOrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Pesanan')
                    ->icon('heroicon-m-shopping-bag')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('order_code')
                            ->label('Kode pesanan')
                            ->weight(FontWeight::Bold)
                            ->copyable(),
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                VoucherOrder::STATUS_MENUNGGU => 'Menunggu pembayaran',
                                VoucherOrder::STATUS_LUNAS => 'Lunas',
                                VoucherOrder::STATUS_GAGAL => 'Gagal',
                                VoucherOrder::STATUS_KEDALUWARSA => 'Kedaluwarsa',
                                default => $state,
                            })
                            ->color(fn (string $state): string => match ($state) {
                                VoucherOrder::STATUS_MENUNGGU => 'warning',
                                VoucherOrder::STATUS_LUNAS => 'success',
                                VoucherOrder::STATUS_GAGAL => 'danger',
                                default => 'gray',
                            }),
                        TextEntry::make('user.name')
                            ->label('Mitra')
                            ->placeholder('-'),
                        TextEntry::make('user.phone_number')
                            ->label('Nomor HP')
                            ->placeholder('-'),
                        TextEntry::make('created_at')
                            ->label('Dibuat')
                            ->dateTime('d M Y H:i'),
                        TextEntry::make('paid_at')
                            ->label('Dibayar')
                            ->dateTime('d M Y H:i')
                            ->placeholder('Belum dibayar'),
                        TextEntry::make('expires_at')
                            ->label('Batas bayar')
                            ->dateTime('d M Y H:i')
                            ->placeholder('-'),
                        TextEntry::make('midtrans_transaction_id')
                            ->label('ID transaksi Midtrans')
                            ->placeholder('-')
                            ->copyable(),
                    ]),
                Section::make('Rincian')
                    ->icon('heroicon-m-banknotes')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('quantity')
                            ->label('Jumlah voucher'),
                        TextEntry::make('total_amount')
                            ->label('Total dibayar')
                            ->money('IDR', locale: 'id')
                            ->weight(FontWeight::Bold),
                        RepeatableEntry::make('items')
                            ->label('Rincian jenis')
                            ->schema([
                                TextEntry::make('priceCategory.name')
                                    ->label('Jenis')
                                    ->placeholder('-'),
                                TextEntry::make('quantity')
                                    ->label('Jumlah'),
                                TextEntry::make('unit_price')
                                    ->label('Harga')
                                    ->money('IDR', locale: 'id'),
                                TextEntry::make('cashback_per_voucher')
                                    ->label('Cashback')
                                    ->money('IDR', locale: 'id'),
                                TextEntry::make('subtotal')
                                    ->label('Subtotal')
                                    ->state(fn (VoucherOrderItem $record): int => $record->subtotal())
                                    ->money('IDR', locale: 'id'),
                            ])
                            ->columns(5)
                            ->columnSpanFull(),
                        TextEntry::make('notes')
                            ->label('Catatan')
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
