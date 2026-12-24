# Sesi Mitra Persisten + Role Picker Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Mitra tetap masuk setelah APK ditutup dan pengguna APK/PWA memilih peran Peserta/Mitra sekali di layar awal.

**Architecture:** Login Mitra menerbitkan Sanctum bearer token (90 hari) yang disimpan di `localStorage`; endpoint Mitra menerima token atau HP+PIN lama. Layar awal yang sudah ada (`AppWelcomeScreen`) diperluas menjadi role picker yang diingat, dan `MitraPage` memulihkan sesi otomatis saat dibuka.

**Tech Stack:** Laravel 13 + Sanctum 4 + Pest 4 (backend), React 19 + Vite + Capacitor 8 (frontend).

**Spec:** `docs/superpowers/specs/2026-12-24-mitra-session-role-gate-design.md`

## Global Constraints

- Hanya mobile view/APK/PWA standalone untuk role picker; desktop tidak berubah.
- PIN tidak pernah disimpan di device; hanya bearer token dan pilihan peran.
- Tanpa dependency npm baru (pakai `localStorage`).
- Token berlaku 90 hari; logout merevoke token saat ini.
- Jalur lama HP+PIN tetap berfungsi agar APK yang sudah beredar tidak rusak.
- Setiap perubahan backend wajib punya tes Pest; helper frontend murni diuji dengan `node --test`.
- Perilaku harus sama di bageur, gemma449, dan jejaka500.

## Review Focus

- Token kedaluwarsa/direvoke saat app dibuka -> kembali ke form login, bukan spinner abadi atau dashboard basi.
- `localStorage` rusak atau ditolak (mode privat) -> dianggap belum login, tidak crash.
- Peran `mitra` tersimpan tetapi token tidak ada -> halaman Mitra menampilkan login, bukan redirect loop.
- APK lama mengirim HP+PIN tanpa token -> backend tetap melayani.
- Deep link `/mitra/checkout` atau `/booking` saat role picker aktif -> route tujuan tidak terhadang.

---

### Task 1: Backend token Mitra (bageur)

**Files:**
- Modify: `backend/app/Models/User.php:16-18`
- Modify: `backend/app/Http/Controllers/Api/VoucherController.php:50-186`
- Modify: `backend/routes/api.php:69-87`
- Test: `backend/tests/Feature/Voucher/MitraTokenAuthTest.php` (create)

**Interfaces:**
- Produces: `POST /api/mitra/login` -> `data.token: string` (Sanctum, ability `mitra`, 90 hari) + `data.name`, `data.phone_number`.
- Produces: `GET /api/mitra/me` dan `POST /api/mitra/logout` (middleware `auth:sanctum`).
- Produces: `VoucherController::resolveMitra(Request $request): User` (private) dipakai `myVouchers()` dan `bulkRegister()`.
- Consumes: `authenticateMitra(string $phone, string $pin): User` yang sudah ada.

- [ ] **Step 1: Tulis tes yang gagal**

Buat `backend/tests/Feature/Voucher/MitraTokenAuthTest.php`. Nama helper sengaja berbeda dari `mitraUser()` di `MitraBulkRegisterTest.php` agar tidak bentrok saat seluruh suite dijalankan.

