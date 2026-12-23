<?php

use App\Filament\Resources\ApiKeys\Pages\ListApiKeys;
use App\Filament\Resources\Batches\Pages\ListBatches;
use App\Filament\Resources\Communities\Pages\ListCommunities;
use App\Filament\Resources\CommunityPeriods\Pages\ListCommunityPeriods;
use App\Filament\Resources\Districts\Pages\ListDistricts;
use App\Filament\Resources\Mosques\Pages\ListMosques;
use App\Filament\Resources\PriceCategories\Pages\ListPriceCategories;
use App\Filament\Resources\RegistrationCampaigns\Pages\ListRegistrationCampaigns;
use App\Filament\Resources\Registrations\Pages\ListRegistrations;
use App\Filament\Resources\SchoolSuggestions\Pages\ListSchoolSuggestions;
use App\Filament\Resources\SupportComplaints\Pages\ListSupportComplaints;
use App\Filament\Resources\Universities\Pages\ListUniversities;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Vouchers\Pages\ListVouchers;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['communities.enabled' => true]);
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($this->admin);
});

test('admin panel sidebar can be fully collapsed on desktop', function () {
    expect(Filament::getPanel('admin')->isSidebarFullyCollapsibleOnDesktop())->toBeTrue();
});

test('admin layout renders the collapsible sidebar and stacked batch table', function () {
    $this->get('/admin/batches')
        ->assertOk()
        ->assertSee('fi-body-has-sidebar-fully-collapsible-on-desktop', false)
        ->assertSee('fi-topbar-close-collapse-sidebar-btn', false)
        ->assertSee('fi-ta-table-stacked-on-mobile', false);
});

test('admin list tables stack on mobile', function (string $page): void {
    $table = Livewire::test($page)->instance()->getTable();

    expect($table->isStackedOnMobile())->toBeTrue();
})->with([
    ListBatches::class,
    ListRegistrations::class,
    ListUsers::class,
    ListVouchers::class,
    ListDistricts::class,
    ListMosques::class,
    ListPriceCategories::class,
    ListSchoolSuggestions::class,
    ListSupportComplaints::class,
    ListUniversities::class,
    ListApiKeys::class,
    ListCommunities::class,
    ListCommunityPeriods::class,
    ListRegistrationCampaigns::class,
]);
