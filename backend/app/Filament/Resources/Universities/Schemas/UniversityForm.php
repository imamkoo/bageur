<?php

namespace App\Filament\Resources\Universities\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UniversityForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Kampus')
                    ->description('Detail universitas di wilayah Kota Bandung')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Universitas')
                            ->required()
                            ->maxLength(255),
                        Select::make('type')
                            ->label('Kategori')
                            ->options([
                                'PTN' => 'Negeri (PTN)',
                                'PTS' => 'Swasta (PTS)',
                            ])
                            ->required(),
                        TextInput::make('city')
                            ->label('Kota/Wilayah')
                            ->default('Bandung')
                            ->required(),
                        TextInput::make('province')
                            ->label('Provinsi')
                            ->maxLength(255),
                    ])->columns(2),
            ]);
    }
}
