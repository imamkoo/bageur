<?php

namespace App\Filament\Resources\Vouchers\Pages;

use App\Filament\Resources\Vouchers\VoucherResource;
use App\Services\Voucher\VoucherService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateVoucher extends CreateRecord
{
    protected static string $resource = VoucherResource::class;

    /**
     * Satu simpan bisa membuat banyak voucher sekaligus, jadi kembali ke
     * daftar voucher agar admin bisa langsung mencetak atau mengatur
     * semuanya, bukan terjebak di halaman edit voucher pertama.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Satu simpan bisa membuat banyak voucher (field "Jumlah voucher").
     * Halaman diarahkan ke voucher pertama dari hasil pembuatan.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $vouchers = app(VoucherService::class)->createVouchers($data, auth()->user());

        return $vouchers->first();
    }
}
