<?php

use App\Filament\Resources\Registrations\Pages\EditRegistration;
use App\Filament\Resources\Registrations\Pages\ListRegistrations;
use App\Filament\Resources\Registrations\Pages\ViewRegistration;
use App\Models\Batch;
use App\Models\Community;
use App\Models\CommunityEnrollment;
use App\Models\CommunityPeriod;
use App\Models\District;
use App\Models\Registration;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($this->admin);
});

function createTestRegistration(string $name, string $paymentStatus = 'pending'): Registration
{
    $district = District::query()->firstOrCreate(['code' => '3273010'], ['name' => 'Coblong']);
    $batch = Batch::query()->firstOrCreate(
        ['slug' => 'test-batch-admin'],
        [
            'district_id' => $district->id,
            'name' => 'Test Batch Admin',
            'batch_number' => '99',
            'education_level' => 'UMUM',
            'max_capacity' => 603,
            'is_full' => false,
        ]
    );

    return Registration::query()->create([
        'batch_id' => $batch->id,
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'UMUM',
        'name' => $name,
        'phone_number' => '6281234567890',
        // NIK unik per baris: aturan satu identitas satu pendaftaran dijaga
        // unique index, sedangkan test ini hanya butuh beberapa peserta.
        'nik' => (string) random_int(1000000000000000, 9999999999999999),
        'address' => 'Jl. Ir. H. Juanda No. 1, Bandung',
        'edition' => 'reguler',
        'school_name' => 'Instansi Tes',
        'registration_code' => 'ADM-TEST-'.str()->random(6),
        'page_number' => null,
        'base_price' => 10000,
        'total_payment' => 10000,
        'payment_status' => $paymentStatus,
    ]);
}

it('routes admin bulk mark_payment_success through PaymentTransitionService and creates a transition record', function (): void {
    $reg = createTestRegistration('Peserta Sukses');

    Livewire::test(ListRegistrations::class)
        ->selectTableRecords([$reg->id])
        ->callAction(TestAction::make('mark_payment_success')->table()->bulk());

    expect($reg->fresh()->payment_status)->toBe('success');
    $this->assertDatabaseHas('payment_transitions', [
        'registration_id' => $reg->id,
        'to_status' => 'success',
        'source' => 'admin_bulk_action',
    ]);
});

it('routes admin bulk mark_payment_failed through PaymentTransitionService and creates a transition record', function (): void {
    $reg = createTestRegistration('Peserta Gagal');

    Livewire::test(ListRegistrations::class)
        ->selectTableRecords([$reg->id])
        ->callAction(TestAction::make('mark_payment_failed')->table()->bulk());

    expect($reg->fresh()->payment_status)->toBe('failed');
    $this->assertDatabaseHas('payment_transitions', [
        'registration_id' => $reg->id,
        'to_status' => 'failed',
        'source' => 'admin_bulk_action',
    ]);
});

it('does not allow admins to manually mark community payments as successful', function (): void {
    config(['communities.enabled' => true]);
    $reg = createTestRegistration('Peserta Komunitas');
    $district = District::query()->findOrFail($reg->district_id);
    $community = Community::query()->create([
        'name' => 'Komunitas Tes',
        'normalized_name' => 'komunitas tes',
        'base_district_id' => $district->id,
        'is_active' => true,
    ]);
    $period = CommunityPeriod::query()->create(['name' => 'Periode Tes', 'status' => 'open']);
    CommunityEnrollment::query()->create([
        'registration_id' => $reg->id,
        'community_id' => $community->id,
        'period_id' => $period->id,
    ]);

    Livewire::test(ListRegistrations::class)
        ->selectTableRecords([$reg->id])
        ->callAction(TestAction::make('mark_payment_success')->table()->bulk());

    expect($reg->fresh()->payment_status)->toBe('pending')
        ->and(DB::table('payment_transitions')->where('registration_id', $reg->id)->exists())->toBeFalse();
});

it('does not dehydrate payment_status from registration edit forms', function (): void {
    $reg = createTestRegistration('Peserta Edit');
    $nik = $reg->nik;
    $phone = $reg->phone_number;

    Livewire::test(EditRegistration::class, ['record' => $reg->id])
        ->fillForm(['name' => 'Nama Setelah Edit', 'payment_status' => 'success'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($reg->fresh()->name)->toBe('Nama Setelah Edit')
        ->and($reg->fresh()->payment_status)->toBe('pending')
        ->and($reg->fresh()->nik)->toBe($nik)
        ->and($reg->fresh()->phone_number)->toBe($phone);
});

it('shows Kedaluwarsa once a pending payment passed its deadline', function (): void {
    $reg = createTestRegistration('Peserta Lewat Tenggat');
    $reg->forceFill(['created_at' => now()->subMinutes(61)])->saveQuietly();

    Livewire::test(ListRegistrations::class)
        ->assertTableColumnFormattedStateSet('payment_status', 'Kedaluwarsa', $reg);
});

it('keeps Pending while the payment deadline is still open', function (): void {
    $reg = createTestRegistration('Peserta Masih Bayar');

    Livewire::test(ListRegistrations::class)
        ->assertTableColumnFormattedStateSet('payment_status', 'Pending', $reg);
});

it('shows Kedaluwarsa in the registration detail after the deadline', function (): void {
    $reg = createTestRegistration('Peserta Detail');
    $reg->forceFill(['created_at' => now()->subMinutes(61)])->saveQuietly();

    Livewire::test(ViewRegistration::class, ['record' => $reg->id])
        ->assertSee('Kedaluwarsa');
});

it('does not count expired registrations as waiting for payment', function (): void {
    $expired = createTestRegistration('Peserta Lewat Tenggat');
    $expired->forceFill(['created_at' => now()->subMinutes(61)])->saveQuietly();
    createTestRegistration('Peserta Aktif');

    expect(Registration::query()->awaitingPayment()->count())->toBe(1);
});
