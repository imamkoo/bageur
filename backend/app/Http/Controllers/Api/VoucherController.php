<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\VoucherException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Voucher\VoucherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VoucherController extends Controller
{
    /**
     * Cek publik kode voucher: valid, belum dipakai, belum kedaluwarsa.
     * Tidak pernah membocorkan data peserta atau relawan.
     */
    public function verify(Request $request, VoucherService $service): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:10'],
            'edition' => ['sometimes', 'nullable', 'string', 'max:32'],
        ]);

        try {
            $voucher = $service->validateVoucher($validated['code'], $validated['edition'] ?? null);
        } catch (VoucherException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => ['code' => [$e->getMessage()]],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Voucher valid.',
            'data' => [
                'code' => $voucher->code,
                'status' => $voucher->status,
                'expired_at' => $voucher->expired_at?->toIso8601String(),
                'price_category_slug' => $voucher->price_category_slug,
            ],
        ]);
    }

    /**
     * Login ringan relawan: nomor HP + PIN. Tidak membuat session; PIN
     * dikirim ulang di setiap request berikutnya (cocok untuk koneksi 3T).
     */
    public function volunteerLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'volunteer_phone' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'string', 'max:10'],
        ]);

        try {
            $user = $this->authenticateVolunteer($validated['volunteer_phone'], $validated['pin']);
        } catch (VoucherException $e) {
            return $this->voucherErrorResponse($e);
        }

        return response()->json([
            'success' => true,
            'message' => 'Login relawan berhasil.',
            'data' => [
                'name' => $user->name,
                'phone_number' => $user->phone_number,
            ],
        ]);
    }

    /**
     * Pendaftaran relawan mandiri. Akun dibuat dengan status menunggu:
     * admin harus menyetujui sebelum relawan bisa masuk.
     */
    public function volunteerRegister(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'volunteer_phone' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'string', 'min:4', 'max:10'],
        ]);

        if (User::query()->where('phone_number', $validated['volunteer_phone'])->exists()) {
            throw ValidationException::withMessages([
                'volunteer_phone' => 'Nomor HP sudah terdaftar.',
            ]);
        }

        User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['volunteer_phone'].'@relawan.local',
            'phone_number' => $validated['volunteer_phone'],
            'role' => 'volunteer',
            'password' => Str::random(40),
            'volunteer_pin_hash' => $validated['pin'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pendaftaran diterima. Akun aktif setelah disetujui admin.',
        ], 201);
    }

    /**
     * Daftarkan banyak peserta sekaligus. Setiap item punya transaction
     * sendiri: satu gagal tidak membatalkan yang lain. Idempotency key
     * membuat retry setelah timeout tidak menduplikasi pendaftaran.
     */
    public function bulkRegister(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'volunteer_phone' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'string', 'max:10'],
            'idempotency_key' => ['required', 'string', 'max:64'],
            'registrations' => ['required', 'array', 'min:1', 'max:50'],
            'registrations.*.voucher_code' => ['required', 'string', 'max:10'],
        ]);

        try {
            $user = $this->authenticateVolunteer($validated['volunteer_phone'], $validated['pin']);
        } catch (VoucherException $e) {
            return $this->voucherErrorResponse($e);
        }

        $cacheKey = 'voucher:bulk:'.$user->id.':'.$validated['idempotency_key'];

        if (Cache::has($cacheKey)) {
            return response()->json([
                'success' => true,
                'message' => 'Hasil sebelumnya (idempoten).',
                'data' => ['results' => Cache::get($cacheKey)],
            ]);
        }

        $registrationController = app(RegistrationController::class);
        $results = [];

        // Item mentah (bukan $validated) agar seluruh field pendaftaran ikut
        // diteruskan; store() memvalidasi penuh tiap item.
        foreach (array_values($request->input('registrations')) as $index => $item) {
            $response = $registrationController->store(Request::create('/api/register', 'POST', $item));
            $body = $response->getData(true);
            $success = $response->getStatusCode() < 300;

            $results[] = [
                'index' => $index,
                'success' => $success,
                'registration_code' => $success ? ($body['data']['registration_code'] ?? null) : null,
                'error' => $success
                    ? null
                    : ($body['errors']['voucher_code'][0]
                        ?? collect($body['errors'] ?? [])->flatten()->first()
                        ?? $body['message']
                        ?? 'Gagal mendaftarkan peserta'),
            ];
        }

        Cache::put($cacheKey, $results, now()->addDay());

        return response()->json([
            'success' => true,
            'data' => ['results' => $results],
        ]);
    }

    /**
     * Voucher milik relawan yang login (PIN), 50 terbaru.
     */
    public function myVouchers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'volunteer_phone' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'string', 'max:10'],
        ]);

        try {
            $user = $this->authenticateVolunteer($validated['volunteer_phone'], $validated['pin']);
        } catch (VoucherException $e) {
            return $this->voucherErrorResponse($e);
        }

        $vouchers = Voucher::query()
            ->where('volunteer_id', $user->id)
            ->latest('id')
            ->with('usedByRegistration:id,total_payment')
            ->get(['code', 'status', 'amount', 'expired_at', 'used_at', 'used_by_registration_id']);

        return response()->json([
            'success' => true,
            'data' => $vouchers->map(fn (Voucher $voucher) => [
                'code' => $voucher->code,
                'status' => $voucher->status,
                'amount' => $voucher->amount,
                'expired_at' => $voucher->expired_at,
                'used_at' => $voucher->used_at,
                'payment' => $voucher->usedByRegistration?->total_payment,
            ]),
        ]);
    }

    private function authenticateVolunteer(string $phone, string $pin): User
    {
        $user = User::query()->where('phone_number', $phone)->first();

        if ($user === null) {
            throw new VoucherException('INVALID_PIN', 'PIN salah');
        }

        $user->verifyVolunteerPin($pin);

        if ($user->volunteer_approved_at === null) {
            throw new VoucherException('VOLUNTEER_NOT_APPROVED', 'Akun relawan menunggu persetujuan admin.');
        }

        return $user;
    }

    private function voucherErrorResponse(VoucherException $e): JsonResponse
    {
        $status = match ($e->errorCode()) {
            'PIN_LOCKED' => 423,
            'INVALID_PIN' => 401,
            'VOLUNTEER_NOT_APPROVED' => 403,
            default => 422,
        };

        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
            'errors' => ['voucher' => [$e->getMessage()]],
        ], $status);
    }
}
