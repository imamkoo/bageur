# Distribusi APK Android — Runbook Lengkap (BAGEUR & JEJAKA500)

> Panduan langkah-demi-langkah untuk merilis APK **release** bertanda tangan.
> APK release ditandatangani dengan keystore **tetap**, sehingga versi berikutnya
> bisa dipasang di atas versi lama **tanpa perlu uninstall**.
>
> Dokumen ini bagian dari repo (bukan `docs/` root yang ter-ignore), jadi bisa
> dibaca semua anggota tim.

---

## 0. Ringkasan alur (tiga fase)

```
FASE A — Sekali saja (persiapan kunci & secret)
   1. Pastikan keystore release aman (~/.keys/<app>-release.jks)
   2. Isi 4 secret di GitHub Actions  ← ANDA LAKUKAN
   3. Uji coba workflow dari tab Actions (sekali)

FASE B — Setiap rilis versi baru
   4. Naikkan versi (bump-version.mjs)
   5. Commit → PR → merge ke main
   6. Buat tag vX.Y.Z → CI membangun & mengunggah APK  ← ANDA LAKUKAN
   7. Unduh APK dari GitHub Release / Actions artifact

FASE C — Distribusi ke HP
   8. Verifikasi APK (tanda tangan + versi)
   9. Kirim file ke tim / install ke HP
```

---

## 0.1. Output build: APK dan AAB

CircleCI membangun dua file sekaligus:

| File | Fungsi |
|---|---|
| `BAGEUR-<versi>.apk` | Distribusi langsung ke HP (GitHub Release + server) |
| `BAGEUR-<versi>.aab` | Upload ke Google Play Store (Android App Bundle) |
| `BAGEUR-<versi>.aab.sha256` | Checksum SHA-256 untuk verifikasi serah terima |

AAB tidak diunggah ke server APK. Ketiganya disimpan sebagai artifact CircleCI;
APK dan AAB juga dilampirkan ke GitHub Release. Untuk checklist penyerahan ke
pengelola akun Google Play, lihat
[`PLAYSTORE-HANDOVER.md`](./PLAYSTORE-HANDOVER.md).

### 0.2. Auto-upload AAB ke Play Store (Internal testing)

Setelah GitHub Release, job `android` otomatis mengunggah AAB ke Play Console
bila CircleCI env var `PLAY_SERVICE_ACCOUNT_JSON_B64` tersedia. Default track
adalah `internal`; ubah `PLAY_TRACK` bila ingin track lain. Bila secret belum
diisi, langkah upload dilewati dan pipeline tetap hijau.

Alur lengkap, persiapan service account, dan cara kerja prompt **Perbarui
sekarang** ada di
[`PLAYSTORE-HANDOVER.md`](./PLAYSTORE-HANDOVER.md) bagian 7.

---

## FASE A — Persiapan sekali saja

### A.1. Pastikan keystore release aman (wajib)

Keystore adalah **satu-satunya** kunci untuk menandatangani APK. Jika hilang:

- tidak ada cara memperbarui aplikasi yang sudah terpasang → semua pemasang
  **wajib uninstall** lalu install ulang, dan
- identitas aplikasi tidak bisa dibuktikan sebagai milikmu.

Lokasi keystore (sudah dibuat):

| App | Keystore | Alias | Password |
|---|---|---|---|
| BAGEUR | `~/.keys/bageur-release.jks` | `bageur-release` | tercatat di `session.md` workspace + Notion Security & Audit |
| JEJAKA500 | `~/.keys/jejaka500-release.jks` | `jejaka500-release` | tercatat di tempat yang sama |

**Yang harus Anda lakukan sekarang:**

1. Salin kedua keystore ke minimal 1 tempat cadangan aman:

   ```bash
   mkdir -p ~/Documents/backup-keys && chmod 700 ~/Documents/backup-keys
   cp ~/.keys/bageur-release.jks ~/Documents/backup-keys/
   cp ~/.keys/jejaka500-release.jks  ~/Documents/backup-keys/
   ls -l ~/Documents/backup-keys/
   ```
   
   > `cp: directory ... does not exist` berarti folder tujuan belum dibuat —
   > baris `mkdir -p` di atas menyelesaikannya.

   > JANGAN pernah menaruh salinan keystore di dalam repo, di Cloud Storage
   > publik, grup chat, atau drive yang bisa diakses orang lain.

2. Cek isi keystore (harusnya 1 entry, alias sesuai app):

   ```bash
   keytool -list -keystore ~/.keys/bageur-release.jks
   ```
   Program akan meminta password — lihat di `session.md` workspace.
   Hasil yang benar: `bageur-release`, valid, PKCS12, `CN=BAGEUR Release`.

### A.2. Isi secret GitHub Actions (wajib — sekali per repo)

Workflow `Android Release (APK bertanda tangan)` membaca 4 secret. Tanpa
secret ini workflow **gagal** di langkah "Restore keystore".

