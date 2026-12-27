<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Voucher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReplaceUsedVoucher extends Command
{
    protected $signature = 'voucher:replace-used
        {--mitra= : Nama atau nomor HP Mitra pemilik voucher}
        {--code= : Kode voucher terpakai tertentu (opsional)}
        {--all : Ganti semua voucher terpakai yang cocok (bawaan: hanya bila tunggal)}
        {--dry-run : Tampilkan data saja tanpa mengubah}';

    protected $description = 'Hapus voucher terpakai lalu buat kode voucher pengganti (1 voucher per jalan, atau --all).';

    public function handle(): int
    {
        $code = $this->option('code');
        $mitraSearch = $this->option('mitra');

        if ((! is_string($code) || $code === '') && (! is_string($mitraSearch) || $mitraSearch === '')) {
            $this->error('Masukkan --mitra="nama/no hp" atau --code=KODE.');

            return self::FAILURE;
        }

        $query = Voucher::query()
            ->with(['mitra', 'usedByRegistration'])
            ->where('status', Voucher::STATUS_TERPAKAI);

        if (is_string($code) && $code !== '') {
            $query->where('code', strtoupper(trim($code)));
        } else {
            $mitraIds = User::query()
                ->where('name', 'like', '%'.$mitraSearch.'%')
                ->orWhere('phone_number', 'like', '%'.$mitraSearch.'%')
                ->pluck('id');

            $query->whereIn('mitra_id', $mitraIds);
        }

        $redeemed = $query->orderBy('id')->get();

        if ($redeemed->isEmpty()) {
            $this->warn('Tidak ada voucher terpakai yang cocok.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Kode', 'Status', 'Mitra', 'Nomor HP', 'Pendaftaran', 'Peserta'],
            $redeemed->map(fn (Voucher $v): array => [
                $v->id,
                $v->code,
                $v->status,
                $v->mitra?->name ?? '-',
                $v->mitra?->phone_number ?? '-',
                $v->used_by_registration_id ?? '-',
                $v->usedByRegistration?->name ?? '-',
            ])->all(),
        );

        if ($this->option('dry-run')) {
            $this->info('Dry run: '.$redeemed->count().' voucher terpakai akan dihapus dan diganti kode baru.');

            return self::SUCCESS;
        }

        // Satu jalan = satu voucher, kecuali diminta --all. Tanpa batas ini,
        // --mitra bisa mengganti banyak voucher sekaligus dan Mitra tiba-tiba
        // punya beberapa voucher Tersedia padahal hanya satu yang diminta.
        if ($redeemed->count() > 1 && ! $this->option('all')) {
            $this->error("Ada {$redeemed->count()} voucher terpakai yang cocok. Ganti satu per satu dengan --code=KODE, atau tambahkan --all untuk mengganti semuanya.");

            return self::FAILURE;
        }

        foreach ($redeemed as $voucher) {
            $result = DB::transaction(function () use ($voucher): ?array {
                $locked = Voucher::query()->whereKey($voucher->id)->lockForUpdate()->first();

                if ($locked === null || ! $locked->isRedeemed()) {
                    return null;
                }

                $oldCode = $locked->code;
                $registration = $locked->usedByRegistration;

                if ($registration !== null && $registration->voucher_id === $locked->id) {
                    $registration->update(['voucher_id' => null]);
                }

                $locked->uses()->delete();
                $locked->forceDelete();

                $replacement = Voucher::query()->create([
                    'code' => Voucher::generateCode(Voucher::codePrefixFor($locked->price_category_slug ?? 'reguler')),
                    'mitra_id' => $locked->mitra_id,
                    'voucher_order_id' => $locked->voucher_order_id,
                    'batch_id' => $locked->batch_id,
                    'price_category_slug' => $locked->price_category_slug,
                    'amount' => $locked->amount,
                    'status' => Voucher::STATUS_TERSEDIA,
                    'expired_at' => $locked->expired_at,
                    'created_by' => $locked->created_by,
                    'notes' => $locked->notes,
                ]);

                return ['old' => $oldCode, 'new' => $replacement->code];
            });

            if ($result === null) {
                $this->warn("Voucher {$voucher->code} sudah tidak berstatus terpakai, dilewati.");

                continue;
            }

            $this->info("Voucher {$result['old']} dihapus, dibuat kode baru {$result['new']} (status: tersedia).");
        }

        // Tampilkan sisa voucher Tersedia per Mitra beserta kodenya, supaya
        // bila ada kode lama yang masih Tersedia langsung terlihat.
        foreach ($redeemed->pluck('mitra_id')->filter()->unique() as $mitraId) {
            $availableCodes = Voucher::query()
                ->where('mitra_id', $mitraId)
                ->whereIn('status', [Voucher::STATUS_TERSEDIA, Voucher::STATUS_TERBIT])
                ->orderBy('id')
                ->pluck('code')
                ->all();

            $name = $redeemed->firstWhere('mitra_id', $mitraId)?->mitra?->name ?? "ID {$mitraId}";
            $codes = $availableCodes === [] ? '' : ' ('.implode(', ', $availableCodes).')';

            $this->line("Mitra {$name}: ".count($availableCodes)." voucher Tersedia{$codes}.");

            if (count($availableCodes) > 1) {
                $this->warn('Lebih dari 1 Tersedia. Periksa apakah ada kode lama yang seharusnya dipakai atau dibatalkan.');
            }
        }

        return self::SUCCESS;
    }
}
