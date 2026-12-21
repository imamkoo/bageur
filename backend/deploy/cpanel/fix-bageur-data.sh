#!/usr/bin/env bash
# =============================================================================
#  fix-bageur-data.sh — Perbaiki data Kota Bandung di cPanel (BAGEUR)
# =============================================================================
#  Menjalankan:
#    1. Membersihkan & mengimpor katalog masjid Bandung (DMI Jabar).
#    2. Mengisi katalog saran sekolah (SD/SMP) dari Open Data Bandung.
#    3. Membersihkan config cache agar .env terbaru terbaca.
#
#  Cara pakai (di Terminal cPanel / SSH):
#     cd ~/followtheline.id/bageur/api
#     bash ../deploy/cpanel/fix-bageur-data.sh        # atau letakkan skrip di sini
#
#  Amat menyetujui perubahan data, jalankan dulu:
#     bash fix-bageur-data.sh --dry-run
# =============================================================================
set -euo pipefail

PROJECT="${HOME}/followtheline.id/bageur/api"
DRY_RUN=0

if [[ "${1:-}" == "--dry-run" ]]; then
    DRY_RUN=1
    echo "[i] Mode DRY-RUN — tidak ada perubahan yang ditulis ke database."
fi

# Gunakan ea-php84 bila ada (diperlukan karena deps butuh PHP >= 8.4).
if command -v ea-php84 >/dev/null 2>&1; then
    PHP=ea-php84
elif command -v ea-php83 >/dev/null 2>&1; then
    PHP=ea-php83
else
    PHP=php
fi
echo "[i] PHP: $($PHP -v | head -1)"

cd "$PROJECT"
echo "[i] Bekerja di: $PWD"

# --- 1. config cache + migrasi ---
echo "[1/4] Segarkan config cache (config:clear + config:cache) & jalankan migrasi..."
if [[ "$DRY_RUN" -eq 0 ]]; then
    $PHP artisan config:clear
    $PHP artisan config:cache
    # Terapkan migrasi yang belum berjalan (mis. kolom npsn/address/lat/lng
    # di school_suggestions) sebelum impor data.
    $PHP artisan migrate --force
fi

# --- 2. Masjid Bandung ---
echo "[2/4] Sinkronisasi masjid Kota Bandung..."

if [[ "$DRY_RUN" -eq 1 ]]; then
    $PHP artisan mosque:import-bandung --dry-run || true
else
    # Tampilkan rencana (jumlah non-Bandung yang akan dibersihkan + hasil parsial)
    $PHP artisan mosque:import-bandung --dry-run || true
    # Eksekusi nyata
    $PHP artisan mosque:import-bandung
fi

# --- 3. Sekolah Bandung ---
echo "[3/4] Impor saran sekolah Kota Bandung (SD/SMP dari Open Data; SMA dari apiindonesia.id)..."

if [[ "$DRY_RUN" -eq 1 ]]; then
    $PHP artisan school:import-bandung --dry-run || true
else
    $PHP artisan school:import-bandung --dry-run || true
    $PHP artisan school:import-bandung
fi

# --- 4. Verifikasi ---
echo "[4/4] Rangkuman verifikasi..."
$PHP artisan tinker --execute '
    $masjid = App\Models\Mosque::where("city", "like", "%Bandung%")->count();
    $sekolah = Illuminate\Support\Facades\DB::table("school_suggestions")->count();
    printf("Masjid Bandung : %d\n", $masjid);
    printf("Saran sekolah   : %d\n", $sekolah);
' || true

echo "[✓] Selesai. Periksa output di atas."
