# Mode Mitra — Shell Terpisah Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Mode Mitra tampil sebagai shell sendiri (header gelap, bottom nav Mitra 4 tab, aksen berbeda) di dalam satu APK, bisa switch dua arah dengan peserta, dan mode terakhir diingat saat app dibuka ulang.

**Architecture:** Route `/mitra/*` dibungkus `MitraShell` yang memilih chrome berdasarkan `isApp` (Capacitor native atau PWA standalone): shell Mitra di mobile, `AppNavbar` + konten di desktop/mobile browser. Sesi Mitra dan daftar voucher dibagikan ke halaman anak lewat `MitraSessionContext` di dalam `MitraShell`, sehingga pindah tab tidak memicu fetch ganda. `MitraPage` yang besar dipecah menjadi Beranda, Daftar, dan Akun.

**Tech Stack:** React 19 + React Router 6 + Vite + Tailwind v4 token warna, Capacitor, `node --test` untuk skrip tes frontend.

**Spec:** `docs/superpowers/specs/2026-12-24-mitra-mode-shell-design.md`

## Global Constraints

- Hanya menyentuh frontend (`frontend/`). Backend, token, endpoint tidak berubah.
- Berlaku di bageur, gemma449, jejaka500 (direplikasi manual; jejaka500 mempertahankan prefix storage `hut500:` dan `AppWelcomeGate.tsx`).
- Mobile/APK/PWA standalone (`isApp`) memakai shell Mitra; desktop (`lg`) tidak berubah.
- Tanpa dependency npm baru.
- Tidak menyimpan PIN; hanya token + audience.
- Tes frontend: `npm test` (`node --test scripts/test-*.mjs`), lint: `npm run lint`, build: `npm run build`.
- Token warna yang ada (`ink`, `gold`, `brand`, `cream`); jangan hardcode warna hex baru selain yang sudah dipakai halaman Mitra saat ini.

## Review Focus

- Audience `mitra` tetapi token tidak ada/kedaluwarsa saat buka app: harus tetap di shell Mitra dengan form login, bukan dilempar ke beranda peserta.
- Deep link peserta (mis. `/booking/details?code=...`) saat audience `mitra`: halaman peserta terbuka dan tidak ada bottom nav Mitra.
- `localStorage` ditolak (mode privat): `clearAudience`/`saveAudience` tidak boleh melempar; aplikasi tetap jalan.
- Desktop membuka `/mitra/daftar` atau `/mitra/akun`: harus tampil dengan `AppNavbar` dan tanpa bottom nav Mitra.
- Switch ke peserta lalu kembali ke Mitra: token tetap ada sehingga tidak perlu PIN selama sesi berlaku.

---

### Task 1: Helper `clearAudience` dan helper routing shell

**Files:**
- Modify: `frontend/src/lib/mitraSession.mjs`, `frontend/src/lib/mitraSession.d.mts`
- Create: `frontend/src/lib/mitraShell.mjs`, `frontend/src/lib/mitraShell.d.mts`
- Test: `frontend/scripts/test-mitra-session.mjs`, `frontend/scripts/test-mitra-shell.mjs`

**Interfaces:**
- Produces (mitraSession):
  - `clearAudience(storage?: StorageLike): void` — menghapus `AUDIENCE_STORAGE_KEY`; tidak melempar.
- Produces (mitraShell):
  - `MITRA_TABS: ReadonlyArray<{ to: string; label: string; end?: true }>`
  - `mitraActiveTab(pathname: string): '/mitra' | '/mitra/daftar' | '/mitra/checkout' | '/mitra/akun'`
  - `isMitraRoute(pathname: string): boolean` — true untuk `/mitra` dan semua `/mitra/...`.
  - `shouldResumeMitra({ audience, isApp, pathname, search }): boolean` — existing contract: `audience === 'mitra' && isApp && pathname === '/' && search === ''` (pindahkan ke `mitraShell.mjs`, `appWelcomeGate.mjs` me-re-export `shouldResumeMitra` dari sini).

- [ ] **Step 1: Write failing tests**

Di `test-mitra-session.mjs`, tambah import `clearAudience` dan tes:

