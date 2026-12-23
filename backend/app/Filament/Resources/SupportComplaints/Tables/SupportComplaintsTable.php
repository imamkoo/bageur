<?php

namespace App\Filament\Resources\SupportComplaints\Tables;

use App\Models\SupportComplaint;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class SupportComplaintsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Masuk')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => SupportComplaint::categoryLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        SupportComplaint::CATEGORY_REGISTRATION => 'info',
                        SupportComplaint::CATEGORY_PAYMENT => 'warning',
                        SupportComplaint::CATEGORY_DATA => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Pelapor')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('registration_code')
                    ->label('Kode pendaftaran')
                    ->searchable()
                    ->placeholder('—')
                    ->copyable(),
                TextColumn::make('message')
                    ->label('Pesan')
                    ->limit(60)
                    ->wrap(),
                IconColumn::make('handled_at')
                    ->label('Ditangani')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-clock'),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('Kategori')
                    ->options(SupportComplaint::categoryLabels()),
                TernaryFilter::make('handled_at')
                    ->label('Status penanganan')
                    ->placeholder('Semua')
                    ->trueLabel('Sudah ditangani')
                    ->falseLabel('Belum ditangani')
                    ->nullable(),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('markHandled')
                    ->label('Tandai ditangani')
                    ->icon('heroicon-m-check-circle')
                    ->color('success')
                    ->visible(fn (SupportComplaint $record): bool => ! $record->isHandled())
                    ->action(fn (SupportComplaint $record): bool => $record->update(['handled_at' => now()]))
                    ->successNotificationTitle('Pengaduan ditandai sudah ditangani'),
                Action::make('markUnhandled')
                    ->label('Buka lagi')
                    ->icon('heroicon-m-arrow-uturn-left')
                    ->color('gray')
                    ->visible(fn (SupportComplaint $record): bool => $record->isHandled())
                    ->action(fn (SupportComplaint $record): bool => $record->update(['handled_at' => null]))
                    ->successNotificationTitle('Pengaduan dibuka kembali'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('markHandled')
                        ->label('Tandai ditangani')
                        ->icon('heroicon-m-check-circle')
                        ->color('success')
                        ->action(fn (Collection $records) => $records->each->update(['handled_at' => now()]))
                        ->deselectRecordsAfterCompletion()
                        ->successNotificationTitle('Pengaduan terpilih ditandai sudah ditangani'),
                ]),
            ])
            ->emptyStateHeading('Belum ada pengaduan')
            ->emptyStateDescription('Pengaduan dari halaman Bantuan akan muncul di sini.');
    }
}
