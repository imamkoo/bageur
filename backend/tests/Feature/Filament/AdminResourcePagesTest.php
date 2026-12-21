<?php

use App\Models\Community;
use App\Models\District;
use App\Models\University;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => 'admin']);
});

test('admin can manage the community catalog', function () {
    config(['communities.enabled' => true]);

    $district = District::query()->create([
        'name' => 'Coblong',
        'code' => '3273010',
    ]);

    $community = Community::query()->create([
        'name' => 'Komunitas Mushaf Bandung',
        'base_district_id' => $district->id,
        'is_active' => true,
    ]);

    $this->actingAs($this->admin)->get('/admin/communities')->assertOk();
    $this->actingAs($this->admin)->get('/admin/communities/create')->assertOk();
    $this->actingAs($this->admin)->get("/admin/communities/{$community->id}/edit")->assertOk();
});

test('admin can manage universities', function () {
    $university = University::query()->create([
        'name' => 'Universitas Padjadjaran',
        'type' => 'PTN',
        'city' => 'Bandung',
    ]);

    $this->actingAs($this->admin)->get('/admin/universities')->assertOk();
    $this->actingAs($this->admin)->get('/admin/universities/create')->assertOk();
    $this->actingAs($this->admin)->get("/admin/universities/{$university->id}/edit")->assertOk();
});