**Untuk repo BAGEUR** (`github.com/imamkoo/bageur`):

1. Buka: **Settings → Secrets and variables → Actions → New repository secret**.
2. Buat 4 secret satu per satu:

   | Nama secret | Nilai |
   |---|---|
   | `ANDROID_KEYSTORE_BASE64` | hasil `base64` keystore (cara di bawah) |
   | `ANDROID_KEYSTORE_PASSWORD` | `<lihat session.md workspace>` |
   | `ANDROID_KEY_ALIAS` | `bageur-release` |
   | `ANDROID_KEY_PASSWORD` | `<lihat session.md workspace>` |

   Membuat `ANDROID_KEYSTORE_BASE64` di laptop (macOS):

   ```bash
   base64 -i ~/.keys/bageur-release.jks
   ```
   Salin **seluruh output** (satu baris panjang) ke nilai secret.
   Alternatif agar langsung ke clipboard pilih salah satu:
   ```bash
   base64 -i ~/.keys/bageur-release.jks | pbcopy
   ```

3. Ulangi untuk **JEJAKA500** (`imamkoo/jejaka500`) dengan nilai:
   - `ANDROID_KEYSTORE_BASE64` = `base64 -i ~/.keys/jejaka500-release.jks | pbcopy`
   - `ANDROID_KEYSTORE_PASSWORD` = `<lihat session.md workspace>`
   - `ANDROID_KEY_ALIAS` = `jejaka500-release`
   - `ANDROID_KEY_PASSWORD` = `<lihat session.md workspace>`

> Secret hanya bisa diset, tidak bisa dibaca/dilihat lagi setelah disimpan.
> Kalau salah set, hapus dan buat ulang dengan nama yang sama.

### A.3. Uji coba workflow sekali (untuk memastikan secret benar)

1. Buka repo → **Actions** → workflow **“Android Release (APK bertanda tangan)”**
   → **Run workflow** (tombol di samping kanan atas) → **Run workflow**.
2. Tunggu selesai (sekitar 10–20 menit, ada satu job “Build & sign APK”).
3. Cek berhasil: semua langkah ✔, lalu buka **Artifacts** — harus ada
   `BAGEUR-release-apk` / `JEJAKA500-release-apk`.
4. Ini hanya **uji coba**; hasilnya boleh dibuang jika memang tidak dipakai.

> Jika gagal di langkah **Verify signature**: berarti keystore salah alias,
> atau secret `ANDROID_KEYSTORE_BASE64` bukan keystore yang benar.
> Jika gagal di **Restore keystore**: secret `ANDROID_KEYSTORE_BASE64` kosong.

---

## FASE B — Setiap rilis versi baru

Alur di bawah memakai contoh **v1.2.0**. Ganti dengan versi yang Anda rilis.
Angka `versionCode` otomatis naik +1 (dari `2` menjadi `3`) — **jangan pernah
menurunkannya**, Android menolak APK dengan `versionCode` yang tidak naik.

### B.1. Naikkan versi (di laptop)

Buka terminal di folder repo yang mau dirilis:

```bash
cd /Users/followthevoice/Downloads/imkollective/bageur/frontend
node scripts/bump-version.mjs 1.2.0
```
Output yang diharapkan: `versionName 1.0 -> 1.2.0; versionCode 2 -> 3`.
Ulangi untuk JEJAKA500 di folder `jejaka500/frontend` dengan perintah yang sama.

Cek hasilnya:

```bash
grep -n "versionCode\|versionName" android/app/build.gradle
```
Output yang diharapkan: `versionCode 3` dan `versionName "1.2.0"`.

Verifikasi cepat (tidak menyentuh build):

```bash
node scripts/bump-version.mjs --check
```
Output yang diharapkan: `OK — versionName 1.2.0, versionCode 3`.

### B.2. Commit + PR + merge ke `main`

Branch utama produksi ini adalah `main` (deploy otomatis saat push ke `main`).
Ikuti alur yang sudah dipakai sebelumnya:

```bash
cd /Users/followthevoice/Downloads/imkollective/bageur
git add frontend/android/app/build.gradle
git commit -m "chore(android): bump version to 1.2.0"
git push origin feat/android-demo-apk
```

Buat PR `feat/android-demo-apk → main` (atau push langsung ke `main` jika itu
alur yang Anda gunakan), lalu merge. Pastikan CI hijau sebelum merge.

> Hati-hati: merge ke `main` memicu deploy otomatis ke web —
> perubahan yang menyentuh frontend akan ikut ter-deploy. Wajar pada alur ini.

### B.3. Buat tag versi → CI membangun APK

Setelah merge ke `main`, buat tag:

```bash
cd /Users/followthevoice/Downloads/imkollective/bageur
git fetch origin
git tag v1.2.0
git push origin v1.2.0
```

