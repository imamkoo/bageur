# BAGEUR SPA Frontend — Design

Tanggal: 2026-12-19
Status: disetujui (paritas penuh dengan JEJAKA500/GEMMA449, beda hanya kota & data)

## Tujuan

Membangun SPA peserta BAGEUR (Bandung) yang bisa diakses lewat web dan APK
Android, dengan paritas penuh terhadap JEJAKA500/GEMMA449. Satu-satunya
perbedaan yang disengaja: identitas program (nama, logo, warna), kota
(Bandung), dan data kota (kecamatan/masjid/komunitas dari backend BAGEUR).

## Basis

Basis kode: `gemma449/frontend` (frontend paling mutakhir: sudah memuat
campaign gate, `appWelcomeGate`, dan perbaikan UI terbaru). JEJAKA500 dipakai
sebagai pembanding bila ada perbedaan.

Hasil akhir berada di `bageur/frontend` (sudah berisi aset brand + generator
ikon PWA).

## Stack

- React 19, Vite 8, TypeScript 6, Tailwind CSS 4
- React Router 7, framer-motion (`LazyMotion` + `domAnimation`)
- `vite-plugin-pwa` (Workbox), `workbox-window`
- Capacitor 8 (`@capacitor/core`, `android`, `app`, `cli`, `haptics`,
  `splash-screen`, `status-bar`)
- Package manager: pnpm

## Arsitektur

```
frontend/
  index.html
  vite.config.ts          # PWA manifest BAGEUR, cache bageur-*, proxy dev
  capacitor.config.ts     # appId id.followtheline.bageur, appName BAGEUR
  src/
    main.tsx  App.tsx
    pages/                # 11 halaman (lihat daftar rute)
    components/           # navbar, hero, carousel, batch card, selector, dsb.
    hooks/                # useMediaQuery, useBageurData (ganti useHut500Data)
    lib/                  # api.ts + modul logika murni (.mjs/.d.mts) + test
    types/
    assets/
  public/                 # icons PWA (sudah ada), fonts, images
  scripts/                # test-*.mjs, generate-pwa-icons.mjs
  android/                # proyek Capacitor
```

Aliran data satu arah: halaman memanggil hook → hook memanggil `lib/api.ts`
→ fetch bertipe ke backend Laravel. Modul logika murni dipisah `.mjs` agar
bisa diuji dengan `node --test` tanpa browser.

## Rute

Sama persis dengan GEMMA449:

- `/` beranda
- `/daftar` form pendaftaran
- `/daftar/selesai` ringkasan + bayar
- `/lacak`, `/status/:kode` cek status
- `/kecamatan/:slug`, `/batch/:slug`, halaman batch penuh/tertutup
- `/komunitas`
- `/dukungan`
- `/syarat-ketentuan`, `/kebijakan-privasi`

## Konfigurasi BAGEUR

- `VITE_API_URL` produksi: `https://bageur.followtheline.id/api`
  (dev default `http://127.0.0.1:8000/api`).
- PWA: name `BAGEUR`, lang `id`, theme amber/krem; cache `bageur-*`;
  `navigateFallbackDenylist` untuk `/api`, `/admin`, `/livewire`, `/up`.
- Capacitor: `id.followtheline.bageur`, nama `BAGEUR`, `webDir dist`.
- Versi aplikasi BAGEUR mulai `1.0.0` (versionCode 1).

## Merek

- Palet: brand amber `#F59E0B` → oranye `#EA580C`, latar krem hangat,
  teks ink gelap (mengikuti logo BAGEUR).
- Logo/ikon: `brand/bageur-*.svg` + `public/icons/*` yang sudah ada.
- Font: Inter (sama seperti program lain).

## Pengujian

- `node --test scripts/test-*.mjs`: booking payload, phone, community view,
  support form, campaign gate, SW denylist, android assets, app version.
- `eslint .`, `tsc -b`, `pnpm build`.
- Test backend BAGEUR tetap hijau (297/297) karena frontend tidak mengubah API.

## CI/CD

- CircleCI (satu-satunya jalur CI): job `frontend` (install, lint, test, build)
  dan job `android` (build & sign APK) mengikuti pola JEJAKA500/GEMMA449.
- Deploy web: artefak `dist` diunggah ke docroot addon domain
  `bageur.followtheline.id`; root `.htaccess` yang ada menangani fallback SPA,
  `/api`, dan `/admin`.
- APK: signing memakai keystore dari secrets CI; rilis lewat GitHub Release.

## Risiko

- `.env` produksi backend berada di docroot induk; frontend tidak boleh
  memuat secret apa pun (hanya `VITE_API_URL` yang publik).
- Cache service worker bisa menyajikan aset lama saat deploy → gunakan
  `registerType: 'prompt'` dan `cleanupOutdatedCaches`.
- Build Android butuh SDK di CI; job android tidak dijalankan ulang setiap PR
  bila tidak ada perubahan `android/`.
