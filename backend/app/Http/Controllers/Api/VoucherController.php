<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\VoucherException;
use App\Http\Controllers\Controller;
use App\Jobs\SendRegistrationProofEmail;
use App\Models\Registration;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherUse;
use App\Services\Voucher\VoucherService;
use App\Support\IndonesianPhone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;

class VoucherController extends Controller
{
    /**
     * Cek publik kode voucher: valid, belum dipakai, belum kedaluwarsa.
     * Tidak pernah membocorkan data peserta atau Mitra.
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
                'price_category_name' => $voucher->typeLabel(),
            ],
        ]);
    }

    /**
     * Login ringan Mitra: nomor HP + PIN. Tidak membuat session; PIN dikirim
     * ulang di setiap request berikutnya (cocok untuk koneksi 3T).
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'string', 'max:10'],
        ]);

        try {
            $user = $this->authenticateMitra($validated['phone'], $validated['pin']);
        } catch (VoucherException $e) {
            return $this->voucherErrorResponse($e);
        }

        $token = $user->createToken('mitra-app', ['mitra'], now()->addDays(90));

        return response()->json([
            'success' => true,
            'message' => 'Login Mitra berhasil.',
            'data' => [
                'token' => $token->plainTextToken,
                'name' => $user->name,
                'phone_number' => $user->phone_number,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user !== null && $this->isMitraSession($user), 403, 'Akun ini bukan Mitra.');

        return response()->json([
            'success' => true,
            'data' => [
                'name' => $user->name,
                'phone_number' => $user->phone_number,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user !== null && $this->isMitraSession($user), 403, 'Akun ini bukan Mitra.');

        $user->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout Mitra berhasil.',
        ]);
    }

    /**
     * Daftarkan banyak peserta sekaligus. Setiap item punya transaction
     * sendiri: satu gagal tidak membatalkan yang lain. Idempotency key
     * membuat retry setelah timeout tidak menduplikasi pendaftaran.
     */
    public function bulkRegister(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:64'],
            'registrations' => ['required', 'array', 'min:1', 'max:50'],
            'registrations.*.voucher_code' => ['required', 'string', 'max:10'],
        ]);

        try {
            $user = $this->resolveMitra($request);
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
     * Voucher milik Mitra yang login (PIN), 50 terbaru.
     */
    public function myVouchers(Request $request): JsonResponse
    {
        try {
            $user = $this->resolveMitra($request);
        } catch (VoucherException $e) {
            return $this->voucherErrorResponse($e);
        }

        $vouchers = Voucher::query()
            ->where('mitra_id', $user->id)
            ->latest('id')
            ->with(['usedByRegistration:id,total_payment', 'priceCategory:id,slug,name'])
            ->get(['code', 'status', 'amount', 'price_category_slug', 'expired_at', 'used_at', 'used_by_registration_id']);

        return response()->json([
            'success' => true,
            'data' => $vouchers->map(fn (Voucher $voucher) => [
                'code' => $voucher->code,
                'status' => $voucher->status,
                'amount' => $voucher->amount,
                'price_category_slug' => $voucher->price_category_slug,
                'price_category_name' => $voucher->priceCategory?->name ?? $voucher->typeLabel(),
                'expired_at' => $voucher->expired_at,
                'used_at' => $voucher->used_at,
                'payment' => $voucher->usedByRegistration?->total_payment,
            ]),
        ]);
    }

    /**
     * Peserta yang didaftarkan memakai voucher milik Mitra yang login.
     * Data ringkas saja: tanpa NIK, alamat, email, atau nomor HP peserta.
     */
    public function participants(Request $request): JsonResponse
    {
        try {
            $user = $this->resolveMitra($request);
        } catch (VoucherException $e) {
            return $this->voucherErrorResponse($e);
        }

        // Peserta dihitung dari voucher yang kini milik Mitra. Riwayat
        // voucher_uses menjaga peserta tetap terlihat bila tautan voucher_id
        // pada pendaftaran sudah dilepas.
        $registrationIdsFromUses = VoucherUse::query()
            ->whereHas('voucher', fn ($query) => $query->withTrashed()->where('mitra_id', $user->id))
            ->whereNotNull('registration_id')
            ->select('registration_id');

        $registrations = Registration::query()
            ->with([
                'voucher',
                'voucherUses' => fn ($query) => $query->latest('id'),
                'voucherUses.voucher' => fn ($query) => $query->withTrashed(),
            ])
            ->where(function ($query) use ($registrationIdsFromUses, $user): void {
                $query->whereHas('voucher', fn ($voucher) => $voucher->where('mitra_id', $user->id))
                    ->orWhereIn('id', $registrationIdsFromUses);
            })
            ->latest('id')
            ->limit(100)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $registrations->map(function (Registration $registration): array {
                $voucher = $registration->voucher ?? $registration->voucherUses->first()?->voucher;

                return [
                    'id' => $registration->id,
                    'registration_code' => $registration->registration_code,
                    'name' => $registration->name,
                    'edition' => $registration->edition,
                    'education_level' => $registration->education_level,
                    'payment_status' => $registration->payment_status,
                    'registration_date' => $registration->created_at?->toIso8601String(),
                    'voucher_code' => $voucher?->code,
                    'voucher_type' => $voucher?->typeLabel(),
                ];
            }),
        ]);
    }

    /**
     * Kirim ulang tiket pendaftaran (kode + QR) ke email peserta yang
     * didaftarkan memakai voucher Mitra yang sedang login.
     */
    public function resendProofEmail(Request $request, Registration $registration): JsonResponse
    {
        try {
            $user = $this->resolveMitra($request);
        } catch (VoucherException $e) {
            return $this->voucherErrorResponse($e);
        }

        if (! $this->mitraOwnsRegistration($user, $registration)) {
            return response()->json([
                'success' => false,
                'message' => 'Peserta tidak ditemukan.',
            ], 404);
        }

        if (blank($registration->email)) {
            return response()->json([
                'success' => false,
                'message' => 'Peserta belum memiliki email.',
            ], 422);
        }

        SendRegistrationProofEmail::dispatch($registration);

        return response()->json([
            'success' => true,
            'message' => 'Tiket akan dikirim ulang ke email peserta.',
        ], 202);
    }

    private function mitraOwnsRegistration(User $user, Registration $registration): bool
    {
        if ($registration->voucher_id !== null) {
            $ownsVoucher = Voucher::query()
                ->withTrashed()
                ->whereKey($registration->voucher_id)
                ->where('mitra_id', $user->id)
                ->exists();

            if ($ownsVoucher) {
                return true;
            }
        }

        return VoucherUse::query()
            ->where('registration_id', $registration->id)
            ->whereHas('voucher', fn ($query) => $query->withTrashed()->where('mitra_id', $user->id))
            ->exists();
    }

    /**
     * Sesi Mitra = user ber-role Mitra atau token dengan ability "mitra"
     * (token hasil login PIN). Token Peserta murni tidak boleh lolos.
     */
    private function isMitraSession(User $user): bool
    {
        if ($user->isMitra()) {
            return true;
        }

        $token = $user->currentAccessToken();

        return $token instanceof PersonalAccessToken && $token->can('mitra');
    }

    private function resolveMitra(Request $request): User
    {
        if ($request->bearerToken() !== null) {
            $token = PersonalAccessToken::findToken($request->bearerToken());
            $user = $token?->tokenable;

            if (
                $user instanceof User
                && ($user->isMitra() || $token->can('mitra'))
                && ($token->expires_at === null || $token->expires_at->isFuture())
            ) {
                return $user;
            }

            throw new VoucherException('INVALID_PIN', 'Sesi Mitra tidak valid. Silakan masuk kembali.');
        }

        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'string', 'max:10'],
        ]);

        return $this->authenticateMitra($validated['phone'], $validated['pin']);
    }

    private function authenticateMitra(string $phone, string $pin): User
    {
        $phone = IndonesianPhone::normalizeWhatsAppTarget($phone);
        $user = User::query()->where('phone_number', $phone)->first();

        if ($user === null) {
            throw new VoucherException('INVALID_PIN', 'PIN salah');
        }

        $user->verifyMitraPin($pin);

        return $user;
    }

    private function voucherErrorResponse(VoucherException $e): JsonResponse
    {
        $status = match ($e->errorCode()) {
            'PIN_LOCKED' => 423,
            'INVALID_PIN' => 401,
            default => 422,
        };

        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
            'errors' => ['voucher' => [$e->getMessage()]],
        ], $status);
    }
}
