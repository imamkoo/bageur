<?php

use App\Http\Controllers\Api\AppDownloadController;
use App\Http\Controllers\Api\AppVersionController;
use App\Http\Controllers\Api\BatchController;
use App\Http\Controllers\Api\CommunityController;
use App\Http\Controllers\Api\DistrictController;
use App\Http\Controllers\Api\MaintenanceAppReleaseCacheController;
use App\Http\Controllers\Api\MaintenanceMigrateController;
use App\Http\Controllers\Api\MaintenanceOutboxStatusController;
use App\Http\Controllers\Api\MaintenanceResetDataController;
use App\Http\Controllers\Api\MidtransController;
use App\Http\Controllers\Api\MosqueController;
use App\Http\Controllers\Api\ParticipantController;
use App\Http\Controllers\Api\PriceCategoryController;
use App\Http\Controllers\Api\RegistrationCampaignController;
use App\Http\Controllers\Api\RegistrationController;
use App\Http\Controllers\Api\RegistrationProofEmailController;
use App\Http\Controllers\Api\SchoolNameMatchController;
use App\Http\Controllers\Api\SchoolOptionController;
use App\Http\Controllers\Api\SupportComplaintController;
use App\Http\Controllers\Api\SupportInformationController;
use App\Http\Controllers\Api\UniversityController;
use App\Http\Controllers\Api\VoucherController;
use App\Http\Controllers\Api\VoucherOrderController;
use App\Http\Controllers\Api\WhatsAppAuthController;
use App\Http\Controllers\Api\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:20,1,register')->post('/register', [RegistrationController::class, 'store']);
Route::middleware('throttle:30,1,midtrans-snap')->post('/midtrans/snap-token', [MidtransController::class, 'createSnapToken']);
Route::middleware('throttle:30,1,midtrans-sync')->post('/midtrans/sync-status', [MidtransController::class, 'syncStatus']);
Route::post('/midtrans/notification', [MidtransController::class, 'notification']);
Route::middleware('throttle:120,1,price-categories')->get('/price-categories', [PriceCategoryController::class, 'index']);
Route::middleware('throttle:10,1,pin-verify')->post('/price-categories/{slug}/verify-pin', [PriceCategoryController::class, 'verifyPin']);
Route::middleware('throttle:60,1,status-lookup')->get('/registrations/status', [RegistrationController::class, 'statusLookup']);
Route::middleware('throttle:60,1,status-code')->get('/registrations/{registrationCode}/status', [RegistrationController::class, 'status']);
Route::middleware('throttle:60,1,proof-qr')->get('/registrations/{registrationCode}/qr.png', [RegistrationProofEmailController::class, 'qr']);
Route::middleware('throttle:120,1,campaign-status')->get('/registration-campaign/status', [RegistrationCampaignController::class, 'status']);
Route::middleware('throttle:120,1,community-read')->get('/communities', [CommunityController::class, 'index']);
Route::middleware('throttle:10,1,community-create')->post('/communities', [CommunityController::class, 'store']);
Route::middleware('throttle:5,1,support-complaint')->post('/support-complaints', [SupportComplaintController::class, 'store']);

Route::middleware('throttle:120,1,public-read')->group(function () {
    Route::apiResource('districts', DistrictController::class)->only(['index', 'show']);
    Route::apiResource('universities', UniversityController::class)->only(['index', 'show']);
    Route::apiResource('batches', BatchController::class)->only(['index', 'show']);
    Route::apiResource('mosques', MosqueController::class)->only(['index', 'show']);
    Route::get('/school-options', SchoolOptionController::class);
    Route::get('/school-options/match', SchoolNameMatchController::class);
    Route::get('/support-information', SupportInformationController::class);
    Route::get('/app-version', AppVersionController::class);
    Route::get('/app-download', AppDownloadController::class)->name('app.download');
});

// Endpoint internal lain tetap bisa ditempatkan di sini jika membutuhkan API key.
Route::middleware('check.api.key')->group(function () {
    //
});

// Deploy maintenance: token-guarded `migrate --force` called by the deploy
// pipeline after the archive upload, because the host has no shell.
// Returns 404 when DEPLOY_MAINTENANCE_TOKEN is unset (fail closed).
Route::post('/maintenance/migrate', [MaintenanceMigrateController::class, 'migrate']);

// Deploy maintenance: hapus cache metadata release APK agar `/api/app-version`
// langsung memakai URL lokal setelah job android selesai mengunggah APK.
// Token sama dengan migrate; 404 bila token belum di-set.
Route::post('/maintenance/app-release/clear-cache', [MaintenanceAppReleaseCacheController::class, 'clear']);

