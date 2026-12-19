# Data wilayah Kota Bandung

`districts.json` berisi 30 kecamatan Kota Bandung (kode BPS `3273xx0`),
diambil dari proyek publik
<https://emsifa.github.io/api-wilayah-indonesia/api/districts/3273.json>
pada 19 Desember 2026.

- Format: array objek `{ "id": "3273010", "name": "BANDUNG KULON" }`
  (`id` = kode BPS, dipakai sebagai kolom `districts.code` untuk Smart Code).
- Dipakai oleh `DistrictSeeder` (lokal/test) dan migrasi
  `2026_12_19_000100_import_bandung_districts` (produksi) sehingga tidak
  butuh jaringan saat seed/deploy.
- Kota ini dipetakan ke manifest program sebagai `data_imports: [bandung]`.
- Data dapat berubah di sumber aslinya; verifikasi admin tetap menjadi
  sumber kebenaran.