```js
test('clearAudience removes the stored audience and tolerates failing storage', () => {
  const storage = memoryStorage()
  saveAudience('mitra', storage)
  clearAudience(storage)
  assert.equal(readAudience(storage), null)

  const broken = { removeItem() { throw new Error('denied') } }
  assert.doesNotThrow(() => clearAudience(broken))
})
```

Buat `test-mitra-shell.mjs`:

```js
import assert from 'node:assert/strict'
import test from 'node:test'
import { MITRA_TABS, isMitraRoute, mitraActiveTab, shouldResumeMitra } from '../src/lib/mitraShell.mjs'

test('mitra tabs are Beranda, Daftar, Beli, Akun with exact routes', () => {
  assert.deepEqual(MITRA_TABS.map((tab) => tab.to), ['/mitra', '/mitra/daftar', '/mitra/checkout', '/mitra/akun'])
  assert.deepEqual(MITRA_TABS.map((tab) => tab.label), ['Beranda', 'Daftar', 'Beli', 'Akun'])
})

test('active tab resolves nested mitra paths', () => {
  assert.equal(mitraActiveTab('/mitra'), '/mitra')
  assert.equal(mitraActiveTab('/mitra/daftar'), '/mitra/daftar')
  assert.equal(mitraActiveTab('/mitra/checkout'), '/mitra/checkout')
  assert.equal(mitraActiveTab('/mitra/pesanan/ABC123'), '/mitra/checkout')
  assert.equal(mitraActiveTab('/mitra/akun'), '/mitra/akun')
  assert.equal(mitraActiveTab('/booking'), null)
})

test('isMitraRoute only matches /mitra and its children', () => {
  assert.equal(isMitraRoute('/mitra'), true)
  assert.equal(isMitraRoute('/mitra/akun'), true)
  assert.equal(isMitraRoute('/mitra-lain'), false)
  assert.equal(isMitraRoute('/'), false)
})

test('shouldResumeMitra only resumes from app root', () => {
  assert.equal(shouldResumeMitra({ audience: 'mitra', isApp: true, pathname: '/', search: '' }), true)
  assert.equal(shouldResumeMitra({ audience: 'mitra', isApp: false, pathname: '/', search: '' }), false)
  assert.equal(shouldResumeMitra({ audience: 'mitra', isApp: true, pathname: '/', search: '?x=1' }), false)
  assert.equal(shouldResumeMitra({ audience: 'mitra', isApp: true, pathname: '/mitra/akun', search: '' }), false)
  assert.equal(shouldResumeMitra({ audience: 'peserta', isApp: true, pathname: '/', search: '' }), false)
})
```

- [ ] **Step 2: Run tests to verify failure**

Run: `cd frontend && node --test scripts/test-mitra-session.mjs scripts/test-mitra-shell.mjs`
Expected: FAIL — `clearAudience`/`mitraShell.mjs` belum ada.

- [ ] **Step 3: Implement**

`mitraSession.mjs`: tambah

```js
export function clearAudience(storage) {
  try {
    safeStorage(storage)?.removeItem(AUDIENCE_STORAGE_KEY)
  } catch {
    // Pilihan peran hanya hilang saat app ditutup.
  }
}
```

`mitraSession.d.mts`: `export function clearAudience(storage?: StorageLike): void` (di antara `saveAudience` dan `shouldClearMitraToken`).

`mitraShell.mjs`:

```js
export const MITRA_TABS = [
  { to: '/mitra', label: 'Beranda', end: true },
  { to: '/mitra/daftar', label: 'Daftar' },
  { to: '/mitra/checkout', label: 'Beli' },
  { to: '/mitra/akun', label: 'Akun' },
]

export function isMitraRoute(pathname) {
  return pathname === '/mitra' || pathname.startsWith('/mitra/')
}

export function mitraActiveTab(pathname) {
  if (pathname === '/mitra' || pathname === '/mitra/') return '/mitra'
  if (pathname.startsWith('/mitra/daftar')) return '/mitra/daftar'
  if (pathname.startsWith('/mitra/checkout') || pathname.startsWith('/mitra/pesanan/')) return '/mitra/checkout'
  if (pathname.startsWith('/mitra/akun')) return '/mitra/akun'
  return null
}

export function shouldResumeMitra({ audience, isApp, pathname, search = '' }) {
  return audience === 'mitra' && isApp && pathname === '/' && search === ''
}
```

