<?php

namespace App\Support;

use Closure;
use Illuminate\Database\QueryException;

/**
 * Mengulang blok kerja yang gagal karena bentrok unique index.
 *
 * Pola pemakaian utamanya adalah "find or create" baris katalog (batch,
 * allocation group) yang bisa balapan saat dua pendaftar pertama datang
 * bersamaan. Pemenang balapan sudah commit ketika unique violation muncul,
 * jadi percobaan berikutnya cukup membaca ulang baris tersebut.
 */
final class RetryOnUniqueViolation
{
    /**
     * @var list<string>
     */
    private const UNIQUE_SQL_STATES = ['23000', '23505'];

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(Closure $callback, int $attempts = 4, int $pauseMicroseconds = 25_000): mixed
    {
        $attempts = max(1, $attempts);

        for ($attempt = 1; ; $attempt++) {
            try {
                return $callback();
            } catch (QueryException $exception) {
                if ($attempt >= $attempts || ! self::isUniqueViolation($exception)) {
                    throw $exception;
                }

                usleep($pauseMicroseconds * $attempt);
            }
        }
    }

    public static function isUniqueViolation(QueryException $exception): bool
    {
        if (! in_array((string) $exception->getCode(), self::UNIQUE_SQL_STATES, true)) {
            return false;
        }

        $message = strtolower($exception->getMessage());

        return str_contains($message, 'unique')
            || str_contains($message, 'duplicate')
            || str_contains($message, 'duplikat');
    }
}
