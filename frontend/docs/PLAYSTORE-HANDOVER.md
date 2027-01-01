# Checklist Serah Terima Upload Play Store — BAGEUR

Dokumen ini untuk partner yang akan mengunggah BAGEUR ke akun Google Developer
miliknya. Aplikasi tetap milik Followtheline; partner hanya membantu upload dan
distribusi.

> **Jangan serahkan keystore, password keystore, atau password akun Google.**
> Partner cukup menerima file AAB yang sudah ditandatangani.

## 1. Identitas aplikasi

| Item | Nilai |
|---|---|
| Nama aplikasi | BAGEUR |
| Package name | `id.followtheline.bageur` |
| Version | cek `versionCode` / `versionName` di build terbaru (saat ini `2` / `1.0.1`) |
| Target SDK | 36 |
| Signing | Play App Signing; upload key tetap dipegang pemilik aplikasi |

## 2. File yang diserahkan

- [ ] `BAGEUR-<versi>.aab` — Android App Bundle release bertanda tangan.
  - Ambil dari GitHub Release atau artifact CircleCI setelah pipeline hijau.
  - Ini file yang diunggah ke Play Console, **bukan APK**.
- [ ] `BAGEUR-<versi>.aab.sha256` — checksum SHA-256 untuk verifikasi.
- [ ] Opsional: `BAGEUR-<versi>.apk` untuk uji internal di HP.
- [ ] Catatan rilis singkat.

**Jangan diserahkan:**

- `bageur-release.jks`
- password keystore / `ANDROID_KEYSTORE_PASSWORD`
- `keystore.properties`
- password akun Google partner

Partner memilih **Play App Signing** saat upload pertama. Update berikutnya
tetap memakai upload key yang sama; pemilik aplikasi membangun AAB baru lalu
mengirimkannya ke partner.

## 3. Aset Play Store

- [ ] Nama aplikasi: BAGEUR
- [ ] Deskripsi singkat
- [ ] Deskripsi lengkap
- [ ] Ikon 512×512 PNG
- [ ] Feature graphic 1024×500
- [ ] Minimal 2 screenshot HP (disarankan 4–8)
- [ ] Kategori aplikasi
- [ ] Email kontak
- [ ] Website
- [ ] URL Privacy Policy yang aktif
- [ ] Email/URL permintaan hapus data

## 4. Isian Play Console

- [ ] **Data safety** — daftar data yang dikumpulkan (misalnya nama, nomor
      WhatsApp, email, jenjang, kecamatan, data pendaftaran/pembayaran) dan
      pastikan konsisten dengan Privacy Policy.
- [ ] **Content rating**
- [ ] **Target audience**
- [ ] **Ads declaration** — deklarasikan sesuai kenyataan.
- [ ] **App access** — jika ada halaman yang butuh login, siapkan akun demo
      dan langkah akses untuk reviewer.
- [ ] Deklarasi government app / news / financial sesuai kenyataan.

## 5. Akses dan perlindungan kepemilikan

- [ ] Partner memastikan akun Google Developer-nya **sudah verified** dan bisa
      publish.
- [ ] Partner mengundang akun Google pemilik aplikasi sebagai **Admin** di Play
      Console. Jangan berbagi password akun Google.
- [ ] Aktifkan 2FA.
- [ ] Buat perjanjian tertulis yang memuat:
  - Aplikasi BAGEUR milik Followtheline/pemilik aplikasi.
  - Partner hanya membantu upload dan distribusi.
  - Partner tidak boleh mengubah, menjual, atau memindahkan aplikasi tanpa
    persetujuan.
  - Partner wajib menambahkan pemilik sebagai admin.
  - Partner wajib membantu transfer aplikasi ke akun Followtheline setelah
    akun tersebut siap.
  - Partner tidak boleh mengakses data peserta/backend.
- [ ] Sepakati nama developer yang akan tampil di Play Store (biasanya mengikuti
      nama akun partner).

## 6. Urutan upload

1. Partner membuat aplikasi baru di Play Console dengan nama **BAGEUR**.
2. Upload `BAGEUR-<versi>.aab` ke track **Internal testing**.
3. Tambahkan tester, install dari Play Store, dan uji login/alur utama.
4. Lengkapi store listing dan App content.
5. Ajukan review lalu rilis ke **Production**.
6. Untuk update berikutnya: kirim AAB baru dengan `versionCode` lebih tinggi
   dan upload key yang sama.

## 7. Alur update setelah rilis Play Store

1. Setiap push ke `main` menjalankan CircleCI dan membangun APK + AAB baru
   dengan `versionCode` yang lebih tinggi.
2. Ambil AAB terbaru dari GitHub Release atau artifact CircleCI.
3. Upload AAB ke Play Console: **Internal testing** dulu, lalu **Production**.
4. Pengguna yang memasang dari Play Store mendapat update lewat Play Store;
   aplikasi menampilkan tombol **Perbarui sekarang** saat Play In-App Update
   mendeteksi versi baru.
5. Aplikasi yang dipasang di luar Play Store (sideload) tidak lagi menampilkan
   tombol **Unduh APK**. Untuk pindah ke jalur Play Store, pengguna perlu
   uninstall APK lama lalu install dari Play Store.

## 8. Template pesan serah terima

> Halo, berikut paket upload BAGEUR ke Play Store:
> - AAB: `BAGEUR-<versi>.aab`
> - Checksum: `BAGEUR-<versi>.aab.sha256`
> - Package: `id.followtheline.bageur`
>
> Mohon upload ke track Internal testing dulu, lalu tambahkan akun Google saya
> sebagai Admin di Play Console. Keystore dan password tidak saya serahkan;
> untuk update berikutnya saya kirim AAB baru dengan upload key yang sama.
> Mohon konfirmasi juga nama developer yang akan tampil dan kesediaan membantu
> transfer aplikasi ke akun Followtheline setelah akun kami siap.
