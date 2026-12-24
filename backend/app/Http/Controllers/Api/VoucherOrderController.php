<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\VoucherException;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Voucher;
use App\Models\VoucherOrder;
use App\Services\Midtrans\MidtransReconciliationClient;
use App\Services\Voucher\VoucherOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class VoucherOrderController extends Controller
{
    /**
     * Pengaturan publik untuk form checkout Mitra: batas minimum pesanan dan
     * aturan cashback yang sedang berlaku.
     */
    public function settings(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Pengaturan Mitra.',
            'data' => [
                'min_voucher_qty' => Setting::minVoucherQty(),
                'cashback_per_voucher' => Setting::cashbackPerVoucher(),
                'min_cashback_qty' => Setting::minCashbackQty(),
            ],
        ]);
    }

    /**
     * Checkout voucher: membuat akun Mitra (bila nomor belum terdaftar) dan
     * pesanan dengan nominal yang sudah dikunci saat itu juga.
     */
    public function store(Request $request, VoucherOrderService $service): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'string', 'min:4', 'max:10'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000'],
        ]);

        try {
            $result = $service->createOrder(
                $validated['name'],
                $validated['phone'],
                $validated['pin'],
                (int) $validated['quantity'],
            );
        } catch (VoucherException $e) {
            return $this->voucherErrorResponse($e);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pesanan dibuat.',
            'data' => $this->orderPayload($result['order']) + [
                'created_user' => $result['created_user'],
            ],
        ], 201);
    }

    public function snapToken(string $orderCode, VoucherOrderService $service): JsonResponse
    {
        $order = $this->findOrder($orderCode);
        if ($order instanceof JsonResponse) {
            return $order;
        }

        try {
            $order = $service->issueSnapToken($order);
        } catch (VoucherException $e) {
            return $this->voucherErrorResponse($e);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyiapkan pembayaran. Coba lagi.',
            ], 502);
        }

        return response()->json([
            'success' => true,
            'message' => 'Token pembayaran siap.',
            'data' => [
                'order_code' => $order->order_code,
                'snap_token' => $order->snap_token,
                'client_key' => config('midtrans.client_key'),
                'is_production' => (bool) config('midtrans.is_production'),
            ],
        ]);
    }

    /**
     * Status pesanan untuk halaman hasil. Kode voucher hanya ditampilkan
     * setelah pesanan benar-benar lunas.
     */
    public function show(string $orderCode, VoucherOrderService $service): JsonResponse
    {
        $order = VoucherOrder::query()
            ->where('order_code', $this->normalizeCode($orderCode))
            ->with(['vouchers' => fn ($query) => $query->orderBy('id')])
            ->first();

        if ($order === null) {
            return $this->orderNotFound();
        }

        // Batas bayar lewat: langsung tandai kedaluwarsa walau scheduler
        // belum sempat berjalan (mis. cron cPanel belum aktif).
        $service->expireIfOverdue($order);

        return response()->json([
            'success' => true,
            'data' => $this->orderPayload($order) + [
                'vouchers' => $order->isPaid()
                    ? $order->vouchers->map(fn (Voucher $voucher) => [
                        'code' => $voucher->code,
                        'status' => $voucher->status,
                    ])->values()
                    : [],
            ],
        ]);
    }

    /**
     * Rekonsiliasi manual bila webhook Midtrans tertunda: tanyakan status ke
     * gateway lalu terbitkan voucher dengan aturan yang sama seperti webhook.
     */
    public function sync(
        string $orderCode,
        VoucherOrderService $service,
        MidtransReconciliationClient $client,
    ): JsonResponse {
        $order = $this->findOrder($orderCode);
        if ($order instanceof JsonResponse) {
            return $order;
        }

        $service->expireIfOverdue($order);

        try {
            $order = $service->syncFromGateway($order, $client);
        } catch (VoucherException $e) {
            return $this->voucherErrorResponse($e);
        }

        return response()->json([
            'success' => true,
            'message' => 'Status pesanan diperbarui.',
            'data' => $this->orderPayload($order) + [
                'vouchers' => $order->isPaid()
                    ? $order->vouchers()->orderBy('id')->get(['code', 'status'])
                        ->map(fn (Voucher $voucher) => [
                            'code' => $voucher->code,
                            'status' => $voucher->status,
                        ])->values()
                    : [],
            ],
        ]);
    }

    private function findOrder(string $orderCode): VoucherOrder|JsonResponse
    {
        $order = VoucherOrder::query()
            ->where('order_code', $this->normalizeCode($orderCode))
            ->first();

        return $order ?? $this->orderNotFound();
    }

    private function normalizeCode(string $orderCode): string
    {
        return mb_strtoupper(trim($orderCode));
    }

    /**
     * @return array<string, mixed>
     */
    private function orderPayload(VoucherOrder $order): array
    {
        return [
            'order_code' => $order->order_code,
            'status' => $order->status,
            'quantity' => $order->quantity,
            'unit_price' => $order->unit_price,
            'cashback_per_voucher' => $order->cashback_per_voucher,
            'total_amount' => $order->total_amount,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'expires_at' => $order->expires_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    private function orderNotFound(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Pesanan tidak ditemukan.',
        ], 404);
    }

    private function voucherErrorResponse(VoucherException $e): JsonResponse
    {
        $status = match ($e->errorCode()) {
            'PIN_LOCKED' => 423,
            'INVALID_PIN' => 401,
            'ORDER_NOT_PAYABLE' => 409,
            default => 422,
        };

        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
            'errors' => ['voucher' => [$e->getMessage()]],
        ], $status);
    }
}
