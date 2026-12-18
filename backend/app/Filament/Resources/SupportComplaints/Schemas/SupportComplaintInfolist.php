<?php

namespace App\Filament\Resources\SupportComplaints\Schemas;

use App\Models\SupportComplaint;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;

class SupportComplaintInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Pelapor')
                    ->description('Identitas dan kanal balasan pengaduan.')
                    ->icon('heroicon-m-user')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name')
                            ->label('Nama pelapor')
                            ->weight(FontWeight::Bold),
                        TextEntry::make('email')
                            ->label('Email')
                            ->copyable()
                            ->url(fn (string $state): string => 'mailto:'.$state),
                        TextEntry::make('registration_code')
                            ->label('Kode pendaftaran')
                            ->placeholder('Tidak dicantumkan')
                            ->copyable(),
                        TextEntry::make('created_at')
                            ->label('Masuk pada')
                            ->dateTime('d M Y H:i'),
                    ]),
                Section::make('Pengaduan')
                    ->icon('heroicon-m-chat-bubble-left-right')
                    ->schema([
                        TextEntry::make('category')
                            ->label('Kategori')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => SupportComplaint::categoryLabels()[$state] ?? $state)
                            ->color(fn (string $state): string => match ($state) {
                                SupportComplaint::CATEGORY_REGISTRATION => 'info',
                                SupportComplaint::CATEGORY_PAYMENT => 'warning',
                                SupportComplaint::CATEGORY_DATA => 'danger',
                                default => 'gray',
                            }),
                        TextEntry::make('message')
                            ->label('Pesan')
                            ->columnSpanFull(),
                    ]),
                Section::make('Penanganan')
                    ->icon('heroicon-m-check-badge')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('handled_at')
                            ->label('Ditandai ditangani')
                            ->dateTime('d M Y H:i')
                            ->placeholder('Belum ditangani'),
                        TextEntry::make('is_handled')
                            ->label('Status')
                            ->state(fn (SupportComplaint $record): string => $record->isHandled() ? 'Sudah ditangani' : 'Belum ditangani')
                            ->badge()
                            ->color(fn (string $state): string => $state === 'Sudah ditangani' ? 'success' : 'warning'),
                    ]),
            ]);
    }
}
