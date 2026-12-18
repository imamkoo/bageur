<?php

use App\Models\Batch;
use App\Models\District;
use App\Models\Registration;
use App\Models\RegistrationCampaignCloseOperation;
use App\Models\RegistrationCampaignNotification;
use App\Models\RegistrationCampaignState;
use App\Models\User;
use App\Services\Campaign\RegistrationCampaignService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

it('reports campaign status open by default', function () {
    $service = app(RegistrationCampaignService::class);

    $status = $service->status();

    expect($status['is_open'])->toBeTrue()
        ->and($status['message'])->toBe('Pendaftaran sedang dibuka.')
        ->and($service->isOpen())->toBeTrue();

    $this->getJson('/api/registration-campaign/status')
        ->assertOk()
        ->assertJson([
            'is_open' => true,
            'message' => 'Pendaftaran sedang dibuka.',
        ]);
});

it('rejects new registrations and snap token requests when closed', function () {
    $service = app(RegistrationCampaignService::class);
    $admin = User::factory()->create(['role' => 'admin']);
    $service->close($admin);

    $district = District::query()->create(['name' => 'Tanjungsari', 'code' => '3211030']);
    $batch = Batch::query()->create([
        'district_id' => $district->id,
        'name' => 'Gelombang Gate',
        'slug' => 'gelombang-gate',
        'batch_number' => 'GEL-GATE',
        'education_level' => 'SMA',
        'max_capacity' => 603,
    ]);

    $this->postJson('/api/register', [
        'batch_id' => $batch->id,
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'institution_type' => 'SEKOLAH',
        'edition' => 'reguler',
        'name' => 'Peserta Tertutup',
        'phone_number' => '081234567890',
        'school_name' => 'SMAN 1 Tanjungsari',
    ])->assertStatus(422)
        ->assertJson(['message' => 'Pendaftaran telah ditutup. Silakan kembali saat pendaftaran dibuka.']);

    $registration = Registration::query()->create([
        'batch_id' => $batch->id,
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'institution_type' => 'SEKOLAH',
        'edition' => 'reguler',
        'name' => 'Peserta Pending',
        'phone_number' => '081234567891',
        'school_name' => 'SMAN 1 Tanjungsari',
        'registration_code' => 'G449-TEST-CLOSED',
        'page_number' => 10,
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'pending',
    ]);

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => $registration->registration_code,
    ])
        ->assertStatus(422)
        ->assertJson(['message' => 'Pendaftaran telah ditutup. Pembayaran tidak dapat diproses.']);
});

it('cancels pending registrations and queues whatsapp notices idempotently on close and retry', function () {
    $district = District::query()->create(['name' => 'Sukasari', 'code' => '3211040']);
    $batch = Batch::query()->create([
        'district_id' => $district->id,
        'name' => 'Gelombang Sukasari',
        'slug' => 'gelombang-sukasari',
        'batch_number' => 'GEL-SUKA',
        'education_level' => 'UMUM',
        'max_capacity' => 603,
    ]);

    $pending = Registration::query()->create([
        'batch_id' => $batch->id,
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'UMUM',
        'edition' => 'reguler',
        'name' => 'Peserta Batal',
        'phone_number' => '081234567892',
        'school_name' => 'Komunitas Sukasari',
        'registration_code' => 'G449-SUKA-001',
        'page_number' => 20,
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'pending',
    ]);

    $paid = Registration::query()->create([
        'batch_id' => $batch->id,
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'UMUM',
        'edition' => 'reguler',
        'name' => 'Peserta Sukses',
        'phone_number' => '081234567893',
        'school_name' => 'Komunitas Sukasari',
        'registration_code' => 'G449-SUKA-002',
        'page_number' => 21,
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'success',
    ]);

    $service = app(RegistrationCampaignService::class);
    $admin = User::factory()->create(['role' => 'admin']);

    $op1 = $service->close($admin);

    expect($op1->status)->toBe('completed')
        ->and($op1->canceled_count)->toBe(1)
        ->and(RegistrationCampaignNotification::query()->count())->toBe(1);

    $pending->refresh();
    expect($pending->payment_status)->toBe('canceled')
        ->and($pending->payment_exception_reason)->toBe('campaign_closed');

    $paid->refresh();
    expect($paid->payment_status)->toBe('success');

    $op2 = $service->retryClose($admin);
    expect($op2->id)->toBe($op1->id)
        ->and($op2->canceled_count)->toBe(1)
        ->and(RegistrationCampaignNotification::query()->count())->toBe(1);
});

