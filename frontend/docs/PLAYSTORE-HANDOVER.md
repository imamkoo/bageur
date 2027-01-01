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

## 7. Alur update otomatis (push `main` → Play Store → prompt update)

### 7.1 Gambaran alur

```
push ke main
  │
  ├─ CircleCI: backend, backend-mysql, frontend, deploy-tooling
  ├─ deploy-cpanel: deploy backend + web
  └─ android (setelah deploy-cpanel hijau)
       ├─ build APK + AAB, versionCode naik otomatis
       ├─ GitHub Release: BAGEUR-<versi>.apk/.aab/.sha256
       ├─ Upload AAB ke Play Store (jika secret Play tersedia)
       │    ├─ PLAY_TRACK=internal (default)
       │    ├─ buat edit → upload AAB → update track → commit
       │    └─ Play Console memproses release
       ├─ upload APK ke server + clear cache app-version
       └─ selesai
              │
              ▼
Play Store mendeteksi versi baru
              │
              ▼
HP yang memasang aplikasi dari Play Store membuka aplikasi
              │
              ▼
AppUpdatePrompt: "Pembaruan tersedia di Play Store"
                 + tombol "Perbarui sekarang"
```

### 7.2 Persiapan sekali (wajib sebelum auto-upload aktif)

1. Partner upload AAB pertama secara manual ke Play Console → **Internal
   testing**. Auto-upload tidak bisa membuat aplikasi baru; aplikasi dan package
   `id.followtheline.bageur` harus sudah terdaftar di Play Console.
2. Buat **service account** di Google Cloud, aktifkan **Google Play Android
   Developer API**, lalu buat key JSON service account.
3. Di Play Console → **Users and permissions**, undang email service account
   dengan izin release ke track **Internal testing** (atau Production nanti).
4. Di CircleCI project → **Environment Variables**, isi:
   - `PLAY_SERVICE_ACCOUNT_JSON_B64` — isi file JSON service account yang sudah
     di-base64 menjadi satu baris.
   - `PLAY_TRACK` — `internal` (default kalau tidak diisi).
   - Opsional `PLAY_RELEASE_STATUS` — `completed` (default), `draft`,
     `inProgress`, atau `halted`.
   - Opsional `PLAY_USER_FRACTION` — `0.1`–`1` untuk staged rollout bila
     `PLAY_RELEASE_STATUS=inProgress`.
   - Opsional `PLAY_RELEASE_NOTES` — catatan rilis; default dibuat otomatis
     dari versi dan commit.
   - Opsional `PLAY_RELEASE_LANGUAGE` — `id-ID` (default).
5. Jangan menaruh JSON service account di repo, chat, atau artifact. Hanya di
   CircleCI environment variables.

### 7.3 Setiap kali ada update

1. Commit + push ke `main`.
2. Tunggu CircleCI hijau. Job `android` akan:
   - build APK + AAB dengan `versionCode` lebih tinggi;
   - membuat GitHub Release;
   - upload AAB ke Play Console bila `PLAY_SERVICE_ACCOUNT_JSON_B64` ada;
   - bila secret belum diisi, langkah upload dilewati dan pipeline tetap hijau;
     AAB tetap tersedia di GitHub Release/artifact.
3. Cek log step **Upload AAB ke Play Store (Internal testing)**:
   - sukses: `Berhasil upload AAB ke Play Store: package=... versionCode=... track=internal status=completed`
   - gagal: job `android` merah; perbaiki izin/service account lalu push ulang
     atau upload AAB manual.
4. Buka Play Console → **Testing → Internal testing**; pastikan release baru
   muncul dan dibagikan ke tester.
5. Di HP yang memasang aplikasi dari Play Store (bukan sideload):
   - buka aplikasi setelah Play Store selesai memproses release;
   - `AppUpdatePrompt` menampilkan **Pembaruan tersedia di Play Store**;
   - tekan **Perbarui sekarang** untuk menjalankan Play In-App Update.
6. Untuk naik ke Production nanti: ubah `PLAY_TRACK=production` di CircleCI,
   atau promote release dari Internal testing ke Production di Play Console.

### 7.4 Catatan penting

- Prompt update hanya muncul di aplikasi yang terpasang dari Play Store. APK
  sideload tidak lagi menampilkan tombol **Unduh APK**.
- Play Store bisa butuh waktu memproses release; prompt muncul saat aplikasi
  dibuka setelah Play Store mendeteksi update tersedia.
- Auto-upload memakai `versionCode` dari AAB yang di-build; jangan upload manual
  AAB dengan `versionCode` sama/lebih rendah.
- Untuk mematikan auto-upload sementara, kosongkan/hapus
  `PLAY_SERVICE_ACCOUNT_JSON_B64`; pipeline tetap build AAB dan GitHub Release.
- Untuk pindah dari APK sideload ke Play Store, pengguna perlu uninstall APK
  lama lalu install dari Play Store (terutama bila Play App Signing memakai
  kunci baru dari Google).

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
