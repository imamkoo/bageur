<?php

use App\Models\AllocationGroup;
use App\Models\Batch;
use App\Models\District;
use App\Models\Registration;
use App\Models\University;
use App\Services\RegistrationService;

function makeUniversityTestDistrict(string $name, string $code): District
{
    return District::query()->create([
        'name' => $name,
        'code' => $code,
    ]);
}

function makeUniversityTestCampus(string $name): University
{
    return University::query()->create([
        'name' => $name,
        'type' => 'PTN',
        'city' => 'Bandung',
    ]);
}

function registerUniversity(District $district, University $university, array $extra = []): Registration
{
    return RegistrationService::register(array_merge([
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'UNIVERSITAS',
        'edition' => 'reguler',
        'name' => 'Mahasiswa',
        'phone_number' => '628'.random_int(1_000_000_000, 9_999_999_999),
        'university_id' => $university->id,
        'school_name' => $university->name,
        // NIK unik per pendaftaran agar aturan satu identitas satu pendaftaran
        // tidak ikut campur saat test menguji pengelompokan batch kampus.
        'nik' => (string) random_int(1000000000000000, 9999999999999999),
        'address' => 'Jl. Kampus No. 1',
    ], $extra));
}

it('places university registrations in a batch named after the campus', function () {
    $district = makeUniversityTestDistrict('Coblong', '3273010');
    $campus = makeUniversityTestCampus('Universitas Padjadjaran');

    $registration = registerUniversity($district, $campus);

    $batch = Batch::query()->findOrFail($registration->batch_id);
    $group = AllocationGroup::query()->findOrFail($registration->allocation_group_id);

    expect($batch->name)->toBe('Mushaf Universitas Padjadjaran I')
        ->and($batch->institution_type)->toBe('UNIVERSITAS')
        ->and($batch->max_capacity)->toBe(603)
        ->and($group->type)->toBe('UNIVERSITY')
        ->and($group->canonical_key)->toBe('university:'.$campus->id);
});

it('groups registrations from the same campus into one batch', function () {
    $district = makeUniversityTestDistrict('Sukajadi', '3273020');
    $campus = makeUniversityTestCampus('Institut Teknologi Bandung');

    $first = registerUniversity($district, $campus);
    $second = registerUniversity($district, $campus, ['name' => 'Mahasiswa Kedua']);

    expect($second->batch_id)->toBe($first->batch_id)
        ->and(Batch::query()->where('name', 'like', 'Mushaf Institut Teknologi Bandung%')->count())->toBe(1);
});

it('separates registrations from different campuses', function () {
    $district = makeUniversityTestDistrict('Andir', '3273030');
    $campusA = makeUniversityTestCampus('Universitas Pendidikan Indonesia');
    $campusB = makeUniversityTestCampus('Universitas Islam Bandung');

    $a = registerUniversity($district, $campusA);
    $b = registerUniversity($district, $campusB);

    expect($a->batch_id)->not->toBe($b->batch_id)
        ->and(Batch::query()->findOrFail($a->batch_id)->institution_type)->toBe('UNIVERSITAS')
        ->and(Batch::query()->findOrFail($b->batch_id)->institution_type)->toBe('UNIVERSITAS');
});

it('uses the campus name from the database instead of the submitted school name', function () {
    $district = makeUniversityTestDistrict('Regol', '3273040');
    $campus = makeUniversityTestCampus('Universitas Komputer Indonesia');

    $registration = registerUniversity($district, $campus, ['school_name' => 'Nama Kampus Ngawur']);

    expect($registration->school_name)->toBe('Universitas Komputer Indonesia')
        ->and(Batch::query()->findOrFail($registration->batch_id)->name)->toBe('Mushaf Universitas Komputer Indonesia I');
});

it('requires university_id for the university institution type', function () {
    $district = makeUniversityTestDistrict('Lengkong', '3273050');

    test()->postJson('/api/register', [
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'UNIVERSITAS',
        'edition' => 'reguler',
        'name' => 'Mahasiswa',
        'phone_number' => '6281234567890',
        'school_name' => 'Kampus Mana Saja',
        'nik' => '3273010101010002',
        'address' => 'Jl. Kampus No. 2',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['university_id']);
});
