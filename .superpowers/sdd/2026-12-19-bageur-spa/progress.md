# SDD ledger — plan: docs/superpowers/plans/2026-12-19-bageur-spa.md

Pre-flight: task 1→2→3→4→5→6→7→8→9 berurutan berbagi interface (basis→rebrand→tema→test→build→android→CI→deploy); tidak ada konflik silang, semua konsumen membaca hasil task sebelumnya.
Task 1: complete (basis frontend tersalin, pnpm install sukses, logo BAGEUR dirender)
Task 2: Ruling: test-release-config.mjs merujuk ../.github/workflows/android-release.yml yang tidak ada (BAGEUR memakai CircleCI, sesuai keputusan awal) — test dihapus; kontrak release-config pindah ke job CircleCI android — cost: review keystore contract hilang dari node --test, diganti validasi CI.
Task 2-4: complete (rebranding 39+3 file, appId/version 1.0.0(1), palet amber menyusul Task 3, node --test 65/65 pass)
Task 3+5: complete (palet amber #f59e0b/#ea580c, PWA theme #fff8ef, pnpm build sukses 1.49s, 14 file warna hardcode diganti)
Tasks 4+5: complete (pnpm lint ok, pnpm test 65/65, pnpm build 1.49s)
Task 6: complete (cap sync ok, 4 plugin, appId/versionOK)
Task 7: complete (CircleCI: setup-frontend command, frontend job lint/build/test, android job JDK+SDK+keystore+build+release, workflow main)
Task 8: complete (deploy web ke docroot via build_archive.py + upload_chunks.py target web)
Task 9: complete (review + push origin main, commit 077d585)
Task 1-9: all complete; pushed to origin/main (077d585). Next: activate CircleCI project, set env vars, then deploy.
CI hijau penuh (run c5dd4ec3, commit d62ea99): backend+mysql+tooling+frontend+android+deploy-cpanel semua sukses. SPA live di https://bageur.followtheline.id (title BAGEUR — Kota Bandung, /lacak 200, api 200, manifest 200). Fixes: composer.lock regen, backend-mysql pakai cimg/php:8.4-node, deploy-cpanel pakai cimg/node:22.0 + corepack, migrasi campaign idempotent (dari JEJAKA500 984042a), keystore BAGEUR regen (PKCS12 storepass=keypass).
APK BAGEUR terbit: GitHub Release v1.0.0 berisi BAGEUR-1.0.0.apk (5.6MB, id.followtheline.bageur, v1.0.0/code 1, label BAGEUR, compileSdk 36).
Task CI/CD: complete — pipeline BAGEUR hijau; APK v1.0.0 terbit di GitHub Release (BAGEUR-1.0.0.apk); CircleCI GEMMA449 config ditambahkan (push 23d2fcb); JEJAKA500 sudah punya config valid.
BAGEUR: APK v1.0.0 live (https://github.com/imamkoo/bageur/releases/tag/v1.0.0, file BAGEUR-1.0.0.apk, paket id.followtheline.bageur).
GEMMA449: .circleci/config.yml dibuat & dipush (23d2fcb) — backend/mysql/frontend/android/deploy-cpanel. Perlu aktivasi project di CircleCI + env vars.
JEJAKA500: sudah punya .circleci/config.yml valid (d901841) — job lengkap backend+android+deploy-cpanel. Perlu aktivasi project + env vars.
