<?php

use App\Filament\Resources\CommunityPeriods\Pages\ListCommunityPeriods;
use App\Filament\Resources\RegistrationCampaigns\Pages\ListRegistrationCampaigns;
use App\Filament\Resources\RegistrationCampaigns\RegistrationCampaignResource;
use App\Models\CommunityPeriod;
use App\Models\District;
use App\Models\Registration;
use App\Models\RegistrationCampaignCloseOperation;
use App\Models\RegistrationCampaignNotification;
use App\Models\RegistrationCampaignState;
use App\Models\User;
use App\Services\Campaign\RegistrationCampaignService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function (): void {
    Http::fake();
    Queue::fake();
    config(['communities.enabled' => true]);
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($this->admin);
});

function campaignAdminRegistration(string $status = 'pending'): Registration
{
    $district = District::query()->firstOrCreate(['code' => '3211060'], ['name' => 'Sumedang Utara']);

    return Registration::query()->create([
        'batch_id' => null,
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'UMUM',
        'edition' => 'reguler',
        'name' => 'Peserta Kampanye',
        'phone_number' => '628'.random_int(1_000_000_000, 9_999_999_999),
        'registration_code' => null,
        'payment_order_id' => 'G449-CAM-'.uniqid(),
        'page_number' => null,
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => $status,
    ]);
}

it('restricts the registration campaign resource to admins', function (): void {
    $this->get(RegistrationCampaignResource::getUrl('index'))->assertOk();

    $buyer = User::factory()->create(['role' => 'buyer']);

    $this->actingAs($buyer)
        ->get(RegistrationCampaignResource::getUrl('index'))
        ->assertForbidden();
});

it('closes the campaign and cancels pending payments from the admin table action', function (): void {
    $registration = campaignAdminRegistration();

    Livewire::test(ListRegistrationCampaigns::class)
        ->callAction(TestAction::make('close_campaign')->table(RegistrationCampaignState::current()));

    expect(RegistrationCampaignState::current()->isOpen())->toBeFalse()
        ->and($registration->fresh()->payment_status)->toBe('canceled')
        ->and(RegistrationCampaignNotification::query()
            ->where('registration_id', $registration->id)
            ->where('event_type', RegistrationCampaignNotification::EVENT_PAYMENT_CANCELED)
            ->where('status', 'queued')
            ->exists())->toBeTrue();
});

it('reopens the campaign and marks unfinished cancellation work as failed', function (): void {
    RegistrationCampaignState::query()->create([
        'key' => RegistrationCampaignState::GLOBAL_KEY,
        'is_open' => false,
        'closed_at' => now(),
    ]);
    RegistrationCampaignCloseOperation::query()->create([
        'status' => 'processing',
        'total_count' => 10,
        'started_at' => now(),
    ]);

    Livewire::test(ListRegistrationCampaigns::class)
        ->callAction(TestAction::make('reopen_campaign')->table(RegistrationCampaignState::current()));

    expect(RegistrationCampaignState::current()->isOpen())->toBeTrue()
        ->and(RegistrationCampaignCloseOperation::query()->sole()->status)->toBe('failed');
});

it('retries a failed cancellation operation without creating a new duplicate operation', function (): void {
    $registration = campaignAdminRegistration();
    RegistrationCampaignState::query()->create([
        'key' => RegistrationCampaignState::GLOBAL_KEY,
        'is_open' => false,
        'closed_at' => now(),
    ]);
    $operation = RegistrationCampaignCloseOperation::query()->create([
        'status' => 'failed',
        'total_count' => 1,
        'started_at' => now(),
        'finished_at' => now(),
        'error_summary' => 'worker interrupted',
    ]);

    Livewire::test(ListRegistrationCampaigns::class)
        ->callAction(TestAction::make('retry_close_campaign')->table(RegistrationCampaignState::current()));

    expect($operation->fresh()->status)->toBe('completed')
        ->and($operation->fresh()->canceled_count)->toBe(1)
        ->and(RegistrationCampaignCloseOperation::query()->count())->toBe(1)
        ->and($registration->fresh()->payment_status)->toBe('canceled');
});

it('reopens a finalized community period through the admin table action', function (): void {
    $period = CommunityPeriod::query()->create([
        'name' => 'Periode Lama',
        'status' => 'finalized',
        'finalized_at' => now(),
    ]);

    Livewire::test(ListCommunityPeriods::class)
        ->callAction(TestAction::make('reopen_period')->table($period));

    expect($period->fresh()->status)->toBe('open')
        ->and($period->fresh()->frozen_at)->toBeNull();
});

it('refuses to resume cancellation after the campaign is reopened', function (): void {
    $registration = campaignAdminRegistration();
    RegistrationCampaignState::query()->create([
        'key' => RegistrationCampaignState::GLOBAL_KEY,
        'is_open' => true,
    ]);
    RegistrationCampaignCloseOperation::query()->create([
        'status' => 'failed',
        'total_count' => 1,
        'started_at' => now(),
        'finished_at' => now(),
    ]);

    expect(fn () => app(RegistrationCampaignService::class)->retryClose($this->admin))
        ->toThrow(AuthorizationException::class, 'Retry close hanya dapat dijalankan saat pendaftaran dalam status tertutup.');

    expect($registration->fresh()->payment_status)->toBe('pending');
});
