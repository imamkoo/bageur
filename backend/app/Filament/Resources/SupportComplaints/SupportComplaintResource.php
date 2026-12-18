<?php

namespace App\Filament\Resources\SupportComplaints;

use App\Filament\Resources\SupportComplaints\Pages\ListSupportComplaints;
use App\Filament\Resources\SupportComplaints\Pages\ViewSupportComplaint;
use App\Filament\Resources\SupportComplaints\Schemas\SupportComplaintInfolist;
use App\Filament\Resources\SupportComplaints\Tables\SupportComplaintsTable;
use App\Models\SupportComplaint;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class SupportComplaintResource extends Resource
{
    protected static ?string $model = SupportComplaint::class;

    protected static ?string $navigationLabel = 'Pengaduan bantuan';

    protected static ?string $modelLabel = 'pengaduan';

    protected static ?string $pluralModelLabel = 'Pengaduan bantuan';

    protected static ?string $breadcrumb = 'Pengaduan bantuan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelopeOpen;

    protected static string|\UnitEnum|null $navigationGroup = 'Bantuan';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        $unhandled = SupportComplaint::query()->unhandled()->count();

        return $unhandled > 0 ? (string) $unhandled : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Pengaduan yang belum ditangani';
    }

    public static function table(Table $table): Table
    {
        return SupportComplaintsTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return SupportComplaintInfolist::configure($schema);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSupportComplaints::route('/'),
            'view' => ViewSupportComplaint::route('/{record}'),
        ];
    }
}