// Deploy maintenance: read-only outbox status for operators (same token).
// Counts only, never registration data. Returns 404 when the token is unset.
Route::get('/maintenance/outbox-status', [MaintenanceOutboxStatusController::class, 'status']);

// Deploy maintenance: reset test/transactional data via `data:reset-test --force`.
// Token-guarded, same token as migrate. Returns 404 when token unset (fail closed).
Route::post('/maintenance/reset-test-data', [MaintenanceResetDataController::class, 'reset']);

// Voucher: verifikasi publik dibatasi ketat untuk mencegah brute force kode.
Route::middleware('throttle:10,1,voucher-verify')->post('/vouchers/verify', [VoucherController::class, 'verify']);

Route::middleware('throttle:10,1,wa-otp-request')->post('/auth/whatsapp/request-otp', [WhatsAppAuthController::class, 'requestOtp']);
Route::middleware('throttle:10,1,wa-otp-verify')->post('/auth/whatsapp/verify-otp', [WhatsAppAuthController::class, 'verifyOtp']);

// Reverse OTP WhatsApp resmi Meta: kirim pesan berisi kode dari WhatsApp sendiri.
Route::middleware('throttle:10,1,wa-reverse-start')->post('/auth/whatsapp/reverse/start', [WhatsAppAuthController::class, 'startReverse']);
Route::middleware('throttle:120,1,wa-reverse-status')->get('/auth/whatsapp/reverse/status', [WhatsAppAuthController::class, 'reverseStatus']);

// Status siap/tidaknya login WhatsApp (tanpa detail config), untuk bypass sementara.
Route::middleware('throttle:120,1,wa-status')->get('/auth/whatsapp/status', [WhatsAppAuthController::class, 'whatsappStatus']);

// Webhook WhatsApp Cloud API Meta (verifikasi + pesan masuk).
Route::get('/webhooks/whatsapp/meta', [WhatsAppWebhookController::class, 'verify']);
Route::post('/webhooks/whatsapp/meta', [WhatsAppWebhookController::class, 'receive']);

Route::middleware(['auth:sanctum', 'throttle:60,1,wa-session'])->group(function () {
    Route::get('/auth/me', [WhatsAppAuthController::class, 'me']);
    Route::post('/auth/refresh', [WhatsAppAuthController::class, 'refresh']);
    Route::post('/auth/logout', [WhatsAppAuthController::class, 'logout']);
    Route::get('/participant/registrations', [ParticipantController::class, 'registrations']);
    Route::post('/registrations/{registration}/resend-proof-email', [RegistrationProofEmailController::class, 'resend'])
        ->middleware('throttle:5,1,proof-email-resend');
});

// Mitra: login ringan HP + PIN dan daftar voucher miliknya. Throttle ketat
// untuk mencegah brute force PIN.
Route::middleware('throttle:10,1,mitra-pin')->group(function () {
    Route::post('/mitra/login', [VoucherController::class, 'login']);
    Route::post('/mitra/my-vouchers', [VoucherController::class, 'myVouchers']);
});

Route::middleware(['auth:sanctum', 'throttle:60,1,mitra-session'])->group(function () {
    Route::get('/mitra/me', [VoucherController::class, 'me']);
    Route::post('/mitra/logout', [VoucherController::class, 'logout']);
});

// Daftar peserta yang memakai voucher Mitra (token bearer atau HP + PIN).
Route::middleware('throttle:60,1,mitra-session')->get('/mitra/participants', [VoucherController::class, 'participants']);

Route::middleware('throttle:60,1,mitra-settings')->get('/mitra/settings', [VoucherOrderController::class, 'settings']);

// Checkout voucher: buat pesanan, terbitkan token Snap, rekonsiliasi status.
Route::middleware('throttle:5,1,mitra-order')->group(function () {
    Route::post('/mitra/voucher-orders', [VoucherOrderController::class, 'store']);
    Route::post('/mitra/voucher-orders/authenticated', [VoucherOrderController::class, 'storeAuthenticated'])
        ->middleware('auth:sanctum');
    Route::post('/mitra/voucher-orders/{orderCode}/snap-token', [VoucherOrderController::class, 'snapToken']);
    Route::post('/mitra/voucher-orders/{orderCode}/sync', [VoucherOrderController::class, 'sync']);
});
Route::middleware('throttle:30,1,mitra-order-status')->get('/mitra/voucher-orders/{orderCode}', [VoucherOrderController::class, 'show']);

// Pendaftaran peserta massal memakai voucher milik Mitra.
Route::middleware('throttle:5,1,voucher-bulk')->post('/mitra/bulk-register', [VoucherController::class, 'bulkRegister']);
Route::middleware('throttle:10,1,mitra-proof-email')->post('/mitra/participants/{registration}/resend-proof-email', [VoucherController::class, 'resendProofEmail']);