it('persists a failed close operation and closed gate after an unexpected error', function () {
    $district = District::query()->create([
        'name' => 'Sukasari',
        'code' => '3273010',
    ]);
    $batch = Batch::query()->create([
        'district_id' => $district->id,
        'name' => 'Batch Sukasari Error',
        'slug' => 'batch-sukasari-error',
        'batch_number' => '1',
        'edition' => 'reguler',
        'institution_type' => 'KOMUNITAS',
        'education_level' => 'UMUM',
        'school_name_normalized' => 'KOMUNITAS SUKASARI',
        'max_capacity' => 10,
        'is_full' => false,
    ]);
    Registration::query()->create([
        'batch_id' => $batch->id,
        'district_id' => $district->id,
        'edition' => 'reguler',
        'education_level' => 'UMUM',
        'institution_type' => 'KOMUNITAS',
        'name' => 'Ahmad Error',
        'phone_number' => '6281234567899',
        'school_name' => 'Komunitas Sukasari',
        'registration_code' => 'G449-ERROR-001',
        'page_number' => 22,
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'pending',
    ]);
    $admin = User::factory()->create(['role' => 'admin']);

    Registration::saving(function ($model) {
        if ($model->registration_code === 'G449-ERROR-001' && $model->payment_status === 'canceled') {
            throw new RuntimeException('Simulated transition failure');
        }
    });

    expect(fn () => app(RegistrationCampaignService::class)->close($admin))
        ->toThrow(RuntimeException::class, 'Simulated transition failure');

    expect(RegistrationCampaignCloseOperation::query()->latest('id')->value('status'))->toBe('failed')
        ->and(RegistrationCampaignState::query()->firstOrFail()->isOpen())->toBeFalse();
});

it('reuses a failed close operation when it can be retried', function () {
    $district = District::query()->create([
        'name' => 'Sukasari',
        'code' => '3273010',
    ]);
    $batch = Batch::query()->create([
        'district_id' => $district->id,
        'name' => 'Batch Sukasari 1',
        'slug' => 'batch-sukasari-1-fail',
        'batch_number' => '1',
        'edition' => 'reguler',
        'institution_type' => 'KOMUNITAS',
        'education_level' => 'UMUM',
        'school_name_normalized' => 'KOMUNITAS SUKASARI',
        'max_capacity' => 10,
        'is_full' => false,
    ]);

    Registration::query()->create([
        'batch_id' => $batch->id,
        'district_id' => $district->id,
        'edition' => 'reguler',
        'education_level' => 'UMUM',
        'institution_type' => 'KOMUNITAS',
        'name' => 'Ahmad Error',
        'phone_number' => '6281234567899',
        'school_name' => 'Komunitas Sukasari',
        'registration_code' => 'G449-FAIL-001',
        'page_number' => 22,
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'pending',
    ]);

    $service = app(RegistrationCampaignService::class);
    $admin = User::factory()->create(['role' => 'admin']);

    RegistrationCampaignState::query()->create([
        'key' => RegistrationCampaignState::GLOBAL_KEY,
        'is_open' => false,
        'closed_at' => now(),
        'closed_by' => $admin->id,
    ]);

    $operation = RegistrationCampaignCloseOperation::query()->create([
        'status' => 'failed',
        'triggered_by' => $admin->id,
        'error_summary' => 'Simulated prior failure',
        'started_at' => now()->subMinutes(5),
    ]);

    $retried = $service->retryClose($admin);

    expect($retried->id)->toBe($operation->id)
        ->and($retried->status)->toBe('completed')
        ->and($retried->canceled_count)->toBe(1)
        ->and($retried->error_summary)->toBeNull();
});

it('reopens campaign without reviving canceled payments', function () {
    $service = app(RegistrationCampaignService::class);
    $admin = User::factory()->create(['role' => 'admin']);
    $district = District::query()->create(['name' => 'Rancakalong', 'code' => '3211050']);
    $batch = Batch::query()->create([
        'district_id' => $district->id,
        'name' => 'Gelombang Ranca',
        'slug' => 'gelombang-ranca',
        'batch_number' => 'GEL-RANCA',
        'education_level' => 'UMUM',
        'max_capacity' => 603,
    ]);

    $reg = Registration::query()->create([
        'batch_id' => $batch->id,
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'UMUM',
        'edition' => 'reguler',
        'name' => 'Peserta Batal Reopen',
        'phone_number' => '081234567894',
        'school_name' => 'Komunitas Ranca',
        'registration_code' => 'G449-RANCA-001',
        'page_number' => 30,
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'pending',
    ]);

    $service->close($admin);
    $reg->refresh();
    expect($reg->payment_status)->toBe('canceled');

    $service->reopen($admin);
    $state = RegistrationCampaignState::current();
    expect($state->isOpen())->toBeTrue();

    $reg->refresh();
    expect($reg->payment_status)->toBe('canceled');
});

it('throttles the campaign status endpoint', function () {
    $route = collect(Route::getRoutes())->first(
        fn ($route) => $route->uri() === 'api/registration-campaign/status'
    );

    expect($route)->not->toBeNull()
        ->and($route->middleware())->toContain('throttle:120,1,campaign-status');
});

it('fails closed when campaign state cannot be accessed or loaded', function () {
    DB::statement('DROP TABLE registration_campaign_states');

    $this->getJson('/api/registration-campaign/status')
        ->assertStatus(503)
        ->assertJson([
            'is_open' => false,
            'message' => 'Status pendaftaran sedang tidak dapat diverifikasi. Pendaftaran ditutup sementara demi keamanan.',
        ]);
});
