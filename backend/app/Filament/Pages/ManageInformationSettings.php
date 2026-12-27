<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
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
            'writing_technique' => Setting::writingTechnique(),
            'registration_stages' => Setting::registrationStages(),
            'mitra_join_stages' => Setting::mitraJoinStages(),
            'mitra_voucher_stages' => Setting::mitraVoucherStages(),
            'tutorial_videos' => Setting::tutorialVideos(),
        ]);
    }

    /**
     * Field satu tahap: judul, isi, video Browser, dan video HP.
     *
     * @return array<int, Component>
     */
    private function stageFields(string $directory): array
    {
        return [
            TextInput::make('title')
                ->label('Judul tahap')
                ->required()
                ->maxLength(120),
            Textarea::make('body')
                ->label('Isi')
                ->required()
                ->rows(3)
                ->maxLength(1000),
            FileUpload::make('video_browser')
                ->label('Video Browser (landscape)')
                ->helperText('MP4 atau WebM. Opsional; bila kosong memakai video bawaan.')
                ->acceptedFileTypes(['video/mp4', 'video/webm'])
                ->disk('public')
                ->directory($directory)
                ->maxSize(102400),
            FileUpload::make('video_hp')
                ->label('Video HP (portrait)')
                ->helperText('MP4 atau WebM. Opsional; bila kosong memakai video bawaan.')
                ->acceptedFileTypes(['video/mp4', 'video/webm'])
                ->disk('public')
                ->directory($directory)
                ->maxSize(102400),
        ];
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
                                    ->maxLength(120)
                                    ->live(onBlur: true),
                                Textarea::make('body')
                                    ->label('Isi')
                                    ->required()
                                    ->rows(3)
                                    ->maxLength(1000),
                                ViewField::make('image_preview')
                                    ->label('Gambar saat ini')
                                    ->view('filament.forms.components.writing-guide-image-preview')
                                    ->dehydrated(false),
                                FileUpload::make('image')
                                    ->label('Gambar')
                                    ->helperText('Opsional. Kosongkan untuk memakai gambar bawaan.')
                                    ->image()
                                    ->disk('public')
                                    ->directory('support/writing-guide')
                                    ->maxSize(4096)
                                    ->live(),
                            ])
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                            ->addActionLabel('Tambah langkah')
                            ->reorderable()
                            ->defaultItems(0),
                    ]),
                Section::make('Teknik penulisan')
                    ->description('Panduan singkat teknik menulis yang tampil di halaman Bantuan & Informasi.')
                    ->schema([
                        TextInput::make('writing_technique.title')
                            ->label('Judul')
                            ->required()
                            ->maxLength(120),
                        Textarea::make('writing_technique.body')
                            ->label('Isi')
                            ->required()
                            ->rows(3)
                            ->maxLength(1000),
                        FileUpload::make('writing_technique.image')
                            ->label('Gambar')
                            ->helperText('Opsional. Kosongkan untuk memakai ilustrasi bawaan.')
                            ->image()
                            ->disk('public')
                            ->directory('support/writing-technique')
                            ->maxSize(4096),
                        TextInput::make('writing_technique.url')
                            ->label('Tautan YouTube')
                            ->url()
                            ->rules(['regex:/(?:youtube\.com|youtu\.be)/i'])
                            ->placeholder('https://www.youtube.com/watch?v=...')
                            ->helperText('Opsional. Isi salah satu: tautan YouTube atau upload file video. Bila kosong, video bawaan yang tampil.')
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                if (filled($state)) {
                                    $set('writing_technique.video', null);
                                }
                            })
                            ->rules([
                                fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                                    if (filled($value) && filled($get('writing_technique.video'))) {
                                        $fail('Pilih salah satu: tautan YouTube atau unggah file video.');
                                    }
                                },
                            ])
                            ->validationMessages([
                                'regex' => 'Tautan harus YouTube (youtube.com atau youtu.be).',
                            ]),
                        FileUpload::make('writing_technique.video')
                            ->label('Unggah file video')
                            ->helperText('MP4 atau WebM. Mengunggah file akan mengosongkan tautan YouTube.')
                            ->acceptedFileTypes(['video/mp4', 'video/webm'])
                            ->disk('public')
                            ->directory('support/writing-technique')
                            ->maxSize(102400)
                            ->live()
                            ->afterStateUpdated(function (Set $set, $state): void {
                                if (filled($state)) {
                                    $set('writing_technique.url', null);
                                }
                            }),
                    ]),
                Section::make('Tahapan pendaftaran')
                    ->description('Tahapan pendaftaran peserta yang tampil di halaman Bantuan & Informasi. Tiap tahap bisa punya video versi Browser (landscape) dan versi HP (portrait); tampil otomatis sesuai layar.')
                    ->schema([
                        Repeater::make('registration_stages')
                            ->hiddenLabel()
                            ->schema($this->stageFields('support/videos/registration'))
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                            ->addActionLabel('Tambah tahap')
                            ->reorderable()
                            ->defaultItems(0),
                    ]),
                Section::make('Tahapan jadi Mitra')
                    ->description('Tahapan menjadi Mitra yang tampil di halaman Bantuan & Informasi untuk semua pengunjung.')
                    ->schema([
                        Repeater::make('mitra_join_stages')
                            ->hiddenLabel()
                            ->schema($this->stageFields('support/videos/mitra-join'))
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                            ->addActionLabel('Tambah tahap')
                            ->reorderable()
                            ->defaultItems(0),
                    ]),
                Section::make('Tahapan kelola voucher (khusus Mitra)')
                    ->description('Tahapan kelola voucher yang hanya tampil setelah login sebagai Mitra; tidak muncul di halaman publik.')
                    ->schema([
                        Repeater::make('mitra_voucher_stages')
                            ->hiddenLabel()
                            ->schema($this->stageFields('support/videos/mitra-voucher'))
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                            ->addActionLabel('Tambah tahap')
                            ->reorderable()
                            ->defaultItems(0),
                    ]),
                Section::make('Video tutorial')
                    ->description('Pilih salah satu: tempel tautan YouTube atau unggah file video. Mengisi yang satu akan mengosongkan yang lain. Video tampil sebagai kartu di halaman Bantuan & Informasi.')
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
                                    ->url()
                                    ->rules(['regex:/(?:youtube\.com|youtu\.be)/i'])
                                    ->placeholder('https://www.youtube.com/watch?v=...')
                                    ->helperText('Boleh bentuk watch, youtu.be, shorts, atau embed. Isi salah satu: tautan YouTube atau upload file video.')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, ?string $state): void {
                                        if (filled($state)) {
                                            $set('video', null);
                                        }
                                    })
                                    ->required(fn (Get $get): bool => blank($get('video')))
                                    ->rules([
                                        fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                                            if (filled($value) && filled($get('video'))) {
                                                $fail('Pilih salah satu: tautan YouTube atau unggah file video.');
                                            }
                                        },
                                    ])
                                    ->validationMessages([
                                        'required' => 'Isi tautan YouTube atau unggah file video.',
                                        'regex' => 'Tautan harus YouTube (youtube.com atau youtu.be).',
                                    ]),
                                FileUpload::make('video')
                                    ->label('Unggah file video')
                                    ->helperText('MP4 atau WebM. Mengunggah file akan mengosongkan tautan YouTube.')
                                    ->acceptedFileTypes(['video/mp4', 'video/webm'])
                                    ->disk('public')
                                    ->directory('support/videos')
                                    ->maxSize(102400)
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, $state): void {
                                        if (filled($state)) {
                                            $set('url', null);
                                        }
                                    }),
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

        $writingGuide = array_map(function (array $item): array {
            if (blank($item['image'] ?? null)) {
                unset($item['image']);
            }

            return $item;
        }, $data['writing_guide'] ?? []);

        $writingTechnique = $data['writing_technique'] ?? [];

        foreach (['image', 'url', 'video'] as $field) {
            if (blank($writingTechnique[$field] ?? null)) {
                unset($writingTechnique[$field]);
            }
        }

        $tutorialVideos = array_map(function (array $item): array {
            foreach (['url', 'video'] as $field) {
                if (blank($item[$field] ?? null)) {
                    unset($item[$field]);
                }
            }

            return $item;
        }, $data['tutorial_videos'] ?? []);

        $cleanStages = function (array $stages): array {
            return array_map(function (array $item): array {
                foreach (['video_browser', 'video_hp'] as $field) {
                    if (blank($item[$field] ?? null)) {
                        unset($item[$field]);
                    }
                }

                return $item;
            }, $stages);
        };

        Setting::putJson(Setting::KEY_SUPPORT_WRITING_GUIDE, $writingGuide);
        Setting::putJsonObject(Setting::KEY_SUPPORT_WRITING_TECHNIQUE, $writingTechnique);
        Setting::putJson(Setting::KEY_SUPPORT_REGISTRATION_STAGES, $cleanStages($data['registration_stages'] ?? []));
        Setting::putJson(Setting::KEY_SUPPORT_MITRA_JOIN_STAGES, $cleanStages($data['mitra_join_stages'] ?? []));
        Setting::putJson(Setting::KEY_SUPPORT_MITRA_VOUCHER_STAGES, $cleanStages($data['mitra_voucher_stages'] ?? []));
        Setting::putJson(Setting::KEY_SUPPORT_TUTORIAL_VIDEOS, $tutorialVideos);

        Notification::make()
            ->title('Pengaturan Informasi disimpan.')
            ->success()
            ->send();
    }
}
