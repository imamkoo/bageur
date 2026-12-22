<?php

namespace App\Filament\Resources\PriceCategories\Schemas;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class PriceCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Kategori harga')
                ->description('Slug dipakai API pendaftaran (contoh: reguler, vip). Untuk kategori baru, sesuaikan juga formulir publik bila perlu.')
                ->schema([
                    TextInput::make('slug')
                        ->label('Slug')
                        ->required()
                        ->maxLength(32)
                        ->regex('/^[a-z0-9_]+$/')
                        ->helperText('Huruf kecil, angka, dan underscore. Harus unik.')
                        ->live()
                        ->unique(table: 'price_categories', column: 'slug', ignoreRecord: true),
                    TextInput::make('name')
                        ->label('Nama tampilan')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('amount')
                        ->label('Harga (IDR)')
                        ->numeric()
                        ->required()
                        ->minValue(0)
                        ->suffix('Rp'),
                    TextInput::make('sort_order')
                        ->label('Urutan')
                        ->numeric()
                        ->default(0)
                        ->required(),
                    Toggle::make('is_active')
                        ->label('Aktif')
                        ->default(true),
                    Toggle::make('requires_pin')
                        ->label('Perlu PIN')
                        ->helperText('Jika aktif, kategori hanya bisa dipilih setelah PIN benar.'),
                    TextInput::make('access_pin')
                        ->label('PIN akses')
                        ->password()
                        ->revealable()
                        ->maxLength(64)
                        ->formatStateUsing(fn (): ?string => null)
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->helperText('Kosongkan jika tidak ingin mengubah. PIN disimpan sebagai hash dan tidak bisa dilihat lagi.'),
                ]),
            Section::make('Konten paket')
                ->description('Teks ini tampil di halaman pendaftaran publik. Harga tetap diambil dari kolom Harga.')
                ->schema([
                    Textarea::make('description')
                        ->label('Deskripsi paket')
                        ->rows(3)
                        ->maxLength(1000),
                    Repeater::make('benefits')
                        ->label('Manfaat ("Yang Anda dapatkan")')
                        ->simple(
                            TextInput::make('value')
                                ->label('Manfaat')
                                ->required(),
                        )
                        ->addActionLabel('Tambah manfaat')
                        ->itemNumbers()
                        ->reorderable()
                        ->helperText('Satu baris per manfaat. Urutan mengikuti urutan list.'),
                ]),
            Section::make('Undangan VIP')
                ->description('Hanya dipakai panel undangan pada paket VIP.')
                ->visible(fn (Get $get): bool => $get('slug') === 'vip')
                ->schema([
                    TextInput::make('invitation.kicker')
                        ->label('Kicker')
                        ->maxLength(255),
                    TextInput::make('invitation.title')
                        ->label('Judul')
                        ->maxLength(255),
                    Textarea::make('invitation.description')
                        ->label('Deskripsi undangan')
                        ->rows(3)
                        ->maxLength(1000),
                    Repeater::make('invitation.notes')
                        ->label('Catatan undangan')
                        ->simple(
                            TextInput::make('value')
                                ->label('Catatan')
                                ->required(),
                        )
                        ->addActionLabel('Tambah catatan')
                        ->itemNumbers()
                        ->reorderable()
                        ->helperText('Satu baris per catatan.'),
                ]),
        ]);
    }
}
