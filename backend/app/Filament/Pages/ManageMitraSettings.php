<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class ManageMitraSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Pengaturan Mitra';

    protected static ?string $title = 'Pengaturan Mitra';

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.manage-mitra-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'min_voucher_qty' => Setting::minVoucherQty(),
            'cashback_per_voucher' => Setting::cashbackPerVoucher(),
        ]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Pembelian voucher Mitra')
                    ->description('Berlaku untuk pesanan baru. Pesanan yang sudah dibuat memakai nominal saat itu.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('min_voucher_qty')
                            ->label('Minimum voucher (Mitra baru)')
                            ->numeric()
                            ->minValue(1)
                            ->required()
                            ->helperText('Jumlah minimum pembelian pertama saat akun Mitra dibuat.'),
                        TextInput::make('cashback_per_voucher')
                            ->label('Cashback per voucher')
                            ->numeric()
                            ->minValue(0)
                            ->required()
                            ->suffix('Rp')
                            ->helperText('Potongan langsung saat checkout. Nominal voucher tetap Rp35.000.'),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Simpan')
                            ->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        Setting::put(Setting::KEY_MIN_VOUCHER_QTY, (int) $data['min_voucher_qty']);
        Setting::put(Setting::KEY_CASHBACK_PER_VOUCHER, (int) $data['cashback_per_voucher']);

        Notification::make()
            ->title('Pengaturan Mitra disimpan.')
            ->success()
            ->send();
    }
}