`mitraShell.d.mts`: deklarasi tipe untuk empat ekspor di atas (`Audience` diimpor/tidak perlu; parameter `audience: string | null`).

`appWelcomeGate.mjs`: `export { shouldResumeMitra } from './mitraShell.mjs'` dan hapus definisi lama.

- [ ] **Step 4: Run tests to verify pass**

Run: `cd frontend && node --test scripts/test-mitra-session.mjs scripts/test-mitra-shell.mjs scripts/test-app-welcome-gate.mjs`
Expected: PASS semua.

- [ ] **Step 5: Commit**

```bash
git add frontend/src/lib/mitraSession.mjs frontend/src/lib/mitraSession.d.mts frontend/src/lib/mitraShell.mjs frontend/src/lib/mitraShell.d.mts frontend/src/lib/appWelcomeGate.mjs frontend/scripts/test-mitra-session.mjs frontend/scripts/test-mitra-shell.mjs
git commit -m "feat(mitra): add shell routing helpers and clearAudience"
```

---

### Task 2: `MitraShell`, context sesi, dan rute bersarang

**Files:**
- Create: `frontend/src/components/MitraShell.tsx`
- Create: `frontend/src/components/MitraBottomNav.tsx`
- Create: `frontend/src/hooks/useMitraSession.tsx`
- Modify: `frontend/src/App.tsx`

**Interfaces:**
- Consumes: `MITRA_TABS`, `mitraActiveTab` dari `../lib/mitraShell.mjs`; helper sesi di `../lib/mitraSession.mjs`.
- Produces:
  - `MitraShell` (default route element untuk `/mitra`, render `<Outlet />`). Menentukan `isApp = Capacitor.isNativePlatform() || isStandalonePwa()`. Bila `isApp`, render:
    - `<header>` `sticky top-[var(--app-safe-top)] z-50 bg-ink text-white` berisi judul `Mitra`, lencana `Mode Mitra` (`bg-gold/20 text-gold`), nama Mitra dari context bila ada; tombol tautan `<Link to="/">` berlabel "Beranda utama" atau tidak (tidak wajib).
    - `<main className="min-h-dvh bg-ink/[0.03] pb-28"><Outlet /></main>`
    - `<MitraBottomNav />`
    Baik tidak `isApp`: render `<AppNavbar />`, `<main className="min-h-dvh bg-cream pb-20"><Outlet /></main>`. Tidak ada `MobileAppNavigation` dan tidak ada `MitraBottomNav`.
  - `MitraBottomNav`: `<nav aria-label="Navigasi Mitra">` fixed bottom `bg-ink text-white border-t border-white/10`, 4 `NavLink` dari `MITRA_TABS`; aktif: `text-gold` + `aria-current="page"`; label + ikon SVG sederhana per tab (HomeIcon, ListIcon, CartIcon, UserIcon, gaya `strokeWidth 1.8`). `lg:hidden` tidak perlu karena hanya dirender bila `isApp`, tetapi tetap `className` aman.
  - `useMitraSession` (di `MitraSessionContext.tsx` atau file hooks): `MitraSessionProvider` + `useMitraSession()` mengembalikan `{ identity, isRestoringSession, loginError, vouchers, voucherError, isLoadingVouchers, phone, login(phone, pin), logout(), refreshVouchers(), clearSessionError(), setVouchers }`. `logout()` memanggil `mitraLogout`, `clearMitraToken`, `clearAudience`, reset state. `login` menyimpan token + `saveAudience('mitra')`. Restore token saat mount seperti `MitraPage` sekarang. 401 → `clearMitraToken()` + `setIdentity(null)` + `loginError = 'Sesi Mitra berakhir. Silakan masuk kembali dengan PIN Anda.'`.
  - `MitraShell` membungkus `<MitraSessionProvider>` di dalamnya agar header dapat membaca `identity`.

