<?php

namespace App\Services\WhatsApp;

use App\Models\Registration;
use App\Support\EducationLevel;

final class PaymentSuccessMessageBuilder
{
    public function build(Registration $registration): string
    {
        $lines = [
            'Assalamu\'alaikum, pembayaran '.strtoupper((string) config('services.hub.program')).' berhasil.',
            'Ini bukti pendaftaran Anda (QR terlampir).',
            '',
            'Kode pendaftaran: '.$registration->registration_code,
            'Nama: '.$registration->name,
            'Jenjang: '.EducationLevel::label($registration->education_level),
            'Kecamatan: '.($registration->district?->name ?? '-'),
            'Batch: '.($registration->batch?->name ?? '-'),
            'Halaman: '.$registration->page_number,
        ];

        $schedule = config('whatsapp.event.schedule');
        if (is_string($schedule) && trim($schedule) !== '') {
            $lines[] = 'Jadwal: '.trim($schedule);
        }

        $location = config('whatsapp.event.location');
        if (is_string($location) && trim($location) !== '') {
            $lines[] = 'Lokasi: '.trim($location);
        }

        $lines[] = '';
        $lines[] = 'Status: Lunas';
        $lines[] = 'Total pembayaran: '.$this->formatRupiah((int) $registration->total_payment);
        $lines[] = '';
        $lines[] = 'Tunjukkan QR ini saat verifikasi. Simpan juga kode pendaftaran untuk cek status.';

        return trim(implode("\n", $lines));
    }

    private function formatRupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
