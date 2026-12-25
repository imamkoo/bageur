<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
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

class ManageInformationSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInformationCircle;

    protected static ?string $navigationLabel = 'Pengaturan Informasi';

    protected static ?string $title = 'Pengaturan Informasi';

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.manage-information-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'writing_guide' => Setting::writingGuide(),
            'program_stages' => Setting::programStages(),
            'tutorial_videos' => Setting::tutorialVideos(),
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
                Section::make('Tata cara penulisan mushaf')
                    ->description('Langkah yang tampil di halaman Bantuan & Informasi, berurutan dari atas.')
                    ->schema([
                        Repeater::make('writing_guide')
                            ->hiddenLabel()
                            ->schema([
                                TextInput::make('title')
                                    ->label('Judul langkah')
                                    ->required()
                                    ->maxLength(120),
                                Textarea::make('body')
                                    ->label('Isi')
                                    ->required()
                                    ->rows(3)
                                    ->maxLength(1000),
                            ])
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                            ->addActionLabel('Tambah langkah')
                            ->reorderable()
                            ->defaultItems(0),
                    ]),
                Section::make('Tahapan pelaksanaan program')
                    ->description('Alur program yang tampil di halaman Bantuan & Informasi.')
                    ->schema([
                        Repeater::make('program_stages')
                            ->hiddenLabel()
                            ->schema([
                                TextInput::make('title')
                                    ->label('Judul tahap')
                                    ->required()
                                    ->maxLength(120),
                                Textarea::make('body')
                                    ->label('Isi')
                                    ->required()
                                    ->rows(3)
                                    ->maxLength(1000),
                            ])
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                            ->addActionLabel('Tambah tahap')
                            ->reorderable()
                            ->defaultItems(0),
                    ]),
                Section::make('Video tutorial')
                    ->description('Tempel tautan YouTube. Video tampil sebagai kartu di halaman Bantuan & Informasi.')
                    ->schema([
                        Repeater::make('tutorial_videos')
                            ->hiddenLabel()
                            ->schema([
                                TextInput::make('title')
                                    ->label('Judul video')
                                    ->required()
                                    ->maxLength(120),
                                TextInput::make('url')
                                    ->label('Tautan YouTube')
                                    ->required()
                                    ->url()
                                    ->rules(['regex:/(?:youtube\.com|youtu\.be)/i'])
                                    ->placeholder('https://www.youtube.com/watch?v=...')
                                    ->helperText('Boleh bentuk watch, youtu.be, shorts, atau embed.'),
                            ])
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                            ->addActionLabel('Tambah video')
                            ->reorderable()
                            ->defaultItems(0),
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

        Setting::putJson(Setting::KEY_SUPPORT_WRITING_GUIDE, $data['writing_guide'] ?? []);
        Setting::putJson(Setting::KEY_SUPPORT_PROGRAM_STAGES, $data['program_stages'] ?? []);
        Setting::putJson(Setting::KEY_SUPPORT_TUTORIAL_VIDEOS, $data['tutorial_videos'] ?? []);

        Notification::make()
            ->title('Pengaturan Informasi disimpan.')
            ->success()
            ->send();
    }
}