Catatan implementasi: pindahkan logika sesi/voucher yang ada di `MitraPage` (state `phone`, `pin` tetap lokal form login; `identity`, `loginError`, `isRestoringSession`, `vouchers`, `voucherError`, `isLoadingVouchers`, fungsi `loadVouchers`, restore effect, `handleLogin`, `logout`) ke provider. Provider tidak boleh memanggil `useNavigate` (logout tidak navigate sendiri; halaman Akun yang navigate ke `/mitra` atau tampilkan form login di Beranda/Daftar/Akun lewat `identity === null`).

- [ ] **Step 1: Implementasi komponen dan provider**

Buat `MitraSessionContext.tsx` dengan `createContext<MitraSessionValue | null>(null)`; `useMitraSession()` melempar `Error('useMitraSession must be used within MitraSessionProvider')` bila di luar provider.

Buat `MitraBottomNav.tsx` dan `MitraShell.tsx` seperti Interfaces. Untuk `isStandalonePwa`, salin pola dari `jejaka500/frontend/src/components/AppWelcomeGate.tsx`:

```ts
function isStandalonePwa() {
  return window.matchMedia('(display-mode: standalone)').matches ||
    (window.navigator as Navigator & { standalone?: boolean }).standalone === true
}
```

- [ ] **Step 2: Rute bersarang di `App.tsx`**

Ganti tiga route Mitra menjadi:

```tsx
<Route path="/mitra" element={<MitraShell />}>
  <Route index element={<MitraPage />} />
  <Route path="daftar" element={<MitraDaftarPage />} />
  <Route path="akun" element={<MitraAkunPage />} />
  <Route path="checkout" element={<MitraCheckoutPage />} />
  <Route path="pesanan/:kode" element={<MitraOrderPage />} />
</Route>
```

dengan lazy import `MitraShell`, `MitraDaftarPage`, `MitraAkunPage` (dibuat di Task 3). Untuk sementara (sebelum Task 3) `MitraDaftarPage`/`MitraAkunPage` dapat menunjuk placeholder ringan di file yang sama agar build tetap lolos, lalu diganti di Task 3.

- [ ] **Step 3: Build**

Run: `cd frontend && npm run build`
Expected: PASS (tsc + vite build).

- [ ] **Step 4: Commit**

```bash
git add frontend/src/App.tsx frontend/src/components/MitraShell.tsx frontend/src/components/MitraBottomNav.tsx frontend/src/hooks/MitraSessionContext.tsx
git commit -m "feat(mitra): add MitraShell, bottom nav, and shared session context"
```

---

### Task 3: Pecah `MitraPage` menjadi Beranda, Daftar, Akun

**Files:**
- Modify: `frontend/src/pages/MitraPage.tsx` (jadi Beranda voucher)
- Create: `frontend/src/pages/MitraDaftarPage.tsx`
- Create: `frontend/src/pages/MitraAkunPage.tsx`
- Create: `frontend/src/components/MitraLoginForm.tsx` (form HP + PIN + info sesi berakhir; props `onSuccess?: () => void`)
- Modify: `frontend/src/pages/MitraCheckoutPage.tsx`, `frontend/src/pages/MitraOrderPage.tsx` (hapus `AppNavbar`/`MobileAppNavigation` dan wrapper luar bila perlu; chrome dipegang shell)