Ini memicu workflow `Android Release (APK bertanda tangan)`. Tunggu sampai
selesai (10–20 menit).

Memantau progres:

```bash
gh run list --workflow "Android Release (APK bertanda tangan)"
gh run watch
```
`gh run watch` akan meminta pilihan run lalu menyala sampai selesai.

> Workflow juga bisa dijalankan manual tanpa tag (lihat A.3) bila ingin build
> APK tanpa membuat Release.

### B.4. Unduh APK

Ada dua tempat mengambil APK:

**Opsi 1 — GitHub Release (direkomendasikan untuk dibagikan):**
Buka `https://github.com/imamkoo/bageur/releases` → tag `v1.2.0` →
unduh `BAGEUR-1.2.0.apk`.

**Opsi 2 — Actions artifact:**
Buka **Actions → run terakhir workflow Android → Artifacts** → unduh
`BAGEUR-release-apk` (zip berisi APK). Artifact disimpan **90 hari**.

---

## FASE C — Distribusi ke HP

### C.1. Verifikasi APK sebelum dikirim (wajib, sekali tiap rilis)

Lakukan **setidaknya di laptop**. Jalankan dari mana saja:

```bash
APK=bageur-1.2.0.apk
$(ls ~/Library/Android/sdk/build-tools/*/apksigner | tail -1) verify --print-certs "$APK"
~/Library/Android/sdk/build-tools/35.0.0/aapt2 dump badging "$APK" | head -1
ls -l "$APK"
shasum -a 256 "$APK"
```
Ganti `bageur-1.2.0.apk` dengan nama file yang Anda unduh.

Hasil yang harus diperiksa:
- Tanda tangan: `Signer #1 certificate DN: CN=BAGEUR Release, ...` — **bukan** `CN=Android Debug`.
- Versi: `versionCode='3'` (naik) dan `versionName='1.2.0'`.
- Baris `package: name='id.followtheline.bageur'` harus cocok dengan app ini.

`ls -l` dan `shasum` untuk bukti ukuran + hash saat mengirim file.

**Kalau keluar `CN=Android Debug`** → jangan dikirim; berarti build release
tidak pakai keystore (salah config).

### C.2. Kirim ke tim & install di HP

- Bagikan file `.apk` via WhatsApp / Drive / USB (bukan Play Store).
- **Karena versi sebelumnya bertanda tangan debug**, penerima **wajib
  uninstall** aplikasi lama sekali:
  1. Tekan lama ikon → **Uninstall** (atau Setelan → Aplikasi → app → Uninstall)
  2. Install APK release baru
  3. Buka aplikasi → biarkan splash & sesi baru muncul

  Setelah itu, rilis berikutnya (versi `1.2.0 → 1.3.0`)
  cukup **install di atas** tanpa uninstall — karena tanda tangan sama.

- Di HP: jika muncul peringatan “aplikasi dari sumber tidak dikenal”,
  aktifkan **Install unknown apps** untuk browser/file manager yang dipakai
  (bukan menonaktifkan Play Protect sepenuhnya).

---

## Lampiran

### Lampiran A — Build release manual di laptop

Kalau tidak ingin menunggu CI (atau untuk uji coba cepat):

```bash
cd /Users/followthevoice/Downloads/imkollective/bageur/frontend
pnpm run build
npx cap sync android
cd android
export JAVA_HOME=/Users/followthevoice/tools/jdk-21.0.13.1+2/Contents/Home
./gradlew assembleRelease
```
`export JAVA_HOME` ini **wajib** — tanpa ini build gagal dengan error `invalid source release: 21`.

Kredensial keystore otomatis dibaca dari `frontend/android/keystore.properties`
(file lokal, ter-ignore git, sudah berisi jalur ke `~/.keys/...`).

Hasil: `android/app/build/outputs/apk/release/app-release.apk`
→ verifikasi seperti C.1.

### Lampiran B — Kalau keystore hilang/terbangun ulang

Tidak ada jalan pintas: APK baru akan bertanda tangan berbeda, dan Android
menolak penggantian tanpa uninstall. Lakukan:

1. Bawa/aplikasikan dampak ke tim: semua pemasang uninstall + install ulang
   sekali.
2. Buat keystore baru dan ulangi FASE A.1–A.3 dari nol.

### Lampiran C — Daftar file relevan

| Peran | File |
|---|---|
| Versioning | `frontend/scripts/bump-version.mjs` |
| Signing config | `frontend/android/app/build.gradle` |
| Proteksi keystore | `frontend/android/.gitignore` (`*.jks`, `*.keystore`, `keystore.properties`) |
| Workflow CI | `.github/workflows/android-release.yml` |
| Kredensial lokal | `frontend/android/keystore.properties` (tidak di-commit) |
| Test regresi | `frontend/scripts/test-release-config.mjs` |