```php
<?php

use App\Models\User;
use App\Models\Voucher;
use App\Support\IndonesianPhone;

function tokenMitraUser(string $phone = '081200000101'): User
{
    return User::factory()->create([
        'phone_number' => IndonesianPhone::normalizeWhatsAppTarget($phone),
        'pin_hash' => '123456',
    ]);
}

it('issues a bearer token that authenticates mitra endpoints', function () {
    $user = tokenMitraUser();
    $voucher = Voucher::factory()->create(['mitra_id' => $user->id]);

    $token = $this->postJson('/api/mitra/login', [
        'phone' => '081200000101',
        'pin' => '123456',
    ])->assertOk()->json('data.token');

    expect($token)->toBeString()->not->toBeEmpty();

    $this->withToken($token)
        ->getJson('/api/mitra/me')
        ->assertOk()
        ->assertJsonPath('data.phone_number', $user->phone_number);

    $this->withToken($token)
        ->postJson('/api/mitra/my-vouchers')
        ->assertOk()
        ->assertJsonPath('data.0.code', $voucher->code);
});

it('revokes the token on logout', function () {
    tokenMitraUser();
    $token = $this->postJson('/api/mitra/login', [
        'phone' => '081200000101',
        'pin' => '123456',
    ])->json('data.token');

    $this->withToken($token)->postJson('/api/mitra/logout')->assertOk();

    $this->withToken($token)->getJson('/api/mitra/me')->assertUnauthorized();
});

it('rejects an invalid bearer token instead of falling back to pin validation', function () {
    $this->withToken('token-tidak-valid')
        ->postJson('/api/mitra/my-vouchers')
        ->assertUnauthorized();
});

it('still accepts phone and pin for legacy clients', function () {
    $user = tokenMitraUser();
    $voucher = Voucher::factory()->create(['mitra_id' => $user->id]);

    $this->postJson('/api/mitra/my-vouchers', [
        'phone' => '081200000101',
        'pin' => '123456',
    ])->assertOk()->assertJsonPath('data.0.code', $voucher->code);
});
```

- [ ] **Step 2: Jalankan tes dan pastikan gagal**

Run: `cd backend && php -d memory_limit=-1 ./vendor/bin/pest --compact --filter=MitraTokenAuth`
Expected: FAIL karena `data.token` null dan route `/api/mitra/me` 404.

- [ ] **Step 3: Implementasi backend**

1. `User.php`: tambah `use Laravel\Sanctum\HasApiTokens;` dan trait `HasApiTokens` di baris `use` model.
2. `VoucherController::login()`: setelah `authenticateMitra()` berhasil:

```php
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
```

3. Tambah `me()`:

```php
public function me(Request $request): JsonResponse
{
    $user = $request->user();

    return response()->json([
        'success' => true,
        'data' => [
            'name' => $user->name,
            'phone_number' => $user->phone_number,
        ],
    ]);
}
```

4. Tambah `logout()`:

```php
public function logout(Request $request): JsonResponse
{
    $request->user()->currentAccessToken()->delete();

    return response()->json([
        'success' => true,
        'message' => 'Logout Mitra berhasil.',
    ]);
}
```

5. Tambah `resolveMitra()` dan pakai di `myVouchers()` + `bulkRegister()` menggantikan blok validasi HP/PIN + `authenticateMitra()`:

```php
private function resolveMitra(Request $request): User
{
    $user = $request->user('sanctum');

    if ($user instanceof User) {
        return $user;
    }

    if ($request->bearerToken() !== null) {
        throw new VoucherException('INVALID_PIN', 'Sesi Mitra tidak valid. Silakan masuk kembali.');
    }

    $validated = $request->validate([
        'phone' => ['required', 'string', 'max:20'],
        'pin' => ['required', 'string', 'max:10'],
    ]);

    return $this->authenticateMitra($validated['phone'], $validated['pin']);
}
```

6. `routes/api.php`: tambah grup di dekat route Mitra yang ada:

```php
Route::middleware(['auth:sanctum', 'throttle:60,1,mitra-session'])->group(function () {
    Route::get('/mitra/me', [VoucherController::class, 'me']);
    Route::post('/mitra/logout', [VoucherController::class, 'logout']);
});
```

- [ ] **Step 4: Jalankan tes dan pastikan lulus**

Run: `cd backend && php -d memory_limit=-1 ./vendor/bin/pest --compact --filter=MitraTokenAuth`
Expected: PASS (4 tes).

- [ ] **Step 5: Regresi suite voucher**

Run: `cd backend && php -d memory_limit=-1 ./vendor/bin/pest --compact tests/Feature/Voucher`
Expected: PASS semua.

- [ ] **Step 6: Format dan commit**

```bash
cd backend
vendor/bin/pint --dirty --format agent
git add app/Models/User.php app/Http/Controllers/Api/VoucherController.php routes/api.php tests/Feature/Voucher/MitraTokenAuthTest.php
git commit -m "feat(mitra): bearer token session with legacy pin fallback"
```

---

### Task 2: Helper sesi Mitra + tes node

**Files:**
- Create: `frontend/src/lib/mitraSession.mjs`
- Create: `frontend/src/lib/mitraSession.d.mts`
- Test: `frontend/scripts/test-mitra-session.mjs` (create)

