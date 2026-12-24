<?php

use App\Filament\Widgets\TopDistrictsWidget;
use App\Models\Batch;
use App\Models\District;
use App\Models\Registration;
use Filament\Tables\Table;

function topDistrictsQuery()
{
    $widget = new TopDistrictsWidget;
    $table = $widget->table(Table::make($widget));

    return $table->getQuery();
}

function insertTopDistrictRegistration(
    District $district,
    Batch $batch,
    ?string $educationLevel,
    string $name,
    string $paymentStatus,
): void {
    Registration::query()->create([
        'batch_id' => $batch->id,
        'district_id' => $district->id,
        'education_level' => $educationLevel,
        'name' => $name,
        'phone_number' => '628800001'.str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT),
        'edition' => $batch->district_id === null ? 'vip' : 'reguler',
        'school_name' => 'Sekolah Top District',
        'registration_code' => 'TD-'.str()->random(8),
        'page_number' => 1,
        'base_price' => 10000,
        'total_payment' => 10000,
        'payment_status' => $paymentStatus,
    ]);
}

test('top districts counts only active registrations', function () {
    $district = District::query()->create([
        'name' => 'Cidadap',
        'code' => '3273260',
    ]);

    $batch = Batch::query()->create([
        'name' => 'Mushaf UMUM Cidadap I',
        'district_id' => $district->id,
        'batch_number' => '1',
        'education_level' => 'UMUM',
        'max_capacity' => 10,
        'is_full' => false,
    ]);

    insertTopDistrictRegistration($district, $batch, 'UMUM', 'Aktif Sukses', 'success');
    insertTopDistrictRegistration($district, $batch, 'UMUM', 'Aktif Pending', 'pending');
    insertTopDistrictRegistration($district, $batch, 'UMUM', 'Dibatalkan', 'canceled');
    insertTopDistrictRegistration($district, $batch, 'SMP', 'Gagal', 'failed');
    insertTopDistrictRegistration($district, $batch, 'SMA', 'Kedaluwarsa', 'expired');

    $row = topDistrictsQuery()->first();

    expect($row->getKey())->not->toBeNull()
        ->and((int) $row->total_registrations)->toBe(2)
        ->and((int) $row->umum_registrations_count)->toBe(2)
        ->and((int) $row->non_umum_registrations_count)->toBe(0);
});

test('top districts counts batches joined by district registrations including global batches', function () {
    $district = District::query()->create([
        'name' => 'Cidadap',
        'code' => '3273260',
    ]);

    $localBatch = Batch::query()->create([
        'name' => 'Mushaf UMUM Cidadap II',
        'district_id' => $district->id,
        'batch_number' => '2',
        'education_level' => 'UMUM',
        'max_capacity' => 10,
        'is_full' => false,
    ]);

    $vipBatch = Batch::query()->create([
        'name' => 'Mushaf VIP I',
        'district_id' => null,
        'batch_number' => 'V1',
        'education_level' => null,
        'max_capacity' => 10,
        'is_full' => false,
    ]);

    insertTopDistrictRegistration($district, $localBatch, 'UMUM', 'Lokal', 'success');
    insertTopDistrictRegistration($district, $vipBatch, 'UMUM', 'VIP Batal', 'canceled');
    insertTopDistrictRegistration($district, $vipBatch, 'UMUM', 'VIP Sukses', 'success');

    $row = topDistrictsQuery()->first();

    // Batch lokal + batch VIP yang diikuti pendaftar aktif. Baris batal tidak
    // menambah batch lain.
    expect($row->getKey())->not->toBeNull()
        ->and((int) $row->total_registrations)->toBe(2)
        ->and((int) $row->batches_count)->toBe(2);
});
