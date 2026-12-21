<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_categories', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name');
            $table->json('benefits')->nullable()->after('description');
            $table->json('invitation')->nullable()->after('benefits');
        });

        // Isi awal memakai copy yang berlaku saat ini agar tampilan tidak berubah
        // dan admin langsung punya konten untuk diedit.
        $defaults = [
            'kampung' => [
                'description' => 'Untuk warga kampung, dihimpun per kecamatan dalam satu mushaf bersama.',
                'benefits' => [
                    'Satu halaman Al-Qur’an yang akan ditulis (A3 berwarna)',
                    'Pensil, penghapus, dan rautan',
                    'Cover Al-Qur’an + finishing',
                ],
                'invitation' => null,
            ],
            'reguler' => [
                'description' => 'Untuk peserta umum dengan alur pendaftaran standar.',
                'benefits' => [
                    'Surat Yasin Follow the Line',
                    'Satu lembar Al-Qur’an FTL (A4 hitam-putih) yang akan ditulis berjamaah, satu orang satu halaman berbeda',
                    'Pensil, penghapus, dan rautan',
                    'Piagam Penghargaan dari Pemerintah Daerah',
                ],
                'invitation' => null,
            ],
            'vip' => [
                'description' => 'Untuk peserta prioritas dengan fasilitas akses khusus.',
                'benefits' => [
                    'Surat Yasin Follow the Line',
                    'Amplop berisi satu lembar Al-Qur’an FTL (A4 hitam-putih) yang akan ditulis berjamaah, satu orang satu halaman berbeda',
                    'Pensil, penghapus, dan rautan',
                    'Piagam Penghargaan dari Pemerintah Daerah',
                    'Papan jalan (clipboard)',
                ],
                'invitation' => [
                    'kicker' => 'Paket VIP',
                    'title' => 'VIP',
                    'description' => 'Jalur khusus untuk Masjid, Komunitas, dan Umum. Kuota mengikuti ketersediaan; detail lokasi dan tamu kehormatan diumumkan setelah dikonfirmasi panitia.',
                    'notes' => [
                        'Kategori Masjid, Komunitas, atau Umum',
                        'Perlengkapan menulis lengkap',
                        'Kuota terbatas',
                    ],
                ],
            ],
        ];

        foreach ($defaults as $slug => $content) {
            $row = DB::table('price_categories')->where('slug', $slug)->first();

            if ($row === null) {
                continue;
            }

            $updates = [];

            if ($row->description === null) {
                $updates['description'] = $content['description'];
            }

            if ($row->benefits === null) {
                $updates['benefits'] = json_encode($content['benefits'], JSON_UNESCAPED_UNICODE);
            }

            if ($row->invitation === null && $content['invitation'] !== null) {
                $updates['invitation'] = json_encode($content['invitation'], JSON_UNESCAPED_UNICODE);
            }

            if ($updates !== []) {
                DB::table('price_categories')->where('id', $row->id)->update($updates);
            }
        }
    }

    public function down(): void
    {
        Schema::table('price_categories', function (Blueprint $table) {
            $table->dropColumn(['description', 'benefits', 'invitation']);
        });
    }
};