**Interfaces:**
- Produces: `MITRA_TOKEN_STORAGE_KEY = 'bageur:mitra-token'`, `AUDIENCE_STORAGE_KEY = 'bageur:audience'`.
- Produces: `readMitraToken(storage?)`, `saveMitraToken(token, storage?)`, `clearMitraToken(storage?)`, `readAudience(storage?): 'mitra' | 'peserta' | null`, `saveAudience(audience, storage?)`, `shouldClearMitraToken(error): boolean`.
- Consumes: tidak ada.

- [ ] **Step 1: Tulis tes yang gagal**

```js
import assert from 'node:assert/strict'
import test from 'node:test'
import {
  AUDIENCE_STORAGE_KEY,
  MITRA_TOKEN_STORAGE_KEY,
  clearMitraToken,
  readAudience,
  readMitraToken,
  saveAudience,
  saveMitraToken,
  shouldClearMitraToken,
} from '../src/lib/mitraSession.mjs'

function memoryStorage(initial = {}) {
  const values = new Map(Object.entries(initial))

  return {
    getItem: (key) => values.get(key) ?? null,
    setItem: (key, value) => values.set(key, String(value)),
    removeItem: (key) => values.delete(key),
  }
}

test('saves, reads, and clears the mitra token', () => {
  const storage = memoryStorage()

  assert.equal(readMitraToken(storage), null)
  saveMitraToken('tok_123', storage)
  assert.equal(storage.getItem(MITRA_TOKEN_STORAGE_KEY), 'tok_123')
  assert.equal(readMitraToken(storage), 'tok_123')
  clearMitraToken(storage)
  assert.equal(readMitraToken(storage), null)
})

test('only accepts known audience values', () => {
  const storage = memoryStorage()

  assert.equal(readAudience(storage), null)
  saveAudience('mitra', storage)
  assert.equal(readAudience(storage), 'mitra')
  storage.setItem(AUDIENCE_STORAGE_KEY, 'admin')
  assert.equal(readAudience(storage), null)
})

test('storage failures and garbage values never throw', () => {
  const broken = {
    getItem() { throw new Error('denied') },
    setItem() { throw new Error('denied') },
    removeItem() { throw new Error('denied') },
  }

  assert.equal(readMitraToken(broken), null)
  assert.equal(readAudience(broken), null)
  assert.doesNotThrow(() => saveMitraToken('tok', broken))
  assert.doesNotThrow(() => saveAudience('mitra', broken))
  assert.doesNotThrow(() => clearMitraToken(broken))
})

test('only a 401 clears the stored token', () => {
  assert.equal(shouldClearMitraToken({ status: 401 }), true)
  assert.equal(shouldClearMitraToken({ status: 500 }), false)
  assert.equal(shouldClearMitraToken(new Error('offline')), false)
})
```

- [ ] **Step 2: Jalankan tes dan pastikan gagal**

Run: `cd frontend && node --test scripts/test-mitra-session.mjs`
Expected: FAIL `Cannot find module .../mitraSession.mjs`.

- [ ] **Step 3: Implementasi helper**

`frontend/src/lib/mitraSession.mjs`:

```js
export const MITRA_TOKEN_STORAGE_KEY = 'bageur:mitra-token'
export const AUDIENCE_STORAGE_KEY = 'bageur:audience'

function safeStorage(storage) {
  return storage ?? (typeof globalThis.localStorage === 'undefined' ? null : globalThis.localStorage)
}

export function readMitraToken(storage) {
  try {
    return safeStorage(storage)?.getItem(MITRA_TOKEN_STORAGE_KEY) || null
  } catch {
    return null
  }
}

export function saveMitraToken(token, storage) {
  try {
    safeStorage(storage)?.setItem(MITRA_TOKEN_STORAGE_KEY, token)
  } catch {
    // Penyimpanan ditolak (mode privat): sesi tetap berjalan sampai app ditutup.
  }
}

export function clearMitraToken(storage) {
  try {
    safeStorage(storage)?.removeItem(MITRA_TOKEN_STORAGE_KEY)
  } catch {
    // Tidak ada yang bisa dilakukan bila penyimpanan ditolak.
  }
}

export function readAudience(storage) {
  try {
    const value = safeStorage(storage)?.getItem(AUDIENCE_STORAGE_KEY)

    return value === 'mitra' || value === 'peserta' ? value : null
  } catch {
    return null
  }
}

export function saveAudience(audience, storage) {
  try {
    safeStorage(storage)?.setItem(AUDIENCE_STORAGE_KEY, audience)
  } catch {
    // Pilihan peran hanya hilang saat app ditutup.
  }
}

export function shouldClearMitraToken(error) {
  return Boolean(error) && typeof error === 'object' && error.status === 401
}
```

