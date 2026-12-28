<?php

use App\Filament\Resources\Batches\Schemas\BatchForm;
use App\Filament\Resources\Registrations\Pages\EditRegistration;
use App\Filament\Resources\SchoolSuggestions\Schemas\SchoolSuggestionForm;
use App\Models\Registration;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

/**
 * @return array<string, string>
 */
function educationLevelOptionsFromSchema(Schema $schema): array
{
    $field = collect($schema->getComponents(withActions: false))
        ->first(fn ($component) => method_exists($component, 'getName') && $component->getName() === 'education_level');

    expect($field)->toBeInstanceOf(Select::class);

    return $field->getOptions();
}

it('shows school equivalents in the registration jenjang dropdown', function () {
    $registration = Registration::query()->create([
        'name' => 'Peserta Jenjang',
        'phone_number' => '628'.random_int(1_000_000_000, 9_999_999_999),
        'edition' => 'reguler',
        'education_level' => 'SMA',
        'school_name' => 'SMAN Jenjang',
        'registration_code' => 'JENJANG-'.random_int(100000, 999999),
        'total_payment' => 35000,
        'payment_status' => 'pending',
    ]);

    Livewire::test(EditRegistration::class, ['record' => $registration->getRouteKey()])
        ->assertOk()
        ->assertFormFieldExists('education_level')
        ->assertSee('SD-MI')
        ->assertSee('SMP-MTs')
        ->assertSee('SMA-MA');
});

it('shows school equivalents in the batch jenjang dropdown', function () {
    expect(educationLevelOptionsFromSchema(BatchForm::configure(Schema::make())))
        ->toMatchArray([
            'SD' => 'SD-MI',
            'SMP' => 'SMP-MTs',
            'SMA' => 'SMA-MA',
            'UMUM' => 'Umum / Mahasiswa',
        ]);
});

it('shows school equivalents in the school suggestion jenjang dropdown', function () {
    expect(educationLevelOptionsFromSchema(SchoolSuggestionForm::configure(Schema::make())))
        ->toBe([
            'SD' => 'SD-MI',
            'SMP' => 'SMP-MTs',
            'SMA' => 'SMA-MA',
        ]);
});