**Interfaces:**
- `MitraLoginForm`: memakai `useMitraSession()` (`login`, `loginError`) plus state lokal `phone`, `pin`, `isLoggingIn`. Tampilan form dipindah dari `MitraPage` baris 601–650 apa adanya (kelas tetap). Tautan ke `/mitra/checkout` tetap.
- `MitraPage` (Beranda): pakai `useMitraSession()`. Tiga kondisi:
  1. `isRestoringSession` → kartu "Memeriksa sesi Mitra...".
  2. `!identity` → `<MitraLoginForm />`.
  3. login → ringkasan 3 kartu (Tersisa/Terpakai/Uang Tunai), judul "Voucher saya", filter, cetak, muat ulang, CTA "Beli voucher" ke `/mitra/checkout`, tombol "Daftarkan peserta" → `/mitra/daftar` (bukan modal), tombol "Scan QR voucher" tetap membuka scanner untuk kode voucher lalu menampilkan hasil di daftar/form? — gunakan perilaku sekarang: scan QR dipakai saat pendaftaran massal; di Beranda tombol scan tetap ada dan mengarah ke form pendaftaran dengan kode terisi (`navigate('/mitra/daftar', { state: { scannedCode } })`) atau sediakan query `?scan=...`. Sederhanakan: tombol Scan QR di Beranda membuka `VoucherScannerModal`, hasilnya `navigate('/mitra/daftar', { state: { prefillCode: code } })`.
  - Pindahkan modal pendaftaran (`isRegistrationOpen`, form, `VoucherScannerModal`, `VoucherPrintModal`) yang terkait pendaftaran ke `MitraDaftarPage`; `VoucherPrintModal` tetap di Beranda. State `rows`, `rowErrors`, `results`, `isSubmitting`, `submitMessage`, `districts`, `editions`, `catalogError` pindah ke `MitraDaftarPage`.
  - `openPrint`/`printVouchers`/`printQuantity`/`voucherPage`/`voucherFilter` tetap di Beranda.
- `MitraDaftarPage`: `useMitraSession()`. Bila `!identity` → `<MitraLoginForm />`. Bila login → form pendaftaran massal selalu tampil sebagai halaman (tanpa modal, tanpa tombol "Tutup" — ganti menjadi tombol kembali `← Kembali ke Beranda` ke `/mitra`). Tombol "Scan beruntun"/baris/validasi/hasil sama seperti sekarang. `location.state?.prefillCode` (via `useLocation`) mengisi kode voucher baris pertama bila ada.
- `MitraAkunPage`: `useMitraSession()`. Bila `!identity` → `<MitraLoginForm />`. Bila login → kartu identitas (nama, nomor HP), tombol "Mode peserta" (memanggil `saveAudience('peserta')` lalu `navigate('/')`), tombol "Keluar" (`await logout()`, lalu `navigate('/mitra')`; audience sudah di-clear sehingga root kembali ke role picker saat dibuka ulang).
- `MitraCheckoutPage` dan `MitraOrderPage`: hapus import & elemen `<AppNavbar />` dan `<MobileAppNavigation />`; pastikan padding bawah cukup (`pb-28`) di mobile.

- [ ] **Step 1: Pindahkan kode tanpa mengubah perilaku dalam**

Salin bagian form login ke `MitraLoginForm.tsx`; salin blok pendaftaran massal (baris 946–1227 form + scanner) ke `MitraDaftarPage.tsx`; buat `MitraAkunPage.tsx`. Beranda memakai context. Hapus import yang tidak terpakai agar `npm run lint` bersih.

- [ ] **Step 2: Build + lint**

Run: `cd frontend && npm run lint && npm run build`
Expected: PASS.

- [ ] **Step 3: Commit**

```bash
git add frontend/src/pages/MitraPage.tsx frontend/src/pages/MitraDaftarPage.tsx frontend/src/pages/MitraAkunPage.tsx frontend/src/components/MitraLoginForm.tsx frontend/src/pages/MitraCheckoutPage.tsx frontend/src/pages/MitraOrderPage.tsx
git commit -m "feat(mitra): split mitra pages into beranda, daftar, and akun"
```

---

### Task 4: Hapus tab Mitra dari bottom nav peserta, tambah tombol "Mode Mitra" di beranda

**Files:**
- Modify: `frontend/src/components/MobileAppNavigation.tsx` (grid `grid-cols-3`, hapus `Link to="/mitra"` dan `MitraIcon`)
- Modify: `frontend/src/pages/HomePage.tsx` (tambah blok "Mode Mitra" mobile)
- Modify: `frontend/scripts/test-mitra-nav.mjs`

**Interfaces:**
- Blok baru di `HomePage` sebelum/ setelah hero, `lg:hidden` (mobile semua, termasuk browser mobile):