`frontend/src/lib/mitraSession.d.mts`: deklarasikan `StorageLike`, `Audience = 'mitra' | 'peserta'`, dan signature semua fungsi di atas.

- [ ] **Step 4: Jalankan tes dan pastikan lulus**

Run: `cd frontend && node --test scripts/test-mitra-session.mjs`
Expected: PASS (4 tes).

- [ ] **Step 5: Commit**

```bash
git add frontend/src/lib/mitraSession.mjs frontend/src/lib/mitraSession.d.mts frontend/scripts/test-mitra-session.mjs
git commit -m "feat(mitra): persist session token and audience choice"
```

---

### Task 3: API client + MitraPage memulihkan sesi

**Files:**
- Modify: `frontend/src/lib/api.ts:1-6, 252-257, 529-559, 645-666`
- Modify: `frontend/src/pages/MitraPage.tsx:1-26, 204-301, 392-406, 523-595`
- Test: `frontend/scripts/test-mitra-session.mjs` (extend)

**Interfaces:**
- Consumes: `readMitraToken`, `saveMitraToken`, `clearMitraToken`, `shouldClearMitraToken`, `saveAudience` dari Task 2.
- Produces: `MitraSession = MitraIdentity & { token: string }`.
- Produces: `mitraLogin(phone, pin): Promise<MitraSession>`, `getMitraMe(): Promise<MitraIdentity>`, `mitraLogout(): Promise<void>`, `getMyVouchers(): Promise<MitraVoucher[]>` (tanpa argumen), `bulkRegisterMitra({ idempotency_key, registrations })`.
- Produces: perilaku halaman Mitra: `memuat -> login form | dashboard`, tanpa flash form saat token valid.

- [ ] **Step 1: Ubah API client**

1. Import: `import { readMitraToken } from './mitraSession.mjs'`.
2. `getHeaders()` menyisipkan token:

```ts
function getHeaders(hasBody = false) {
  const token = readMitraToken()

  return {
    Accept: 'application/json',
    ...(hasBody ? { 'Content-Type': 'application/json' } : {}),
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
  }
}
```

3. Ganti tipe/fungsi Mitra:

```ts
export type MitraSession = MitraIdentity & { token: string }

export async function mitraLogin(phone: string, pin: string): Promise<MitraSession> {
  const response = await apiRequest<MitraSession>('/mitra/login', {
    method: 'POST',
    body: JSON.stringify({ phone, pin }),
  })

  return response.data
}

export async function getMitraMe(): Promise<MitraIdentity> {
  const response = await apiRequest<MitraIdentity>('/mitra/me')

  return response.data
}

export async function mitraLogout(): Promise<void> {
  await apiRequest<null>('/mitra/logout', { method: 'POST' })
}

export async function getMyVouchers(): Promise<MitraVoucher[]> {
  const response = await apiRequest<MitraVoucher[]>('/mitra/my-vouchers', { method: 'POST' })

  return response.data
}
```

4. `bulkRegisterMitra` payload menjadi `{ idempotency_key: string; registrations: BulkRegistrationItem[] }` dan body hanya berisi field itu.

- [ ] **Step 2: Pulihkan sesi di MitraPage**

1. Import helper sesi dari `../lib/mitraSession.mjs`; tambah `useNavigate`.
2. State baru: `const [isRestoringSession, setIsRestoringSession] = useState(true)`.
3. `loadVouchers()` tidak lagi menerima argumen:

