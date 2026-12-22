# Design Document: Sistem Voucher Pembayaran Tunai (Cash Payment Voucher)

Tanggal: 22 Desember 2026
Aplikasi: bageur, gemma449, jejaka500
Status: Draft untuk review

---

## 1. Latar Belakang dan Tujuan

Peserta di daerah terpencil (3T: terdepan, terluar, tertinggal) sering tidak memiliki rekening bank untuk pembayaran digital (Midtrans). Sistem voucher memungkinkan relawan mengumpulkan uang tunai dari peserta, lalu mendaftarkan peserta ke sistem menggunakan kode voucher. Relawan hanya bermodal HP dengan koneksi yang sering buruk, sehingga desain harus ringan, tahan putus koneksi, dan kode harus mudah diketik.

Voucher:
- Sekali pakai (single-use)
- Dapat diterapkan pada semua edisi (reguler/VIP)
- Tersedia digital (HP) dan kertas (print)

---

## 2. Persyaratan Fungsional

| ID | Persyaratan | Prioritas |
|----|-------------|-----------|
| F1 | Voucher single-use (sekali pakai, tidak bisa dipakai dua kali) | Wajib |
| F2 | Voucher bisa untuk edisi apapun (reguler atau VIP), tidak terikat satu price category | Wajib |
| F3 | Kode voucher pendek 6 karakter, mudah diketik di HP | Wajib |
| F4 | Kapasitas minimal 250.000 peserta unik | Wajib |
| F5 | Voucher hybrid: digital (lihat di HP) dan kertas (print) | Wajib |
| F6 | Relawan dapat mendaftarkan peserta tunggal dengan kode voucher | Wajib |
| F7 | Relawan dapat mendaftarkan banyak peserta sekaligus (bulk registration) | Wajib |
| F8 | PIN auth untuk mode relawan | Wajib |
| F9 | Status voucher: tersedia → terbit → terpakai → batal | Wajib |
| F10 | Expiry date dan admin cancel didukung | Wajib |
| F11 | Admin mengelola voucher di Filament | Wajib |
| F12 | Pesan error jelas dan spesifik di frontend | Wajib |

### 2.1 Kapasitas Kode

Alfabet kode: `A-Z` minus `I`, `L`, `O`, ditambah `2-9` = 23 + 8 = **31 karakter**. Panjang 6: 31⁶ ≈ **887 juta** kombinasi, jauh di atas 250.000. Prefix per-app (`BGR`, `GMA`, `JJK`) hanya untuk display/print, bukan bagian kode yang diketik.

---

## 3. Pertimbangan Error Umum dan Mitigasi

Berdasarkan pola umum kegagalan sistem voucher/pembayaran tunai (forum diskusi dan kasus produksi):

| No | Error Umum | Dampak | Mitigasi |
|----|-----------|--------|----------|
| E1 | **Race condition**: dua redeem bersamaan untuk kode sama | Voucher dipakai dua kali | DB transaction + `SELECT ... FOR UPDATE` saat validasi dan redeem; status dicek ulang di dalam transaction |
| E2 | **Partial failure**: voucher terpakai tapi registration gagal | Voucher hilang tanpa registration | Validasi voucher + buat registration + update status voucher + insert audit dalam SATU transaction; rollback semua jika ada yang gagal |
| E3 | **Double redemption** | Kehilangan pendapatan, duplikasi | Re-check `status = tersedia` di dalam lock; unique index pada `voucher_id` di registrations (satu voucher satu registration) |
| E4 | **Expired voucher** masih diterima | Voucher kadaluarsa dipakai | Cek `expired_at` di setiap validasi, termasuk di dalam transaction |
| E5 | **Kode dapat ditebak** (sequential) | Voucher orang lain bisa dipakai | Kode acak kriptografis (`random_int`), bukan sequential; rate limit endpoint verify |
| E6 | **Retry karena timeout** → duplikasi | Data ganda, voucher dobel pakai | Idempotency key pada bulk-register; cache hasil per key selama 24 jam |
| E7 | **Nominal voucher tidak cocok** dengan harga edisi | Voucher dipakai untuk edisi lebih mahal | Validasi `amount >= price` jika `amount` diisi; voucher tanpa nominal berlaku untuk semua edisi |
| E8 | **FK violation** karena voucher dihapus | Error database | Soft delete vouchers; `restrictOnDelete` dari registrations |
| E9 | **Audit hilang**: tidak diketahui siapa memakai voucher | Tidak bisa investigasi | Tabel `voucher_uses` + kolom `voucher_id` di registrations |
| E10 | **Koneksi putus saat bulk** | Partial bulk, hasil tidak jelas | Response per-item (sukses/gagal + alasan), idempotency key, relawan bisa retry item gagal saja |
| E11 | **Double submit form** (peserta ketik ulang saat lambat) | Dua registration | Reuse mekanisme deteksi double submit yang sudah ada di RegistrationController + voucher lock |
| E12 | **PIN brute force** | Akun relawan dibobol | Hash PIN (bcrypt), rate limit PIN attempts, lock sementara setelah N kali gagal |
| E13 | **Voucher dibagikan ke orang lain** (kertas difoto) | Klaim tidak sah | Voucher terikat `volunteer_id` opsional; verifikasi PIN relawan saat redeem mode relawan |
| E14 | **Timezone mismatch** pada `expired_at` | Kadaluarsa lebih cepat/lambat | Semua timestamp disimpan UTC, ditampilkan WIB (`Asia/Jakarta`) |

