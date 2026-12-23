<?php

namespace App\Filament\Resources\Users;

use App\Filament\Exports\UserExporter;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\ExportAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->required(),
                TextInput::make('email')->email()->required(),
                TextInput::make('phone_number')->tel(),
                Select::make('role')
                    ->options([
                        'admin' => 'Administrator',
                        'volunteer' => 'Relawan',
                        'buyer' => 'Pendaftar',
                    ])->required(),
                FileUpload::make('avatar')
                    ->image()
                    ->avatar()
                    ->directory('avatars'),
                TextInput::make('password')
                    ->password()
                    ->dehydrated(fn ($state) => filled($state))
                    ->required(fn (string $context): bool => $context === 'create'),
                TextInput::make('pin')
                    ->label('PIN relawan')
                    ->password()
                    ->revealable()
                    ->minLength(4)
                    ->maxLength(10)
                    ->dehydrated(fn ($state) => filled($state))
                    ->helperText('Opsional. PIN untuk relawan masuk ke halaman /relawan (bukan panel admin). Kosongkan jika tidak diubah; PIN baru juga membuka kunci setelah 5 kali salah.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->columns([
                ImageColumn::make('avatar')
                    ->circular(),
                TextColumn::make('name')
                    ->label('Nama Lengkap')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->copyable(), // Admin bisa klik untuk copy email
                TextColumn::make('phone_number')
                    ->label('WhatsApp')
                    ->icon('heroicon-o-chat-bubble-left-right') // Ikon WA
                    ->searchable(),
                TextColumn::make('role')
                    ->label('Hak Akses')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'admin' => 'danger',
                        'volunteer' => 'warning',
                        'buyer' => 'gray',
                        default => 'gray',
                    }),
            ])
            ->toolbarActions([
                ExportAction::make()->exporter(UserExporter::class),
                BulkAction::make('cetak')
                    ->label('Cetak / PDF')
                    ->icon('heroicon-m-printer')
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false)
                    ->modalContent(fn (Collection $records) => view('filament.print.generic', [
                        'records' => $records->values(),
                        'columns' => ['name', 'email', 'phone_number', 'role'],
                    ])),
            ]);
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
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
