<?php

namespace App\Filament\Resources\RegistrationCampaigns;

use App\Filament\Resources\RegistrationCampaigns\Pages\ListRegistrationCampaigns;
use App\Models\Registration;
use App\Models\RegistrationCampaignCloseOperation;
use App\Models\RegistrationCampaignNotification;
use App\Models\RegistrationCampaignState;
use App\Services\Campaign\RegistrationCampaignService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class RegistrationCampaignResource extends Resource
{
    protected static ?string $model = RegistrationCampaignState::class;

    protected static ?string $navigationLabel = 'Kampanye Pendaftaran';

    protected static ?string $modelLabel = 'kampanye pendaftaran';

    protected static ?string $pluralModelLabel = 'Kampanye Pendaftaran';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        RegistrationCampaignState::current();

        return parent::getEloquentQuery()
            ->where('key', RegistrationCampaignState::GLOBAL_KEY);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('is_open')
                    ->label('Status Pendaftaran')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Dibuka' : 'Ditutup')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
                TextColumn::make('pending_payments')
                    ->label('Pembayaran Pending')
                    ->state(fn (): int => Registration::query()->where('payment_status', 'pending')->count()),
                TextColumn::make('queued_notifications')
                    ->label('Notifikasi Tertunda')
                    ->state(fn (): int => RegistrationCampaignNotification::query()->where('status', 'queued')->count())
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray'),
                TextColumn::make('late_settlements')
                    ->label('Perlu Tinjauan')
                    ->state(fn (): int => Registration::query()->where('payment_status', 'payment_exception_needs_review')->count())
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray'),
                TextColumn::make('close_status')
                    ->label('Operasi Terakhir')
                    ->state(function (): string {
                        $operation = RegistrationCampaignCloseOperation::query()->latest('id')->first();

                        return $operation === null
                            ? 'Belum ada'
                            : sprintf('%s (%d/%d dibatalkan)', ucfirst($operation->status), $operation->canceled_count, $operation->total_count);
                    }),
                TextColumn::make('opened_at')
                    ->label('Dibuka')
                    ->dateTime('d M Y H:i')
                    ->placeholder('—'),
                TextColumn::make('closed_at')
                    ->label('Ditutup')
                    ->dateTime('d M Y H:i')
                    ->placeholder('—'),
            ])
            ->paginated(false)
            ->recordActions([
                Action::make('close_campaign')
                    ->label('Tutup Pendaftaran')
                    ->icon('heroicon-m-lock-closed')
                    ->color('danger')
                    ->visible(fn (RegistrationCampaignState $record): bool => $record->isOpen())
                    ->requiresConfirmation()
                    ->modalHeading('Tutup seluruh pendaftaran?')
                    ->modalDescription('Pendaftaran baru akan ditolak. Semua pembayaran pending dibatalkan dan notifikasi WhatsApp dicatat untuk dikirim setelah integrasi tersedia.')
                    ->action(function (): void {
                        try {
                            $operation = app(RegistrationCampaignService::class)->close(auth()->user());
                            Notification::make()
                                ->title('Pendaftaran ditutup')
                                ->body(sprintf('%d pembayaran dibatalkan dari %d transaksi pending.', $operation->canceled_count, $operation->total_count))
                                ->success()
                                ->send();
                        } catch (\Throwable $exception) {
                            Notification::make()
                                ->title('Penutupan belum selesai')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('retry_close_campaign')
                    ->label('Lanjutkan Pembatalan')
                    ->icon('heroicon-m-arrow-path')
                    ->color('warning')
                    ->visible(function (): bool {
                        return ! RegistrationCampaignState::current()->isOpen()
                            && RegistrationCampaignCloseOperation::query()
                                ->whereIn('status', ['pending', 'processing', 'failed'])
                                ->exists();
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Lanjutkan pembatalan transaksi pending?')
                    ->action(function (): void {
                        try {
                            $operation = app(RegistrationCampaignService::class)->retryClose(auth()->user());
                            Notification::make()
                                ->title('Operasi pembatalan diproses ulang')
                                ->body(sprintf('Status: %s; %d/%d transaksi dibatalkan.', $operation->status, $operation->canceled_count, $operation->total_count))
                                ->success()
                                ->send();
                        } catch (\Throwable $exception) {
                            Notification::make()
                                ->title('Operasi pembatalan gagal')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('reopen_campaign')
                    ->label('Buka Kembali Pendaftaran')
                    ->icon('heroicon-m-lock-open')
                    ->color('success')
                    ->visible(fn (RegistrationCampaignState $record): bool => ! $record->isOpen())
                    ->requiresConfirmation()
                    ->modalHeading('Buka kembali pendaftaran?')
                    ->modalDescription('Transaksi yang sudah dibatalkan tetap batal. Peserta harus mendaftar ulang. Periode komunitas perlu dibuka kembali secara terpisah agar pendaftaran komunitas diterima kembali.')
                    ->action(function (): void {
                        app(RegistrationCampaignService::class)->reopen(auth()->user());
                        Notification::make()
                            ->title('Pendaftaran dibuka kembali')
                            ->success()
                            ->send();
                    }),
                Action::make('review_notifications')
                    ->label('Notifikasi Tertunda')
                    ->icon('heroicon-m-bell-alert')
                    ->color('warning')
                    ->visible(fn (): bool => RegistrationCampaignNotification::query()->where('status', 'queued')->exists())
                    ->modalHeading('Notifikasi WhatsApp yang menunggu pengiriman')
                    ->modalDescription(function (): string {
                        return RegistrationCampaignNotification::query()
                            ->where('status', 'queued')
                            ->latest('id')
                            ->limit(20)
                            ->get()
                            ->map(fn (RegistrationCampaignNotification $notification): string => sprintf(
                                '%s — %s (%s)',
                                $notification->recipient,
                                $notification->event_type,
                                $notification->queued_at?->format('d M Y H:i') ?? 'belum dijadwalkan',
                            ))
                            ->implode("\n");
                    })
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
                Action::make('review_late_settlements')
                    ->label('Tinjau Pembayaran Terlambat')
                    ->icon('heroicon-m-magnifying-glass')
                    ->color('danger')
                    ->visible(fn (): bool => Registration::query()->where('payment_status', 'payment_exception_needs_review')->exists())
                    ->modalHeading('Pembayaran sukses setelah pembatalan')
                    ->modalDescription(function (): string {
                        return Registration::query()
                            ->where('payment_status', 'payment_exception_needs_review')
                            ->latest('id')
                            ->limit(20)
                            ->get()
                            ->map(fn (Registration $registration): string => sprintf(
                                '%s — %s (%s)',
                                $registration->registration_code ?? 'tanpa kode',
                                $registration->name,
                                $registration->phone_number,
                            ))
                            ->implode("\n");
                    })
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRegistrationCampaigns::route('/'),
        ];
    }
}