---

## 4. Arsitektur

### 4.1 Database (Laravel migration)

**`vouchers`** (baru)

| Kolom | Tipe | Null | Keterangan |
|-------|------|------|------------|
| id | bigIncrements | NO | PK |
| code | string(10), unique, indexed | NO | 6 karakter, uppercase |
| volunteer_id | foreignId → users, nullable, indexed | YES | Relawan pemegang |
| batch_id | foreignId → batches, nullable, indexed | YES | Batch terkait |
| price_category_slug | string(50), nullable, indexed | YES | Null = semua edisi |
| amount | unsignedInteger, nullable | YES | Nominal rupiah; null = cover semua |
| status | enum: tersedia, terbit, terpakai, batal | NO | Default tersedia |
| used_by_registration_id | foreignId → registrations, nullable, unique, indexed | YES | Satu voucher satu registration |
| used_at | timestamp, nullable | YES | |
| expired_at | timestamp, nullable | YES | |
| created_by | foreignId → users, nullable | YES | Admin pembuat |
| notes | text, nullable | YES | |
| created_at / updated_at | timestamp | YES | |
| deleted_at | timestamp, nullable | YES | Soft delete |

Index tambahan: `(status, expired_at)`, `(volunteer_id, status)`, `(batch_id)`.

**`voucher_uses`** (baru, audit trail)

| Kolom | Tipe | Null | Keterangan |
|-------|------|------|------------|
| id | bigIncrements | NO | PK |
| voucher_id | foreignId → vouchers, indexed | NO | |
| registration_id | foreignId → registrations, nullable | YES | |
| used_by | foreignId → users, nullable | YES | Relawan/admin yang redeem |
| used_at | timestamp | NO | |
| notes | text, nullable | YES | |
| created_at | timestamp | YES | |

**Modifikasi `registrations`**
- `voucher_id` foreignId → vouchers, nullable, indexed
- `payment_method` string/enum: `midtrans`, `cash_voucher`, `cash_volunteer`, nullable

**Modifikasi `users`**
- `volunteer_pin_hash` string, nullable (disimpan hashed, bukan plaintext)
- `pin_failed_attempts` unsignedTinyInteger default 0
- `pin_locked_until` timestamp nullable

**Modifikasi `batches`** (opsional): kolom `code` untuk prefix voucher per batch.

### 4.2 Models

**`Voucher`**
- Fillable sesuai tabel
- Casts: `used_at`/`expired_at`/`deleted_at` → datetime, `amount` → integer
- Relasi: `volunteer()` BelongsTo User, `batch()` BelongsTo Batch, `usedByRegistration()` BelongsTo Registration, `createdBy()` BelongsTo User, `uses()` HasMany VoucherUse
- Scope: `available()`, `issued()`, `redeemed()`, `cancelled()`, `notExpired()`
- Method: `isAvailable(): bool`, `markAsIssued()`, `markAsRedeemed(Registration $r, ?User $u)`, `markAsCancelled(?string $notes)`
- Static: `generateCode(): string` (31-char alphabet, 6 chars, retry jika bentrok unique)

