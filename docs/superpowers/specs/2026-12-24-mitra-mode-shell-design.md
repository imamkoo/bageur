# Mode Mitra — Shell Terpisah dalam Satu App (Mobile/APK/PWA)

## Tujuan

Mode Mitra terasa seperti "aplikasi kedua" di dalam satu APK (pola DANA / DANA
Bisnis, Pluang): header, aksen, dan bottom navigation sendiri, dengan tombol
switch yang jelas dua arah. Mode terakhir yang dipakai diingat saat app dibuka
ulang. Desktop tidak berubah.

## Lingkup

- Mobile view/APK dan PWA standalone (`isApp`): shell peserta dan shell Mitra.
- Desktop (`lg` ke atas): tetap memakai `AppNavbar` + konten seperti sekarang.
- Backend, token, dan endpoint tidak berubah. Tidak ada dependency baru.

## Keputusan Produk

1. **Dua shell, satu app.** Shell Mitra membungkus semua route `/mitra/*`
   (mobile). Di dalamnya tidak ada elemen shell peserta (bottom nav peserta,
   navbar peserta, tab Cek Kode/Bantuan peserta).
2. **Tanpa tab Mitra di bottom nav peserta.** Sesuai pola DANA/Pluang, bottom
   nav peserta tetap 3 item: Beranda, Cek Kode, Bantuan. Pintu masuk ke Mitra
   adalah entri "Mode Mitra" di halaman peserta (beranda + halaman akun/profil
   peserta bila ada), bukan tab navigasi.
3. **Mode terakhir diingat.** `audience` di `localStorage` (`mitra` | `peserta`):

   | Audience | Buka app di `/` | Buka lewat deep link |
   |---|---|---|
   | `mitra` | langsung shell Mitra (`/mitra`) | halaman tujuan (tetap jalan) |
   | `peserta` / belum ada | beranda peserta | halaman tujuan |

   Role picker layar awal tetap tampil hanya bila belum ada pilihan peran.
4. **Switch dua arah.**
   - Peserta → Mitra: tombol "Mode Mitra" → `saveAudience('mitra')` → `/mitra`.
     Bila token Mitra masih tersimpan, langsung dashboard; bila tidak ada,
     form login Mitra.
   - Mitra → Peserta: tab **Akun** di shell Mitra → tombol "Mode peserta" →
     `saveAudience('peserta')` → beranda peserta. Token Mitra tetap tersimpan
     (tidak logout), jadi kembali ke Mitra tidak perlu PIN selama sesi berlaku.
5. **Logout** tetap mencabut token di server, menghapus token lokal, menghapus
   audience `mitra` (kembali ke pilihan peran), dan menampilkan form login.

## Navigasi Shell Mitra (4 tab)

| Tab | Route | Isi |
|---|---|---|
| Beranda | `/mitra` | Ringkasan voucher (tersisa/terpakai/cashflow), daftar voucher + filter, CTA "Beli voucher", cetak & scan QR |
| Daftar | `/mitra/daftar` | Form pendaftaran peserta massal (dipindah dari `MitraPage`) |
| Beli | `/mitra/checkout` | Checkout voucher (halaman yang sudah ada) |
| Akun | `/mitra/akun` | Identitas Mitra, "Mode peserta", "Keluar" |

- Detail pesanan `/mitra/pesanan/:kode` dan `/mitra/checkout` memakai shell
  Mitra; tab Beli aktif untuk keduanya.
- Di desktop, route `/mitra/daftar` dan `/mitra/akun` tetap dapat dibuka dengan
  kerangka desktop lama.
- Navigasi tab mobile memakai `Link`/`NavLink` dan menandai tab aktif.

## Perbedaan Visual Antar Mode (mobile/APK/PWA)

Kedua mode harus terlihat jelas berbeda, bukan sekadar beda isi:

- **Shell peserta**: tetap seperti sekarang — `AppNavbar`/`MobileAppNavigation`
  dengan latar `primary-strong`/putih dan aksen `brand`; beranda cream.
- **Shell Mitra**: header sendiri berlatar gelap `bg-ink` dengan teks putih,
  lencana "Mode Mitra" berwarna `gold`, dan identitas Mitra di kanan; latar
  konten `bg-ink/[0.03]`/`bg-cream` dengan kartu yang sama; bottom nav Mitra
  berlatar `bg-ink` dengan tab aktif beraksen `gold`. Aksen tombol utama tetap
  `brand` agar konsisten dengan merek.
- Tab aktif ditandai jelas (warna + `aria-current`).
- Memakai token warna yang sudah ada (`ink`, `gold`, `brand`, `cream`) sehingga
  otomatis mengikuti palet bageur, gemma449, dan jejaka500.

## Perubahan Teknis (arah, detail di plan)

- Komponen baru `MitraShell` (header khusus Mitra dengan penanda "Mode Mitra",
  `<Outlet />`, bottom nav Mitra) dan rute bersarang di `App.tsx` untuk
  `/mitra/*`.
- `MitraPage` dipecah: ringkasan/voucher (Beranda), form massal (Daftar), dan
  identitas (Akun) dipisah menjadi komponen/halaman terpisah agar tiap file
  fokus; logika sesi dan pemuatan voucher dipakai bersama lewat hook
  (`useMitraSession`) atau props, tanpa fetch ganda.
- `MobileAppNavigation` (peserta) kehilangan item Mitra.
- Entri "Mode Mitra" ditempatkan di beranda peserta mobile (mis. blok/aksi
  ringkas setelah hero) dan tetap memanggil `saveAudience('mitra')` + navigate.
- `AppNavbar`: tautan Mitra di desktop dipertahankan (desktop tidak berubah).
- `shouldResumeMitra` / `appWelcomeGate` disesuaikan: resume ke `/mitra` hanya
  dari root dan `isApp`; dari route Mitra lain atau deep link tidak dibajak.

## Keamanan & Kompatibilitas

- Tidak menyimpan PIN; hanya bearer token dan audience seperti fase sebelumnya.
- APK lama tetap berjalan: endpoint HP + PIN tidak diubah.
- Deep link `/booking/details?code=...` selalu membuka halaman peserta meski
  audience `mitra`; tab/bottom nav Mitra tidak tampil di route peserta.
- `audience = mitra` tanpa token valid tetap mendarat di shell Mitra dengan
  form login, bukan dilempar ke beranda peserta.

## Tes

- Unit: helper gate/routing shell (audience + isApp + pathname → shell/tujuan),
  test sumber: bottom nav peserta tidak memuat `/mitra`, shell Mitra tidak
  memuat `MobileAppNavigation`, tab Mitra 4 item dengan route benar.
- Build + lint + tes frontend yang ada tetap hijau.
- Manual QA APK: buka ulang setelah force-close (terakhir Mitra → shell Mitra),
  switch Mode peserta/Mode Mitra, logout, deep link, desktop tidak berubah.
