<?php

namespace App\Support;

use Closure;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;

/**
 * Lock lintas-proses berbasis cache store.
 *
 * Dipakai untuk operasi yang tidak boleh berjalan paralel untuk entitas yang
 * sama (mis. penerbitan Snap token), tetapi tidak nyaman bila memakai row lock
 * database karena panggilan HTTP ke gateway bisa memakan puluhan detik.
 *
 * Bila store cache tidak mendukung lock (mis. array store saat test), callback
 * dijalankan langsung supaya perilaku aplikasi tidak berubah. Untuk concurrency
 * nyata di production, CACHE_STORE harus database/file/redis.
 */
final class CriticalSection
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(string $key, int $ttlSeconds, int $waitSeconds, Closure $callback): mixed
    {
        $repository = Cache::store();
        $store = $repository instanceof Repository ? $repository->getStore() : $repository;

        if (! $store instanceof LockProvider) {
            return $callback();
        }

        return $store->lock($key, max(1, $ttlSeconds))->block(max(1, $waitSeconds), $callback);
    }
}
