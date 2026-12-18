<?php

use App\Filament\Resources\SupportComplaints\Pages\ListSupportComplaints;
use App\Filament\Resources\SupportComplaints\Pages\ViewSupportComplaint;
use App\Filament\Resources\SupportComplaints\SupportComplaintResource;
use App\Models\SupportComplaint;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

function createTestComplaint(array $overrides = []): SupportComplaint
{
    return SupportComplaint::query()->create(array_merge([
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'category' => 'payment',
        'registration_code' => 'J500-AB123',
        'message' => 'Pembayaran sudah terkirim tetapi status masih pending.',
    ], $overrides));
}

it('lists complaints newest first with the reporter details', function (): void {
    $older = createTestComplaint();
    $newer = createTestComplaint([
        'name' => 'Siti Aminah',
        'email' => 'siti@example.com',
        'category' => 'data',
        'registration_code' => null,
        'message' => 'Mohon perbarui data pribadi saya.',
    ]);

    Livewire::test(ListSupportComplaints::class)
        ->assertCanSeeTableRecords([$newer, $older], inOrder: true)
        ->assertSee('Siti Aminah')
        ->assertSee('siti@example.com');
});

it('filters complaints by category and handling state', function (): void {
    $unhandled = createTestComplaint();
    $handled = createTestComplaint(['category' => 'data', 'handled_at' => now()]);

    Livewire::test(ListSupportComplaints::class)
        ->filterTable('category', 'payment')
        ->assertCanSeeTableRecords([$unhandled])
        ->assertCanNotSeeTableRecords([$handled]);

    Livewire::test(ListSupportComplaints::class)
        ->filterTable('handled_at', false)
        ->assertCanSeeTableRecords([$unhandled])
        ->assertCanNotSeeTableRecords([$handled]);

    Livewire::test(ListSupportComplaints::class)
        ->filterTable('handled_at', true)
        ->assertCanSeeTableRecords([$handled])
        ->assertCanNotSeeTableRecords([$unhandled]);
});

it('shows the unhandled complaint count as a navigation badge', function (): void {
    createTestComplaint();
    createTestComplaint(['name' => 'Rina']);
    createTestComplaint(['name' => 'Dewi', 'handled_at' => now()]);

    expect(SupportComplaintResource::getNavigationBadge())->toBe('2');
});

it('hides the navigation badge when every complaint is handled', function (): void {
    createTestComplaint(['handled_at' => now()]);

    expect(SupportComplaintResource::getNavigationBadge())->toBeNull();
});

it('marks a complaint as handled and can reopen it', function (): void {
    $complaint = createTestComplaint();

    Livewire::test(ListSupportComplaints::class)
        ->callAction(TestAction::make('markHandled')->table($complaint))
        ->assertHasNoActionErrors();

    expect($complaint->refresh()->handled_at)->not->toBeNull();

    Livewire::test(ListSupportComplaints::class)
        ->callAction(TestAction::make('markUnhandled')->table($complaint))
        ->assertHasNoActionErrors();

    expect($complaint->refresh()->handled_at)->toBeNull();
});

it('bulk marks selected complaints as handled', function (): void {
    $first = createTestComplaint();
    $second = createTestComplaint(['name' => 'Rina']);

    Livewire::test(ListSupportComplaints::class)
        ->selectTableRecords([$first->id, $second->id])
        ->callAction(TestAction::make('markHandled')->table()->bulk())
        ->assertHasNoActionErrors();

    expect($first->refresh()->handled_at)->not->toBeNull()
        ->and($second->refresh()->handled_at)->not->toBeNull();
});

it('shows the full complaint on the view page', function (): void {
    $complaint = createTestComplaint([
        'message' => 'Saya butuh bantuan untuk mengubah alamat pengiriman mushaf.',
    ]);

    Livewire::test(ViewSupportComplaint::class, ['record' => $complaint->getRouteKey()])
        ->assertSee('Budi Santoso')
        ->assertSee('budi@example.com')
        ->assertSee('J500-AB123')
        ->assertSee('Saya butuh bantuan untuk mengubah alamat pengiriman mushaf.');
});

it('exposes only index and view pages because complaints are archived read-only', function (): void {
    expect(array_keys(SupportComplaintResource::getPages()))
        ->toBe(['index', 'view']);
});

it('exposes the complaint category labels in the model', function (): void {
    expect(SupportComplaint::categoryLabels())->toBe([
        'registration' => 'Pendaftaran',
        'payment' => 'Pembayaran',
        'data' => 'Data pribadi',
        'other' => 'Lainnya',
    ]);
});