```ts
async function loadVouchers() {
  setIsLoadingVouchers(true)
  setVoucherError('')

  try {
    const fetched = await getMyVouchers()
    setVouchers([...fetched].sort((a, b) => statusRank(a.status) - statusRank(b.status)))
  } catch (error) {
    setVoucherError(error instanceof Error ? error.message : 'Voucher belum dapat dimuat.')
  } finally {
    setIsLoadingVouchers(false)
  }
}
```

4. Effect saat mount:

```tsx
useEffect(() => {
  let active = true
  const token = readMitraToken()

  if (!token) {
    setIsRestoringSession(false)
    return
  }

  void (async () => {
    try {
      const me = await getMitraMe()
      if (!active) return
      setIdentity(me)
      await loadVouchers()
    } catch (error) {
      if (shouldClearMitraToken(error)) {
        clearMitraToken()
      }
      if (active) {
        setLoginError('Sesi Mitra berakhir. Silakan masuk kembali dengan PIN Anda.')
      }
    } finally {
      if (active) setIsRestoringSession(false)
    }
  })()

  return () => { active = false }
}, [])
```

5. `handleLogin()`: `const session = await mitraLogin(normalizedPhone, pin); saveMitraToken(session.token); setIdentity(session); ...; await loadVouchers()`.
6. `logout()` menjadi async: `try { await mitraLogout() } catch { /* token mungkin sudah tidak valid */ }`, lalu `clearMitraToken()` dan reset state lama.
7. `sendRows()`: hapus `phone` dan `pin` dari payload `bulkRegisterMitra`.

- [ ] **Step 3: Tambah state UI**

- Render skeleton "Memeriksa sesi Mitra..." ketika `isRestoringSession`; jangan render form login.
- Di header dashboard tambah tombol "Mode peserta":

```tsx
function switchToPeserta() {
  saveAudience('peserta')
  navigate('/')
}
```

- [ ] **Step 4: Tambah tes source-level untuk perilaku komponen**

Tambahkan `import { readFile } from 'node:fs/promises'` di bagian atas `frontend/scripts/test-mitra-session.mjs`, lalu tes berikut:

```js
test('mitra page restores the session before showing the login form', async () => {
  const [pageSource, apiSource] = await Promise.all([
    readFile(new URL('../src/pages/MitraPage.tsx', import.meta.url), 'utf8'),
    readFile(new URL('../src/lib/api.ts', import.meta.url), 'utf8'),
  ])

  assert.match(pageSource, /readMitraToken/, 'halaman membaca token tersimpan')
  assert.match(pageSource, /isRestoringSession/, 'ada state pemulihan sesi')
  assert.match(pageSource, /shouldClearMitraToken/, 'token hanya dibersihkan saat 401')
  assert.match(pageSource, /mitraLogout/, 'logout memanggil backend')
  assert.match(apiSource, /readMitraToken/, 'API client memakai token tersimpan')
  assert.match(apiSource, /Authorization/, 'API client mengirim header Authorization')
})
```

- [ ] **Step 5: Tes dan build**

Run: `cd frontend && npm test && npm run build`
Expected: seluruh tes node PASS dan build PASS.

- [ ] **Step 6: Commit**

```bash
git add frontend/src/lib/api.ts frontend/src/pages/MitraPage.tsx frontend/scripts/test-mitra-session.mjs
git commit -m "feat(mitra): restore session from bearer token"
```

---

### Task 4: Role picker di layar awal

**Files:**
- Modify: `frontend/src/lib/appWelcomeGate.mjs`
- Modify: `frontend/src/lib/appWelcomeGate.d.mts`
- Modify: `frontend/src/components/AppWelcomeScreen.tsx`
- Modify: `frontend/src/App.tsx:1-20, 106-176`
- Test: `frontend/scripts/test-app-welcome-gate.mjs`

**Interfaces:**
- Consumes: `readAudience()`, `saveAudience()` dari Task 2.
- Produces: `shouldShowWelcomeScreen({ ..., audience: 'mitra' | 'peserta' | null }): boolean`.
- Produces: `shouldResumeMitra({ audience, isApp, pathname, search }): boolean`.
- Produces: prop baru `AppWelcomeScreen.onEnterMitra: () => void`.

- [ ] **Step 1: Perbarui tes gate**

Tambahkan import `shouldResumeMitra` dan kasus:

