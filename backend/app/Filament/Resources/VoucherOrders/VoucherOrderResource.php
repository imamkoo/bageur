<?php

namespace App\Filament\Resources\VoucherOrders;

use App\Filament\Resources\VoucherOrders\Pages\ListVoucherOrders;
use App\Filament\Resources\VoucherOrders\Pages\ViewVoucherOrder;
use App\Filament\Resources\VoucherOrders\RelationManagers\VouchersRelationManager;
use App\Filament\Resources\VoucherOrders\Schemas\VoucherOrderInfolist;
use App\Filament\Resources\VoucherOrders\Tables\VoucherOrdersTable;
use App\Models\VoucherOrder;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class VoucherOrderResource extends Resource
{
    protected static ?string $model = VoucherOrder::class;

    protected static ?string $navigationLabel = 'Pesanan Voucher';

    protected static ?string $modelLabel = 'pesanan voucher';

    protected static ?string $pluralModelLabel = 'Pesanan Voucher';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return VoucherOrdersTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return VoucherOrderInfolist::configure($schema);
    }

    public static function getRelations(): array
    {
        return [
            VouchersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVoucherOrders::route('/'),
            'view' => ViewVoucherOrder::route('/{record}'),
        ];
    }
}