**`VoucherUse`** (audit)

**`Registration`** (modifikasi): relasi `voucher()`, fillable `voucher_id`, `payment_method`

**`User`** (modifikasi): fillable `volunteer_pin_hash`, helper `verifyVolunteerPin(string $pin): bool`, `isPinLocked(): bool`

### 4.3 Service `VoucherService`

```php
final class VoucherService
{
    public function generateCode(): string;
    public function createVouchers(array $data, User $admin): Collection;      // bulk create
    public function validateVoucher(string $code, ?string $edition = null): Voucher; // throw VoucherException
    public function redeemVoucher(string $code, Registration $registration, ?User $user = null): Voucher; // dalam transaction + lock
    public function cancelVoucher(Voucher $voucher, ?string $notes = null): void;
    public function bulkRegister(array $items, string $pin, string $idempotencyKey): array;
}
```

Custom exception: `VoucherException` dengan `errorCode` (lihat §6).

### 4.4 API Endpoints (routes/api.php)

| Endpoint | Method | Deskripsi | Middleware |
|----------|--------|-----------|------------|
| `/api/vouchers/verify` | POST | Cek kode valid (belum dipakai, tidak expired) | throttle ketat (anti brute force) |
| `/api/vouchers/bulk-register` | POST | Daftarkan banyak peserta (relawan) | PIN + throttle |
| `/api/vouchers/my-vouchers` | GET | Voucher milik relawan | PIN |
| `/api/vouchers/me` | GET | Info voucher publik (kode, status, expired) tanpa data pribadi | throttle |

Redeem tunggal TIDAK memakai endpoint terpisah: integrasi langsung ke `POST /api/register` lewat field `voucher_code` (satu transaction dengan pembuatan registration, menghindari E2).

### 4.5 Filament Resource