```js
assert.equal(
  shouldShowWelcomeScreen({ isNative: true, isStandalone: false, pathname: '/', hasEntered: false, audience: 'mitra' }),
  false,
  'pilihan peran yang sudah tersimpan tidak menampilkan gate lagi',
)
assert.equal(shouldResumeMitra({ audience: 'mitra', isApp: true, pathname: '/', search: '' }), true)
assert.equal(shouldResumeMitra({ audience: 'peserta', isApp: true, pathname: '/', search: '' }), false)
assert.equal(shouldResumeMitra({ audience: 'mitra', isApp: true, pathname: '/booking', search: '' }), false)
assert.equal(shouldResumeMitra({ audience: 'mitra', isApp: true, pathname: '/mitra/checkout', search: '' }), false)
```

Perbarui tes komponen: tetap assert `/Daftar/` dan `/Cek Kode/`, tambah `assert.match(welcomeSource, /Mitra/, 'tombol Mitra ada')`.

- [ ] **Step 2: Jalankan tes dan pastikan gagal**

Run: `cd frontend && node --test scripts/test-app-welcome-gate.mjs`
Expected: FAIL `shouldResumeMitra is not a function` / regex Mitra gagal.

- [ ] **Step 3: Implementasi**

`appWelcomeGate.mjs`:

```js
export function shouldShowWelcomeScreen({ isNative, isStandalone, pathname, search = '', hasEntered, audience = null }) {
  if (audience !== null) return false

  return (isNative || isStandalone) && pathname === '/' && search === '' && !hasEntered
}

export function shouldResumeMitra({ audience, isApp, pathname, search = '' }) {
  return audience === 'mitra' && isApp && pathname === '/' && search === ''
}
```

`AppWelcomeScreen.tsx`: tambah `onEnterMitra` prop; ubah tombol utama menjadi "Daftar sebagai Peserta" (`onClick={onEnterHome}`), tambah tombol "Masuk sebagai Mitra" (`onClick={onEnterMitra}`), pertahankan "Cek Kode".

`App.tsx` (tambah `useRef` pada import React, `readAudience`/`saveAudience` dari `./lib/mitraSession.mjs`, dan `shouldResumeMitra` dari `./lib/appWelcomeGate.mjs`):

```tsx
const [audience, setAudienceState] = useState(() => readAudience())
const isApp = Capacitor.isNativePlatform() || isStandalone
const showWelcome = shouldShowWelcomeScreen({
  isNative: Capacitor.getPlatform() === 'android',
  isStandalone,
  pathname: location.pathname,
  search: location.search,
  hasEntered,
  audience,
})

function choosePeserta() {
  saveAudience('peserta')
  setAudienceState('peserta')
  enterHome()
}

function chooseMitra() {
  saveAudience('mitra')
  setAudienceState('mitra')
  navigate('/mitra')
}
```

Tambah effect sekali jalan untuk melanjutkan peran:

```tsx
const resumedRef = useRef(false)

useEffect(() => {
  if (resumedRef.current) return
  resumedRef.current = true

  if (shouldResumeMitra({ audience, isApp, pathname: location.pathname, search: location.search })) {
    navigate('/mitra', { replace: true })
  }
}, [audience, isApp, location.pathname, location.search, navigate])
```

- [ ] **Step 4: Jalankan tes dan build**

Run: `cd frontend && node --test scripts/test-app-welcome-gate.mjs && npm test && npm run build`
Expected: PASS semua.

- [ ] **Step 5: Commit**

```bash
git add frontend/src/lib/appWelcomeGate.mjs frontend/src/lib/appWelcomeGate.d.mts frontend/src/components/AppWelcomeScreen.tsx frontend/src/App.tsx frontend/scripts/test-app-welcome-gate.mjs
git commit -m "feat(mitra): remember audience and resume mitra mode"
```

---

### Task 5: Auto-login setelah checkout voucher

**Files:**
- Modify: `frontend/src/pages/MitraCheckoutPage.tsx:1-30, 67-96`

**Interfaces:**
- Consumes: `mitraLogin()` dari Task 3, `saveMitraToken()` dari Task 2.
- Produces: token tersimpan setelah `createVoucherOrder()` sukses, sehingga halaman Mitra tidak minta login lagi.

- [ ] **Step 1: Implementasi**

