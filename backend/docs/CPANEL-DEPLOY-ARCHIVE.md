# Deploy Arsip via Endpoint HMAC (cPanel)

Dokumen ini menjelaskan jalur deploy yang dipakai BAGEUR sejak GitHub Actions
billing-locked: backend dibangun menjadi arsip, diunggah per potongan, lalu
diekstrak oleh handler PHP di server. Tidak ada FTP/FTPS.

## Titik pasang di server

| Komponen | Lokasi | URL |
|---|---|---|
| Shim publik | `api/public/cpanel-deploy.php` | `https://bageur.followtheline.id/api/public/cpanel-deploy.php` |
| Handler | `api/storage/cpanel-deploy/cpanel-deploy-handler.php` | tidak dapat diakses web |
| Library | `api/storage/cpanel-deploy/deploy-lib.php` | tidak dapat diakses web |
| Secret | `api/storage/cpanel-deploy/deploy-secret.txt` | tidak dapat diakses web |
| Nonce | `api/storage/cpanel-deploy/nonces/` | tidak dapat diakses web |
| Staging | `api/staging/` (sementara, dibersihkan handler) | tidak dapat diakses web |

`api/storage/` berada di dalam docroot `bageur/` tetapi ditutup rewrite
(`^api` → `api/public/index.php`), sehingga request web tidak menjangkau handler
maupun secret. Shim di `api/public/` hanya memuat handler.

## Protokol

1. `build_archive.py backend` menghasilkan ZIP + manifest (`sha256`, `file_count`,
   `bytes`, `target`).
2. `upload_chunks.py` mengirim potongan multipart ke endpoint:
   - header `X-Deploy-Target: backend` (atau `web`),
   - `X-Deploy-Timestamp`, `X-Deploy-Nonce`, `X-Deploy-Signature`,
   - `X-Deploy-Archive-Sha256`.
3. Tanda tangan: `HMAC-SHA256(secret, timestamp:nonce:archive_sha256)`.
   - Jendela waktu 600 detik; nonce yang sama ditolak (replay guard).
4. Server menyimpan potongan, menggabungkannya, memverifikasi SHA-256, lalu
   mengekstrak:
   - target `backend`: arsip mendarat di app root (`api/`);
     prefiks `public/` dipetakan ke docroot (`api/public/`) sehingga
     `.htaccess` Laravel tetap terjaga dan SPA di root tidak tertimpa.
   - target `web`: aset SPA mendarat di docroot.
   - target `apk`: satu berkas `.apk` di root arsip mendarat di
     `downloads/<nama>.apk` di docroot web. Job `android` CircleCI mengunggah
     APK ke sini setelah GitHub Release; `/api/app-version` dan
     `/api/app-download` memakai
     `https://<domain>/downloads/<NAMA>-<versi>.apk` bila berkas ada di
     server (`ANDROID_APP_LOCAL_APK_URL`, `ANDROID_APP_LOCAL_APK_DIR`), dan
     otomatis kembali ke GitHub selama APK baru belum tersedia.
   - target `backend`: handler menyimpan daftar entri yang ditulis di
     `api/storage/cpanel-deploy/deployed-backend.json`; pada deploy
     berikutnya, entri lama yang tidak ada lagi di arsip (file yang
     di-rename atau dihapus di repo) dihapus dari server. File milik
     server (`.env`, `storage/`, upload) tidak pernah masuk daftar ini.

Batas: potongan ≤ 8 MiB, total ≤ 400 MiB (dikunci `MAX_CHUNK_BYTES` /
`MAX_TOTAL_BYTES` di handler).

## Aturan keamanan

- Secret 64 hex di `deploy-secret.txt`; salinan lokal hanya di
  `~/.config/imkollective-secrets/follow-the-line/work/deploy-secret-bageur.txt`.
- Jangan pernah menaruh secret di repo, CLI history, atau log.
- Helper PHP ad-hoc di `public/` hanya untuk darurat: pakai, lalu netralkan
  menjadi `http_response_code(404)`.
- Deploy tidak menyentuh database; migrasi dijalankan terpisah dengan endpoint
  maintenance ber-token.

## Jalur CI

CircleCI `.circleci/config.yml` job `deploy-cpanel` (main saja, setelah
`backend` dan `deploy-tooling` hijau) menjalankan preflight endpoint lalu
`build_archive.py` + `upload_chunks.py`. `CPANEL_DEPLOY_SECRET` dan
`CPANEL_DEPLOY_ENDPOINT` disediakan sebagai environment variable project.
