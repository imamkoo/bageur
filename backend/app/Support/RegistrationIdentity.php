<?php

namespace App\Support;

use App\Exceptions\DuplicateRegistrationException;
use App\Exceptions\RegistrationIdentityBusyException;
use App\Models\Registration;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Aturan "satu identitas, satu pendaftaran".
 *
 * Identitas peserta adalah NIK bila diisi, atau pasangan nomor HP + nama.
 * Keduanya disimpan sebagai hash (bukan nilai mentah) supaya pencarian unik
 * murah dan data pribadi tidak tergandakan. Hash hanya dipegang pendaftaran
 * yang memblokir; pendaftaran yang dibatalkan/gagal/soft-deleted melepasnya.
 */
final class RegistrationIdentity
{
    /** Status pembayaran yang membuat identitas tetap terpakai. */
    public const BLOCKING_STATUSES = ['pending', 'success', 'payment_exception_needs_review'];

    public static function isBlockingStatus(?string $status): bool
    {
        return in_array((string) $status, self::BLOCKING_STATUSES, true);
    }

    /**
     * @return array{nik_hash: ?string, phone_name_hash: ?string}
     */
    public static function hashesFor(?string $nik, ?string $name, ?string $phone): array
    {
        return [
            'nik_hash' => self::nikHash($nik),
            'phone_name_hash' => self::phoneNameHash($phone, $name),
        ];
    }

    public static function nikHash(?string $nik): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $nik) ?? '';

        if ($digits === '') {
            return null;
        }

        return hash('sha256', 'nik:'.$digits);
    }

    public static function phoneNameHash(?string $phone, ?string $name): ?string
    {
        $phone = IndonesianPhone::normalizeWhatsAppTarget((string) $phone);
        $name = self::normalizeName((string) $name);

        if ($phone === '' || $name === '') {
            return null;
        }

        return hash('sha256', 'phone_name:'.$phone.'|'.$name);
    }

    public static function normalizeName(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }

    /**
     * Pendaftaran lain yang masih memegang salah satu hash ini.
     *
     * @param  array{nik_hash?: ?string, phone_name_hash?: ?string}  $hashes
     */
    public static function findBlocking(array $hashes, ?int $exceptRegistrationId = null): ?Registration
    {
        $nikHash = $hashes['nik_hash'] ?? null;
        $phoneNameHash = $hashes['phone_name_hash'] ?? null;

        if ($nikHash === null && $phoneNameHash === null) {
            return null;
        }

        return Registration::query()
            ->where(function ($query) use ($nikHash, $phoneNameHash): void {
                if ($nikHash !== null) {
                    $query->orWhere('nik_hash', $nikHash);
                }

                if ($phoneNameHash !== null) {
                    $query->orWhere('phone_name_hash', $phoneNameHash);
                }
            })
            ->when($exceptRegistrationId !== null, fn ($query) => $query->whereKeyNot($exceptRegistrationId))
            ->whereIn('payment_status', self::BLOCKING_STATUSES)
            ->orderBy('id')
            ->first();
    }

    /**
     * Jalankan pendaftaran di bawah kunci identitas (satu kunci per hash,
     * urut agar tidak deadlock) lalu petakan bentrok database menjadi pesan
     * duplikat yang ramah.
     *
     * @param  array{nik_hash?: ?string, phone_name_hash?: ?string}  $hashes
     * @param  Closure(): mixed  $callback
     */
    public static function guard(array $hashes, Closure $callback): mixed
    {
        $run = function () use ($hashes, $callback): mixed {
            $existing = self::findBlocking($hashes);

            if ($existing !== null) {
                throw new DuplicateRegistrationException($existing);
            }

            try {
                return $callback();
            } catch (UniqueConstraintViolationException $exception) {
                // Di dalam transaksi pemanggil (mis. voucher) snapshot bisa
                // belum melihat baris pemenang; biarkan controller memetakan
                // setelah transaksi dibatalkan.
                if (DB::transactionLevel() > 0) {
                    throw $exception;
                }

                $existing = self::findBlocking($hashes);

                if ($existing === null) {
                    throw $exception;
                }

                throw new DuplicateRegistrationException($existing);
            }
        };

        try {
            return self::withLocks($hashes, $run);
        } catch (LockTimeoutException $exception) {
            throw new RegistrationIdentityBusyException(previous: $exception);
        }
    }

    /**
     * @param  array{nik_hash?: ?string, phone_name_hash?: ?string}  $hashes
     */
    private static function withLocks(array $hashes, Closure $callback): mixed
    {
        $keys = array_values(array_unique(array_filter([
            $hashes['nik_hash'] ?? null,
            $hashes['phone_name_hash'] ?? null,
        ])));
        sort($keys);

        $run = function (int $index) use (&$run, $keys, $callback): mixed {
            if (! isset($keys[$index])) {
                return $callback();
            }

            return CriticalSection::run(
                'register-identity:'.$keys[$index],
                90,
                15,
                fn (): mixed => $run($index + 1),
            );
        };

        return $run(0);
    }

    /**
     * Isi hash untuk data lama. Hanya pendaftaran blocking (tidak soft-deleted)
     * yang mendapat hash, dan hanya bila hash itu belum dipegang baris lain;
     * duplikat lama dibiarkan NULL agar unique index bisa dipasang.
     *
     * @return array{hashed: int, skipped: int}
     */
    public static function backfill(int $chunkSize = 500): array
    {
        $stats = ['hashed' => 0, 'skipped' => 0];

        DB::table('registrations')
            ->whereNull('deleted_at')
            ->whereIn('payment_status', self::BLOCKING_STATUSES)
            ->whereNull('nik_hash')
            ->whereNull('phone_name_hash')
            ->orderBy('id')
            ->chunkById($chunkSize, function ($rows) use (&$stats): void {
                $candidates = $rows->map(fn ($row): array => [
                    'id' => $row->id,
                    ...self::hashesFor($row->nik, $row->name, $row->phone_number),
                ]);

                // Hanya hash kandidat di chunk ini yang perlu dicek, sehingga
                // backfill tetap beberapa query per chunk, bukan per baris.
                $usedNik = DB::table('registrations')
                    ->whereIn('nik_hash', $candidates->pluck('nik_hash')->filter()->unique()->values())
                    ->pluck('nik_hash')
                    ->flip()
                    ->all();
                $usedPhone = DB::table('registrations')
                    ->whereIn('phone_name_hash', $candidates->pluck('phone_name_hash')->filter()->unique()->values())
                    ->pluck('phone_name_hash')
                    ->flip()
                    ->all();

                foreach ($candidates as $candidate) {
                    $nikHash = $candidate['nik_hash'];
                    $phoneNameHash = $candidate['phone_name_hash'];

                    if ($nikHash !== null && isset($usedNik[$nikHash])) {
                        $nikHash = null;
                    }

                    if ($phoneNameHash !== null && isset($usedPhone[$phoneNameHash])) {
                        $phoneNameHash = null;
                    }

                    if ($nikHash === null && $phoneNameHash === null) {
                        $stats['skipped']++;

                        continue;
                    }

                    DB::table('registrations')->where('id', $candidate['id'])->update([
                        'nik_hash' => $nikHash,
                        'phone_name_hash' => $phoneNameHash,
                    ]);

                    if ($nikHash !== null) {
                        $usedNik[$nikHash] = true;
                    }

                    if ($phoneNameHash !== null) {
                        $usedPhone[$phoneNameHash] = true;
                    }

                    $stats['hashed']++;
                }
            });

        return $stats;
    }
}