```tsx
<section className="relative mx-auto w-full max-w-[1280px] px-5 pb-6 lg:hidden">
  <button type="button" onClick={chooseMitra}
    className="flex w-full items-center justify-between rounded-2xl bg-ink px-5 py-4 text-left text-white ...">
    <span>
      <span className="block text-[11px] font-black uppercase tracking-[0.16em] text-gold">Mode Mitra</span>
      <span className="mt-0.5 block text-base font-black">Kelola voucher & daftarkan peserta</span>
    </span>
    <ArrowRight className="h-4 w-4 text-gold" />
  </button>
</section>
```

dengan `function chooseMitra() { saveAudience('mitra'); navigate('/mitra') }` (`useNavigate`, `saveAudience` diimpor). Tombol ini juga muncul bila audience `peserta`; bila audience `mitra` app di root sudah di-resume ke `/mitra` sehingga tidak terlihat.

- [ ] **Step 1: Update tests first (`test-mitra-nav.mjs`)**

Ganti dua tes lama dengan:

```js
test('mitra is not a tab in the peserta bottom navigation', () => {
  assert.doesNotMatch(mobileNav, /to="\/mitra"/)
  assert.doesNotMatch(mobileNav, /<span>Mitra<\/span>/)
  assert.match(mobileNav, /grid-cols-3/)
})

test('home page offers a Mode Mitra entry for mobile', () => {
  assert.match(homePage, /Mode Mitra/)
  assert.match(homePage, /saveAudience\('mitra'\)/)
  assert.match(homePage, /navigate\('\/mitra'\)/)
})

test('mitra shell pages do not render the peserta mobile navigation', () => {
  for (const source of [mitraPage, daftarPage, akunPage, checkoutPage, orderPage]) {
    assert.doesNotMatch(source, /MobileAppNavigation/)
  }
  assert.match(shell, /MitraBottomNav/)
  assert.doesNotMatch(shell, /MobileAppNavigation/)
})
```

Tambahkan pembacaan `homePage` (`src/pages/HomePage.tsx`), `shell` (`src/components/MitraShell.tsx`), `daftarPage`, `akunPage` di Promise.all atas; hapus tes lama `'mitra pages render the mobile APK bottom navigation'`. Tes navbar desktop (`mitra page is discoverable in the public navbar`) dan countdown order page tetap.

- [ ] **Step 2: Run test to verify failure**

Run: `cd frontend && node --test scripts/test-mitra-nav.mjs`
Expected: FAIL pada tes baru.

- [ ] **Step 3: Implement**

Edit `MobileAppNavigation.tsx` dan `HomePage.tsx` sesuai Interfaces.

- [ ] **Step 4: Run test to verify pass**