Tambah import `mitraLogin` dari `../lib/api` dan `saveMitraToken` dari `../lib/mitraSession.mjs`. Setelah `createVoucherOrder()` berhasil dan sebelum membuat Snap token:

```ts
try {
  const session = await mitraLogin(normalizeIndonesianPhone(phone), pin)
  saveMitraToken(session.token)
} catch {
  // Pesanan tetap lanjut; Mitra bisa masuk manual dengan PIN nanti.
}
```

- [ ] **Step 2: Build dan tes**

Run: `cd frontend && npm run build && npm test`
Expected: PASS.

- [ ] **Step 3: Commit**

```bash
git add frontend/src/pages/MitraCheckoutPage.tsx
git commit -m "feat(mitra): keep session after voucher checkout"
```

---

### Task 6: Replikasi ke gemma449 dan jejaka500

**Files:**
- Modify: file yang sama di `/Users/followthevoice/orca/workspaces/gemma449` dan `/Users/followthevoice/orca/workspaces/jejaka500`.

**Interfaces:**
- Consumes: seluruh perilaku dan nama interface dari Task 1-5.
- Produces: perubahan identik secara fungsi di kedua repo (branding tetap milik masing-masing repo).

- [ ] **Step 1: Cek kondisi repo**

Untuk tiap repo: `git status --short && git log -1 --oneline`. Jangan menimpa perubahan pengguna yang belum di-commit.

- [ ] **Step 2: Terapkan perubahan**

Salin perubahan secara fungsional:
- `backend/app/Models/User.php`
- `backend/app/Http/Controllers/Api/VoucherController.php`
- `backend/routes/api.php`
- `backend/tests/Feature/Voucher/MitraTokenAuthTest.php`
- `frontend/src/lib/mitraSession.mjs` + `.d.mts`
- `frontend/src/lib/api.ts`
- `frontend/src/pages/MitraPage.tsx`
- `frontend/src/pages/MitraCheckoutPage.tsx`
- `frontend/src/lib/appWelcomeGate.mjs` + `.d.mts`
- `frontend/src/components/AppWelcomeScreen.tsx`
- `frontend/src/App.tsx`
- `frontend/scripts/test-mitra-session.mjs`
- `frontend/scripts/test-app-welcome-gate.mjs`

Jangan menyalin key storage `bageur:` mentah jika branding repo lain berbeda; gunakan prefix yang konsisten dengan kode repo tersebut (cek `frontend/src/lib/brand.ts` dan pemakaian key yang ada).

- [ ] **Step 3: Verifikasi tiap repo**

```bash
cd /Users/followthevoice/orca/workspaces/<repo>/backend && php -d memory_limit=-1 ./vendor/bin/pest --compact --filter=MitraTokenAuth
cd /Users/followthevoice/orca/workspaces/<repo>/frontend && npm test && npm run build
```

Expected: semua PASS.

- [ ] **Step 4: Commit per repo**

```bash
git add -A
git commit -m "feat(mitra): persistent session and audience picker"
```

---

### Task 7: Verifikasi penuh dan rilis

- [ ] **Step 1: Suite backend penuh (per repo, berurutan)**

Run: `cd backend && php -d memory_limit=-1 ./vendor/bin/pest --compact`
Expected: PASS.

- [ ] **Step 2: Frontend penuh**

Run: `cd frontend && npm test && npm run build`
Expected: PASS.

- [ ] **Step 3: QA manual APK/mobile**

- Login Mitra -> tutup paksa APK -> buka lagi -> dashboard tampil tanpa form.
- Hapus token dari server (logout di device lain) -> buka app -> form login.
- Pilih Peran Mitra -> tutup/buka -> langsung `/mitra`.
- "Mode peserta" -> beranda; gate tidak muncul lagi.
- Deep link `/booking/details?code=...` dan `/mitra/checkout` tetap terbuka.
- Mode pesawat saat membuka app -> tidak crash; token tidak terhapus.
- Desktop: beranda dan halaman Mitra tidak berubah.

- [ ] **Step 4: Push dan pantau CI**

Push `main` di tiap repo, lalu pantau job `ci/circleci: deploy-cpanel` dan `android` (APK baru). Uji APK hasil rilis sebelum mengumumkan selesai.
