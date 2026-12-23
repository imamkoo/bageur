<?php

namespace App\Services\Allocation;

use App\Exceptions\BatchCapacityExceededException;
use App\Exceptions\PageAllocationContentionException;
use App\Models\Batch;
use App\Models\PageReservation;
use App\Models\Registration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use LogicException;

class PageAllocationService
{
    public function claim(Batch $batch): PageReservation
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('claim requires transaction');
        } for ($try = 0; $try < 5; $try++) {
            $b = Batch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            Validator::make(
                ['max_capacity' => $b->max_capacity],
                ['max_capacity' => ['required', 'integer', 'between:1,603']],
            )->validate();
            $holdingStatuses = Batch::holdingPaymentStatusesSql();
            $cutoff = now()->subMinutes(Registration::paymentWindowMinutes())->format('Y-m-d H:i:s');
            $isHolding = fn (string $alias): string => "{$alias}.payment_status in ({$holdingStatuses}) and ({$alias}.payment_status != 'pending' or {$alias}.payment_expires_at > '{$cutoff}' or ({$alias}.payment_expires_at is null and {$alias}.created_at > '{$cutoff}'))";

            // Reservasi aktif milik pendaftaran yang sudah batal/gagal/kedaluwarsa
            // atau dihapus tidak boleh menahan halaman: lepas dulu slot aktifnya.
            $staleReservationIds = DB::table('page_reservations as pr')
                ->join('registrations as pr_rg', 'pr_rg.id', '=', 'pr.registration_id')
                ->where('pr.batch_id', $b->id)
                ->whereNotNull('pr.active_slot')
                ->whereIn('pr.status', ['held', 'paid'])
                ->whereRaw("(pr_rg.deleted_at is not null or not ({$isHolding('pr_rg')}))")
                ->pluck('pr.id');

            foreach (PageReservation::query()->whereIn('id', $staleReservationIds)->get() as $staleReservation) {
                $this->release($staleReservation, 'system', 'stale_non_active');
            }

            // Halaman terpakai = reservasi aktif milik pendaftaran yang masih
            // memegang kursi (pending dalam jendela bayar, lunas, perlu tinjauan)
            // atau tanpa pendaftaran, ditambah pendaftaran lama tanpa reservasi
            // yang masih memegang kursi. Baris batal/gagal/kedaluwarsa tidak
            // menahan halaman.
            $used = PageReservation::query()
                ->where('batch_id', $b->id)
                ->whereNotNull('active_slot')
                ->whereIn('status', ['held', 'paid'])
                ->pluck('page_number')
                ->all();

            $legacy = Registration::query()
                ->where('batch_id', $b->id)
                ->whereNull('deleted_at')
                ->whereDoesntHave('pageReservation')
                ->whereRaw($isHolding('registrations'))
                ->pluck('page_number')
                ->all();

            $used = array_flip(array_merge($used, $legacy));
            $page = null;
            for ($i = 1; $i <= $b->max_capacity; $i++) {
                if (! isset($used[$i])) {
                    $page = $i;
                    break;
                }
            } if ($page === null) {
                throw new BatchCapacityExceededException('Batch capacity exceeded');
            } try {
                $r = PageReservation::create(['batch_id' => $b->id, 'page_number' => $page, 'status' => 'held', 'active_slot' => $b->id.':'.$page, 'held_at' => now()]);
                DB::table('page_allocation_events')->insert(['page_reservation_id' => $r->id, 'to_page' => $page, 'action' => 'allocated', 'actor' => 'system', 'created_at' => now()]);

                return $r;
            } catch (QueryException $e) {
                if (! in_array($e->getCode(), ['23000', '23505'], true)) {
                    throw $e;
                }
            }
        } throw new PageAllocationContentionException('Could not allocate page');
    }

    public function assignTo(PageReservation $r, Registration $reg): void
    {
        $r->update(['registration_id' => $reg->id]);
    }

    public function release(PageReservation $r, string $actor, string $reason): void
    {
        $r->update(['status' => 'released', 'active_slot' => null, 'released_at' => now(), 'release_reason' => $reason, 'released_by' => $actor]);
        DB::table('page_allocation_events')->insert(['page_reservation_id' => $r->id, 'registration_id' => $r->registration_id, 'from_page' => $r->page_number, 'action' => 'released', 'actor' => $actor, 'reason' => $reason, 'created_at' => now()]);
    }
}