`VoucherResource` (`App\Filament\Resources\Vouchers\`):
- List: filter status, volunteer, batch, date; badge status berwarna
- Create: jumlah voucher (bulk generate), nominal, expired_at, volunteer, batch, notes
- View/Edit: detail voucher + tabel `voucher_uses`
- Actions: cetak PDF voucher, batalkan voucher, export CSV
- Relawan TIDAK memakai panel Filament (lihat keputusan §4.6); Filament hanya untuk admin.

### 4.6 Keputusan: Bulk registration via Filament atau API?

Berdasarkan review: relawan hanya punya HP dengan koneksi buruk. **Keputusan: bulk registration lewat API ringan + halaman web mobile sederhana**, BUKAN Filament penuh (Filament memuat banyak aset JS/CSS, berat di 3T). Filament tetap dipakai admin untuk manajemen voucher. Relawan login via PIN di halaman ringan (server-rendered Blade atau halaman Inertia minimal), bukan panel Filament.

---

## 5. Alur Data

### 5.1 Pendaftaran Tunggal dengan Voucher

1. Peserta/relawan isi form pendaftaran, termasuk `voucher_code` (opsional).
2. Frontend (opsional UX) panggil `POST /api/vouchers/verify`.
3. Submit `POST /api/register` dengan `voucher_code`.
4. Backend dalam DB transaction:
   a. `SELECT ... FOR UPDATE` voucher by code.
   b. Validasi: ada, `status=tersedia`, tidak expired, edisi/amount cocok.
   c. Buat registration (`payment_status=success`, `payment_method=cash_voucher`, `voucher_id`).
   d. Update voucher: `status=terpakai`, `used_by_registration_id`, `used_at`.
   e. Insert `voucher_uses`.
   f. Commit.
5. Gagal di titik mana pun → rollback penuh, kembalikan error kode.

### 5.2 Bulk Registration (Relawan)

1. Relawan buka halaman ringan di HP, masukkan PIN.
2. Isi daftar peserta (tiap baris: kode voucher, nama, no HP, edisi).
3. Submit `POST /api/vouchers/bulk-register` + `Idempotency-Key` (UUID dari client).
4. Backend:
   a. Validasi PIN (+ lockout).
   b. Cek idempotency key: jika sudah diproses, kembalikan hasil tersimpan.
   c. Per item, dalam transaction sendiri-sendiri (satu gagal tidak membatalkan yang lain) dengan row lock voucher.
   d. Simpan hasil ke cache per idempotency key.
5. Response per item: `{index, success, registration_code?, error?}`.
6. Relawan lihat hasil; retry hanya item gagal (idempotency mencegah duplikasi).

---

## 6. Error Handling dan Format Response

Format standar:

```json
{
  "success": false,
  "message": "Voucher sudah digunakan",
  "data": null,
  "errors": { "voucher_code": ["VOUCHER_ALREADY_USED"] }
}
```

Kode error voucher:
- `VOUCHER_NOT_FOUND` — kode tidak ada
- `VOUCHER_ALREADY_USED` — sudah terpakai
- `VOUCHER_EXPIRED` — kadaluarsa
- `VOUCHER_CANCELLED` — dibatalkan admin
- `VOUCHER_INVALID_FOR_EDITION` — tidak valid untuk edisi dipilih
- `VOUCHER_AMOUNT_INSUFFICIENT` — nominal kurang
- `INVALID_PIN` / `PIN_LOCKED` — PIN salah / terkunci
- `IDEMPOTENCY_KEY_REUSED` — key dipakai dengan payload berbeda

---

## 7. Keamanan

- Kode voucher acak kriptografis (`random_int`), non-sequential.
- PIN relawan di-hash (bcrypt/Hash facade), bukan plaintext.
- Rate limit: verify (mis. 10/menit/IP), bulk-register (pin attempt), PIN lockout setelah 5 gagal (15 menit).
- Semua mutasi voucher dalam transaction + row lock.
- Soft delete vouchers; `restrictOnDelete` dari registrations.
- Audit trail `voucher_uses`.
- Log operasi sensitif via `OpsLog` yang sudah ada di aplikasi.

---

## 8. Frontend Changes

### 8.1 bageur & jejaka500 (React SPA, frontend/src)
- `BookingPage.tsx`: field `voucher_code` (input uppercase, maxlength 6, helper text), tombol "Cek voucher" (verify), tampilkan error spesifik.
- Halaman ringan relawan `/relawan` (PIN gate + bulk form + hasil per item).

### 8.2 gemma449 (Inertia React, backend/resources/js)
- Form pendaftaran: field `voucher_code` serupa.
- Halaman relawan ringan.

### 8.3 Fallback
Jika API verify tidak tersedia (offline), form tetap bisa submit dan validasi final dilakukan di server saat online.

---

## 9. Testing

Backend (Pest), per app:
- Unit: `Voucher::generateCode` (panjang, alfabet, unik), `Voucher::isAvailable` (expired/batal/terpakai).
- Feature:
  - Register dengan voucher valid → registration sukses, voucher terpakai, audit tercatat.
  - Register dengan voucher sudah terpakai → 422 `VOUCHER_ALREADY_USED`, tidak ada registration baru.
  - Register dengan voucher expired → 422 `VOUCHER_EXPIRED`.
  - Concurrent redeem (dua request) → hanya satu sukses (simulasi lock).
  - Bulk register: PIN salah → 401; PIN benar → semua item diproses; idempotency key sama → tidak duplikasi.
  - Rollback: registration gagal (mis. batch penuh) → voucher tetap tersedia.
- Filament: create voucher, cancel voucher, akses relawan ditolak.

Frontend:
- Render field voucher, uppercase transform, error message per kode.
- Bulk form: submit, tampil hasil per item, retry gagal.

---

## 10. Rencana Rollout

1. Migration + model + service (bageur) + test.
2. API endpoints + integrasi registration + test.
3. Filament VoucherResource + test.
4. Frontend bageur + test, build.
5. Replikasi ke gemma449 dan jejaka500 (sesuaikan perbedaan struktur).
6. Deploy: migration otomatis via CircleCI step yang sudah ada.

---

## 11. Keputusan yang Sudah Disepakati

- Voucher single-use, dapat dipakai edisi apa pun, hybrid HP + kertas.
- Kode 6 karakter, non-ambigu, kapasitas > 250.000.
- Bulk registration via API ringan (bukan Filament) karena 3T.
- PIN relawan (hashed) sebagai auth.
- Status: tersedia → terbit → terpakai → batal.
