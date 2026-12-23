<?php

namespace App\Filament\Resources\CommunityPeriods;

use App\Filament\Resources\CommunityPeriods\Pages\CreateCommunityPeriod;
use App\Filament\Resources\CommunityPeriods\Pages\EditCommunityPeriod;
use App\Filament\Resources\CommunityPeriods\Pages\ListCommunityPeriods;
use App\Models\CommunityPeriod;
use App\Services\Communities\CommunityPeriodFinalizer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CommunityPeriodResource extends Resource
{
    protected static ?string $model = CommunityPeriod::class;

    protected static ?string $navigationLabel = 'Periode Komunitas';

    protected static ?string $modelLabel = 'periode komunitas';

    protected static ?string $pluralModelLabel = 'Periode Komunitas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|\UnitEnum|null $navigationGroup = 'Data Utama';

    protected static ?int $navigationSort = 5;

    public static function canAccess(): bool
    {
        return (bool) config('communities.enabled', false);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nama Periode')
                ->required()
                ->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Periode')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'open' => 'success',
                        'closing' => 'warning',
                        'frozen' => 'info',
                        'finalized' => 'gray',
                        default => 'danger',
                    }),
                TextColumn::make('latest_generation')
                    ->label('Generasi')
                    ->state(fn (CommunityPeriod $record): string => (string) ($record->snapshots()->max('generation') ?? '—')),
                TextColumn::make('allocations_count')
                    ->label('Alokasi')
                    ->state(fn (CommunityPeriod $record): int => $record->allocations()->count()),
                TextColumn::make('closed_at')
                    ->label('Ditutup')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('finalized_at')
                    ->label('Finalisasi')
                    ->dateTime()
                    ->sortable(),
            ])
            ->paginated(false)
            ->recordActions([
                Action::make('review_unresolved_payments')
                    ->label('Tinjau Pembayaran')
                    ->icon('heroicon-m-magnifying-glass')
                    ->color('warning')
                    ->visible(fn (?CommunityPeriod $record): bool => (bool) $record?->unresolvedEnrollments()->exists())
                    ->modalHeading('Pembayaran yang perlu ditinjau')
                    ->modalDescription(fn (?CommunityPeriod $record): string => (string) ($record?->unresolvedEnrollments()
                        ->with('registration:id,payment_status')
                        ->orderBy('id')
                        ->get()
                        ->map(fn ($enrollment): string => sprintf(
                            'Pendaftaran #%d — pembayaran: %s; rekonsiliasi: %s',
                            $enrollment->registration_id,
                            $enrollment->registration?->payment_status ?? 'tidak ditemukan',
                            $enrollment->reconciliation_status ?? 'belum direkonsiliasi',
                        ))
                        ->implode("\n") ?? ''))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
                Action::make('close_period')
                    ->label('Tutup Periode')
                    ->icon('heroicon-m-lock-closed')
                    ->color('warning')
                    ->visible(fn (?CommunityPeriod $record): bool => $record?->status === 'open')
                    ->requiresConfirmation()
                    ->modalHeading('Tutup pendaftaran periode komunitas?')
                    ->modalDescription('Periode akan beralih ke status closing. Tidak ada pendaftaran atau order baru yang diterima.')
                    ->action(function (CommunityPeriod $record): void {
                        app(CommunityPeriodFinalizer::class)->beginClose($record, (int) auth()->id());
                        Notification::make()
                            ->title('Periode komunitas berhasil ditutup')
                            ->success()
                            ->send();
                    }),
                Action::make('reopen_period')
                    ->label('Buka Kembali')
                    ->icon('heroicon-m-lock-open')
                    ->color('success')
                    ->visible(fn (?CommunityPeriod $record): bool => in_array($record?->status, ['closing', 'frozen', 'finalized'], true))
                    ->requiresConfirmation()
                    ->modalHeading('Buka kembali periode komunitas?')
                    ->modalDescription('Peserta baru akan masuk ke kelompok komunitas x edisi yang sama. Finalisasi berikutnya membuat generasi snapshot baru tanpa mengubah halaman yang sudah dialokasikan.')
                    ->action(function (CommunityPeriod $record): void {
                        try {
                            app(CommunityPeriodFinalizer::class)->reopen($record);
                            Notification::make()
                                ->title('Periode komunitas dibuka kembali')
                                ->success()
                                ->send();
                        } catch (\Throwable $exception) {
                            Notification::make()
                                ->title('Periode belum dapat dibuka')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('finalize_period')
                    ->label('Finalisasi')
                    ->icon('heroicon-m-check-badge')
                    ->color('success')
                    ->visible(fn (?CommunityPeriod $record): bool => in_array($record?->status, ['closing', 'frozen'], true))
                    ->requiresConfirmation()
                    ->modalHeading('Finalisasi alokasi mushaf komunitas?')
                    ->modalDescription('Seluruh pembayaran sukses akan dibekukan dan dialokasikan menjadi kelompok mushaf penuh 603 atau fallback Umum.')
                    ->action(function (CommunityPeriod $record): void {
                        try {
                            app(CommunityPeriodFinalizer::class)->finalize($record, (int) auth()->id());
                            Notification::make()
                                ->title('Finalisasi periode berhasil diselesaikan')
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Finalisasi belum dapat diselesaikan')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCommunityPeriods::route('/'),
            'create' => CreateCommunityPeriod::route('/create'),
            'edit' => EditCommunityPeriod::route('/{record}/edit'),
        ];
    }
}
