<?php

namespace App\Filament\Resources\Vouchers\Schemas;

use App\Models\PriceCategory;
use App\Models\Voucher;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class VoucherForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Voucher')
                ->description('Kode dibuat otomatis (6 karakter, tanpa huruf/angka ambigu) agar relawan mudah mengetik ulang.')
                ->columns(2)
                ->schema([
                    TextInput::make('code')
                        ->label('Kode')
                        ->disabled()
                        ->dehydrated(false)
                        ->helperText('Dibuat otomatis saat voucher dibuat.'),
                    TextInput::make('quantity')
                        ->label('Jumlah voucher')
                        ->numeric()
                        ->default(1)
                        ->minValue(1)
                        ->maxValue(500)
                        ->required()
                        ->visibleOn('create')
                        ->helperText('Sekali simpan membuat sebanyak ini voucher dengan pengaturan sama.'),
                    Select::make('status')
                        ->label('Status')
                        ->options(fn (?Voucher $record): array => array_filter([
                            Voucher::STATUS_TERSEDIA => 'Tersedia',
                            Voucher::STATUS_TERBIT => 'Terbit',
                            Voucher::STATUS_TERPAKAI => $record?->isRedeemed() ? 'Terpakai' : null,
                            Voucher::STATUS_BATAL => 'Batal',
                        ]))
                        ->default(Voucher::STATUS_TERSEDIA)
                        ->disabled(fn (?Voucher $record): bool => $record?->isRedeemed() === true)
                        ->helperText(fn (?Voucher $record): ?string => $record?->isRedeemed()
                            ? 'Voucher sudah terpakai; status dikunci agar tidak bisa dipakai dua kali.'
                            : 'Status "Terpakai" hanya diisi otomatis saat voucher dipakai.')
                        ->required(),
                    TextInput::make('amount')
                        ->label('Nominal (IDR)')
                        ->numeric()
                        ->minValue(0)
                        ->suffix('Rp')
                        ->helperText('Kosongkan agar voucher berlaku untuk semua edisi tanpa batas nominal.'),
                    DateTimePicker::make('expired_at')
                        ->label('Kadaluarsa')
                        ->helperText('Kosongkan jika tidak ada batas waktu.'),
                    Select::make('price_category_slug')
                        ->label('Khusus edisi')
                        ->options(fn (): array => PriceCategory::query()->active()->orderBy('sort_order')->pluck('name', 'slug')->all())
                        ->placeholder('Semua edisi')
                        ->helperText('Opsional. Batasi voucher hanya untuk edisi ini; kosong = semua edisi.')
                        ->searchable(),
                    Select::make('volunteer_id')
                        ->label('Relawan pemegang')
                        ->relationship('volunteer', 'name')
                        ->helperText('Opsional. Relawan yang memegang voucher ini; voucher tampil di halaman /relawan miliknya.')
                        ->searchable()
                        ->preload(),
                    Select::make('batch_id')
                        ->label('Batch')
                        ->relationship('batch', 'name')
                        ->helperText('Opsional. Hanya untuk pengelompokan dan filter laporan; tidak membatasi voucher ke pendaftaran batch itu.')
                        ->searchable()
                        ->preload(),
                    Textarea::make('notes')
                        ->label('Catatan')
                        ->rows(2)
                        ->helperText('Opsional. Catatan internal admin, tidak terlihat peserta.')
                        ->columnSpanFull(),
                ]),
        ]);
    }
}
