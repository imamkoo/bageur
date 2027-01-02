<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\VoucherException;
use App\Http\Controllers\Controller;
use App\Models\PriceCategory;
use App\Models\Setting;
use App\Models\Voucher;
use App\Models\VoucherOrder;
use App\Models\VoucherOrderItem;
use App\Services\Midtrans\MidtransReconciliationClient;
use App\Services\Voucher\VoucherOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
                'voucher_types' => PriceCategory::query()
                    ->voucherEligible()
                    ->orderBy('sort_order')
                    ->get(['slug', 'name', 'amount'])
                    ->map(fn (PriceCategory $category): array => [
                        'slug' => $category->slug,
                        'name' => $category->name,
                        'price' => (int) $category->amount,
                        'code_prefix' => Voucher::codePrefixFor($category->slug),
                    ])
                    ->values(),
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
            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.price_category_slug' => [
                'required_with:items',
                'string',
                'distinct',
                Rule::exists('price_categories', 'slug')
                    ->where('is_active', true)
                    ->where('requires_pin', false),
            ],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:0', 'max:10000'],
            'quantity' => ['required_without:items', 'integer', 'min:1', 'max:10000'],
        ]);

        $items = $validated['items']
            ?? [['price_category_slug' => 'reguler', 'quantity' => (int) $validated['quantity']]];

        try {
            $result = $service->createOrder(
                $validated['name'],
                $validated['phone'],
                $validated['pin'],
                $items,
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

    /**
     * Checkout untuk Mitra yang sudah memiliki sesi aktif.
     * Identitas pembeli selalu diambil dari token, bukan input form.
     */
    public function storeAuthenticated(Request $request, VoucherOrderService $service): JsonResponse
    {
        $user = $request->user();

        abort_unless($user !== null && $user->isMitra(), 403);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.price_category_slug' => [
                'required',
                'string',
                'distinct',
                Rule::exists('price_categories', 'slug')
                    ->where('is_active', true)
                    ->where('requires_pin', false),
            ],
            'items.*.quantity' => ['required', 'integer', 'min:0', 'max:10000'],
        ]);

        $order = $service->createOrderForMitra($user, $validated['items']);

        return response()->json([
            'success' => true,
            'message' => 'Pesanan dibuat.',
            'data' => $this->orderPayload($order) + [
                'created_user' => false,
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
            ->with([
                'vouchers' => fn ($query) => $query
                    ->with(['priceCategory', 'usedByRegistration'])
                    ->orderBy('id'),
                'items.priceCategory',
            ])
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
                    ? $order->vouchers->map(fn (Voucher $voucher) => $this->voucherPayload($voucher))->values()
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

        $order->loadMissing(['vouchers.priceCategory', 'vouchers.usedByRegistration']);

        return response()->json([
            'success' => true,
            'message' => 'Status pesanan diperbarui.',
            'data' => $this->orderPayload($order) + [
                'vouchers' => $order->isPaid()
                    ? $order->vouchers->sortBy('id')
                        ->map(fn (Voucher $voucher) => $this->voucherPayload($voucher))->values()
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
        $order->loadMissing('items.priceCategory');

        return [
            'order_code' => $order->order_code,
            'status' => $order->status,
            'quantity' => $order->quantity,
            'total_amount' => $order->total_amount,
            'items' => $order->items
                ->sortBy('id')
                ->values()
                ->map(fn (VoucherOrderItem $item): array => [
                    'price_category_slug' => $item->price_category_slug,
                    'name' => $item->categoryName(),
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'cashback_per_voucher' => $item->cashback_per_voucher,
                    'subtotal' => $item->subtotal(),
                ]),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'expires_at' => $order->expires_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function voucherPayload(Voucher $voucher): array
    {
        return [
            'code' => $voucher->code,
            'status' => $voucher->status,
            'price_category_slug' => $voucher->price_category_slug,
            'price_category_name' => $voucher->typeLabel(),
            'expired_at' => $voucher->expired_at?->toIso8601String(),
            'used_at' => $voucher->used_at?->toIso8601String(),
            'payment' => $voucher->usedByRegistration?->total_payment,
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
