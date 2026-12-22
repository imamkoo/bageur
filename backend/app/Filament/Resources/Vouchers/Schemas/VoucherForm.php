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
                        ->options([
                            Voucher::STATUS_TERSEDIA => 'Tersedia',
                            Voucher::STATUS_TERBIT => 'Terbit',
                            Voucher::STATUS_TERPAKAI => 'Terpakai',
                            Voucher::STATUS_BATAL => 'Batal',
                        ])
                        ->default(Voucher::STATUS_TERSEDIA)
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
                        ->searchable(),
                    Select::make('volunteer_id')
                        ->label('Relawan pemegang')
                        ->relationship('volunteer', 'name')
                        ->searchable()
                        ->preload(),
                    Select::make('batch_id')
                        ->label('Batch')
                        ->relationship('batch', 'name')
                        ->searchable()
                        ->preload(),
                    Textarea::make('notes')
                        ->label('Catatan')
                        ->rows(2)
                        ->columnSpanFull(),
                ]),
        ]);
    }
}
