# BAGEUR SPA Frontend Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** SPA peserta BAGEUR (Bandung) dengan paritas penuh JEJAKA500/GEMMA449, dapat diakses lewat web dan APK Android.

**Architecture:** Salin basis `gemma449/frontend` ke `bageur/frontend`, lalu rebranding (nama, kota, palet amber, API URL, PWA, Capacitor, Android) tanpa membuang fitur. Logika murni tetap di `src/lib/*.mjs` agar dapat diuji dengan `node --test`.

**Tech Stack:** React 19, Vite 8, TypeScript 6, Tailwind 4, React Router 7, framer-motion, vite-plugin-pwa, Capacitor 8, pnpm.

**Spec:** `docs/superpowers/specs/2026-12-19-bageur-spa-design.md`

## Global Constraints

- Tidak boleh ada secret di repo; hanya `VITE_API_URL` yang publik.
- API produksi: `https://bageur.followtheline.id/api`.
- Android appId: `id.followtheline.bageur`; nama aplikasi: `BAGEUR`.
- Kota: **Kota Bandung** (bukan Kabupaten Sumedang milik GEMMA449).
- Semua nama program di kode/teks/aset: `BAGEUR` / `bageur` (huruf kecil di slug & cache).
- Paritas fitur: tidak ada halaman atau fitur GEMMA449 yang dibuang.
- Versi aplikasi BAGEUR dimulai `1.0.0` / `versionCode 1`.

## Review Focus

- Nomor telepon / NIK / data pribadi tersimpan di browser: cek `localStorage` hanya menyimpan kode pendaftaran terakhir, bukan data pribadi.
- Kode pendaftaran tidak ditemukan atau salah ketik di halaman lacak: pesan ramah, bukan error teknis.
- Pembayaran kedaluwarsa atau gagal di Midtrans: tombol bayar ulang tersedia dan status jelas.
- Batch penuh / tertutup saat memilih kecamatan: arahkan ke halaman batch penuh/tertutup, bukan form yang error.
- Offline setelah install PWA: aset inti tetap termuat, API gagal dengan pesan koneksi (bukan layar kosong).

---

### Task 1: Salin basis frontend GEMMA449

**Files:**
- Create/modify: seluruh `bageur/frontend/{src,index.html,vite.config.ts,tsconfig*.json,eslint.config.js,.npmrc,capacitor.config.ts,scripts/,public/,android/}`
- Modify: `bageur/frontend/package.json`

**Interfaces:**
- Produces: proyek frontend yang bisa `pnpm install` dan `pnpm build` setelah rebranding.

- [ ] **Step 1: Salin file GEMMA449 kecuali `node_modules`, `dist`, `.env*` lokal**
- [ ] **Step 2: Pertahankan aset BAGEUR** (`public/icons`, `scripts/generate-pwa-icons.mjs`, `scripts/assets`)
- [ ] **Step 3: Gabungkan `package.json`**: ambil dependensi GEMMA449, pertahankan `sharp`, ubah name menjadi `bageur-frontend`, pertahankan script ikon BAGEUR
- [ ] **Step 4: Salin logo BAGEUR** ke `public/assets/images/logos/logo-bageur.png` (render dari SVG brand)
- [ ] **Step 5: `pnpm install` sukses**
- [ ] **Step 6: Commit**

### Task 2: Rebranding identitas & kota

**Files:**
- Modify: `src/**`, `index.html`, `capacitor.config.ts`, `vite.config.ts`, `scripts/**`, `.env.production`, `.env.example`

**Interfaces:**
- Consumes: basis Task 1.
- Produces: tidak ada lagi string `gemma449`/`GEMMA449`/`Sumedang`; identitas BAGEUR/Bandung di semua tempat.

- [ ] **Step 1: Ganti merek** `GEMMA449`/`Gemma449`/`gemma449` → `BAGEUR`/`Bageur`/`bageur` di semua file (kecuali node_modules)
- [ ] **Step 2: Ganti kota** `Kabupaten Sumedang`/`Sumedang` → `Kota Bandung`; deskripsi menjadi "Pendaftaran mushaf dan kontribusi nyata untuk Kota Bandung."
- [ ] **Step 3: `capacitor.config.ts`** → `appId: 'id.followtheline.bageur'`, `appName: 'BAGEUR'`
- [ ] **Step 4: `.env.production`** → `VITE_API_URL=https://bageur.followtheline.id/api`
- [ ] **Step 5: Verifikasi** `grep -ri "gemma\|sumedang" src index.html capacitor.config.ts vite.config.ts scripts .env.production` kosong
- [ ] **Step 6: Commit**

