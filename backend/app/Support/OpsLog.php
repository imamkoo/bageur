<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * Catatan peristiwa penting operasional (funnel pendaftaran & pembayaran).
 *
 * Ditulis ke channel `ops` (file harian terpisah) supaya saat hari-H bisa
 * di-tail tanpa tenggelam di log aplikasi biasa:
 *
 *   tail -f storage/logs/ops-2026-12-15.log
 */
final class OpsLog
{
    /**
     * @param  array<string, mixed>  $context
     */
    public static function info(string $event, array $context = []): void
    {
        Log::channel('ops')->info($event, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function warning(string $event, array $context = []): void
    {
        Log::channel('ops')->warning($event, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function error(string $event, array $context = []): void
    {
        Log::channel('ops')->error($event, $context);
    }
}
