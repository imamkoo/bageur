<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Voucher;
use Illuminate\Console\Command;

class ResetVoucher extends Command
{
    protected $signature = 'voucher:reset
        {code? : Kode voucher yang akan dikembalikan jadi tersedia}
        {--mitra= : Nama atau nomor HP Mitra untuk mencari voucher terpakai}
        {--dry-run : Tampilkan data saja tanpa mengubah}';

    protected $description = 'Kembalikan voucher terpakai menjadi tersedia (koreksi admin).';

    public function handle(): int
    {
        $code = $this->argument('code');
        $mitraSearch = $this->option('mitra');

        $query = Voucher::query()->with(['mitra', 'usedByRegistration']);

        if (is_string($code) && $code !== '') {
            $query->where('code', strtoupper(trim($code)));
        } elseif (is_string($mitraSearch) && $mitraSearch !== '') {
            $mitraIds = User::query()
                ->where('name', 'like', '%'.$mitraSearch.'%')
                ->orWhere('phone_number', 'like', '%'.$mitraSearch.'%')
                ->pluck('id');
            $query->whereIn('mitra_id', $mitraIds);
        } else {
            $this->error('Masukkan kode voucher atau --mitra="nama/no hp".');

            return self::FAILURE;
        }

        $vouchers = $query->orderBy('id')->get();

        if ($vouchers->isEmpty()) {
            $this->warn('Voucher tidak ditemukan.');

            return self::FAILURE;
        }

        $this->table(
            ['ID', 'Kode', 'Status', 'Mitra', 'Nomor HP', 'Pendaftaran', 'Peserta'],
            $vouchers->map(fn (Voucher $v): array => [
                $v->id,
                $v->code,
                $v->status,
                $v->mitra?->name ?? '-',
                $v->mitra?->phone_number ?? '-',
                $v->used_by_registration_id ?? '-',
                $v->usedByRegistration?->name ?? '-',
            ])->all(),
        );

        $redeemed = $vouchers->filter(fn (Voucher $v): bool => $v->isRedeemed());

        if ($redeemed->isEmpty()) {
            $this->info('Tidak ada voucher terpakai yang perlu dikembalikan.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->info('Dry run: '.$redeemed->count().' voucher terpakai akan dikembalikan menjadi tersedia.');

            return self::SUCCESS;
        }

        foreach ($redeemed as $voucher) {
            $voucher->resetRedemption();
            $this->info("Voucher {$voucher->code} dikembalikan menjadi tersedia (status: {$voucher->fresh()->status}).");
        }

        return self::SUCCESS;
    }
}