### Task 3: Palet warna amber & aset PWA

**Files:**
- Modify: `src/index.css`, `vite.config.ts`

**Interfaces:**
- Consumes: Task 2.
- Produces: tema amber BAGEUR; ikon PWA BAGEUR.

- [ ] **Step 1: `src/index.css`** → `--color-brand: #F59E0B; --color-brand-dark: #EA580C; --color-cream: #FFF8EF; --color-gold: ...` disesuaikan
- [ ] **Step 2: `vite.config.ts`** → manifest BAGEUR, `theme_color`/`background_color` krem hangat, cache `bageur-*`, `includeAssets` logo BAGEUR
- [ ] **Step 3: `pnpm build` sukses**
- [ ] **Step 4: Commit**

### Task 4: Selaraskan test script dengan BAGEUR

**Files:**
- Modify: `scripts/test-*.mjs`

**Interfaces:**
- Consumes: Task 2–3.
- Produces: suite `node --test` hijau.

- [ ] **Step 1: Jalankan `pnpm test`; catat kegagalan**
- [ ] **Step 2: Perbarui ekspektasi** (nama BAGEUR, kota Bandung, API `https://bageur.followtheline.id/api`, appId `id.followtheline.bageur`, cache `bageur-*`)
- [ ] **Step 3: `pnpm test` hijau**
- [ ] **Step 4: Commit**

### Task 5: Lint, typecheck, build penuh

**Files:**
- Modify: file yang dilaporkan eslint/tsc

- [ ] **Step 1: `pnpm lint`**
- [ ] **Step 2: `pnpm build` (tsc -b && vite build)**
- [ ] **Step 3: Perbaiki temuan; ulangi sampai hijau**
- [ ] **Step 4: Commit**

### Task 6: Konfigurasi Android BAGEUR

**Files:**
- Modify: `android/app/build.gradle`, `android/app/src/main/res/values/strings.xml`, `android/app/src/main/AndroidManifest.xml`

**Interfaces:**
- Consumes: Task 1.
- Produces: APK BAGEUR `id.followtheline.bageur`, versionName `1.0.0`, versionCode `1`.

- [ ] **Step 1: Ganti applicationId, namespace, label aplikasi**
- [ ] **Step 2: Set versionName/versionCode**
- [ ] **Step 3: `npx cap sync android` sukses (tanpa build SDK)**
- [ ] **Step 4: Commit**

### Task 7: Job CircleCI frontend

**Files:**
- Modify: `.circleci/config.yml`

- [ ] **Step 1: Tambah job `frontend`** (pnpm install, lint, test, build) mengikuti pola JEJAKA500
- [ ] **Step 2: `circleci config validate`** (bila CLI tersedia) atau validasi YAML
- [ ] **Step 3: Commit**

### Task 8: Deploy web BAGEUR

**Files:**
- Tanpa perubahan kode; unggah `frontend/dist` ke docroot addon domain.

- [ ] **Step 1: `pnpm build`**
- [ ] **Step 2: Unggah `dist` ke server** (cPanel UAPI / mekanisme deploy yang tersedia)
- [ ] **Step 3: Verifikasi `https://bageur.followtheline.id/` menampilkan SPA BAGEUR (200, judul BAGEUR)**
- [ ] **Step 4: Verifikasi fallback route dalam (`/lacak`) juga 200**
- [ ] **Step 5: Commit (bila ada perubahan repo)**

### Task 9: Review akhir

- [ ] **Step 1: `git status` bersih & `git log` rapi**
- [ ] **Step 2: Jalankan ulang `pnpm test && pnpm lint && pnpm build`**
- [ ] **Step 3: Review menyeluruh diff vs GEMMA449** untuk memastikan hanya perbedaan identitas/kota