Run: `cd frontend && node --test scripts/test-mitra-nav.mjs`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add frontend/src/components/MobileAppNavigation.tsx frontend/src/pages/HomePage.tsx frontend/scripts/test-mitra-nav.mjs
git commit -m "feat(mitra): move mitra entry out of peserta bottom nav"
```

---

### Task 5: Perbarui source-guard tes sesi & gate, verifikasi visual beda mode

**Files:**
- Modify: `frontend/scripts/test-mitra-session.mjs` (tes `'mitra page restores the session before showing the login form'`)
- Modify: `frontend/scripts/test-app-welcome-gate.mjs` (jika perlu)
- Test: `frontend/scripts/test-mitra-shell.mjs`

- [ ] **Step 1: Update guards**

Di `test-mitra-session.mjs`, tes sumber membaca `MitraSessionContext.tsx`, `MitraPage.tsx`, `MitraAkunPage.tsx`, `api.ts`:
- `contextSource` match `/readMitraToken/`, `/isRestoringSession/`, `/mitraLogout/`, `/saveAudience\('mitra'\)/`, dan `shouldClearMitraToken\(` ≥ 3.
- `akunSource` match `/saveAudience\('peserta'\)/`, `/clearAudience/` (via `logout` di context, jadi cukup context match `/clearAudience/`).
- `apiSource` match `/readMitraToken/`, `/Authorization/`.

Di `test-mitra-shell.mjs` tambah guard tampilan beda mode:

```js
test('mitra shell uses a distinct dark header and gold-accented nav', async () => {
  const [shell, nav] = await Promise.all([
    readFile(new URL('../src/components/MitraShell.tsx', import.meta.url), 'utf8'),
    readFile(new URL('../src/components/MitraBottomNav.tsx', import.meta.url), 'utf8'),
  ])
  assert.match(shell, /bg-ink/)
  assert.match(shell, /Mode Mitra/)
  assert.match(shell, /<Outlet/)
  assert.match(nav, /aria-label="Navigasi Mitra"/)
  assert.match(nav, /MITRA_TABS/)
  assert.match(nav, /aria-current/)
  assert.match(nav, /text-gold/)
})
```

- [ ] **Step 2: Run tests**

Run: `cd frontend && node --test scripts/test-mitra-session.mjs scripts/test-mitra-shell.mjs scripts/test-app-welcome-gate.mjs`
Expected: PASS.

- [ ] **Step 3: Full frontend checks**

Run: `cd frontend && npm run lint && npm test && npm run build`
Expected: lint bersih, semua tes lulus (kecuali yang memang skip karena env), build sukses.

- [ ] **Step 4: Commit**

```bash
git add frontend/scripts/test-mitra-session.mjs frontend/scripts/test-mitra-shell.mjs frontend/scripts/test-app-welcome-gate.mjs
git commit -m "test(mitra): guard shell chrome and session restore sources"
```

---

### Task 6: Replikasi ke gemma449 dan jejaka500

**Files:** sama seperti Task 1–5 di `/Users/followthevoice/orca/workspaces/gemma449/frontend` dan `/Users/followthevoice/orca/workspaces/jejaka500/frontend`.

Perbedaan yang harus dijaga:
- jejaka500: `MITRA_TOKEN_STORAGE_KEY = 'hut500:mitra-token'`, `AUDIENCE_STORAGE_KEY = 'hut500:audience'`; role picker ada di `AppWelcomeGate.tsx` (tidak diubah selain memastikan tombol "Masuk sebagai Mitra" tetap `saveAudience('mitra')` + `navigate('/mitra')`).
- jejaka500: `MobileAppNavigation` berlatar putih/`text-ink`; shell Mitra tetap memakai gaya gelap `bg-ink` seperti spec agar beda mode tetap jelas.
- gemma449: warna brand oranye sama seperti bageur; tidak ada perbedaan kode lain.
- jejaka500: resume root sudah ada di `AppWelcomeGate.tsx` (baris 30–37, `resumedRef` + `navigate('/mitra', { replace: true })`); jangan diubah. Logout di `MitraSessionContext` tetap memanggil `clearAudience` sehingga role picker muncul lagi saat buka ulang (gate membaca `audience === null`).
- `frontend/scripts/test-mitra-nav.mjs` dan tes sesi di masing-masing repo disesuaikan sama.

- [ ] **Step 1: Terapkan perubahan** (salin file baru, edit file yang sama; sesuaikan prefix jejaka500).
- [ ] **Step 2: Jalankan** `npm run lint && npm test && npm run build` di kedua repo — semua hijau.
- [ ] **Step 3: Commit** per repo: `feat(mitra): separate mitra shell mode with distinct layout`.
- [ ] **Step 4: Push** ketiga repo `main` setelah semua hijau (deploy + APK baru; APK wajib rebuild karena JS dibundel).

---

### Task 7: QA manual APK (setelah APK baru terbit)

- [ ] Login Mitra → tutup paksa → buka lagi → langsung shell Mitra (header gelap, 4 tab).
- [ ] Tab Akun → "Mode peserta" → beranda peserta (bottom nav 3 item, tanpa Mitra) → tombol "Mode Mitra" di beranda → kembali shell Mitra tanpa PIN.
- [ ] Logout → form login Mitra dan role picker muncul lagi saat buka ulang.
- [ ] Deep link `/booking/details?code=...` tetap halaman peserta; `/mitra/checkout` tetap di shell Mitra (tab Beli aktif).
- [ ] Scanner dari Beranda mengisi kode di halaman Daftar; bulk register, cetak voucher, detail pesanan bekerja.
- [ ] Desktop: `/mitra`, `/mitra/daftar`, `/mitra/akun` memakai `AppNavbar`, tanpa bottom nav Mitra, tautan Mitra di navbar tetap ada.
