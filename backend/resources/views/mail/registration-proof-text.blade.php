{{ $brand['name'] }}
{{ $brand['tagline'] }}

TIKET PENDAFTARAN

Halo {{ $registration->name }},

Pendaftaran Anda sudah kami terima. Simpan email ini sebagai bukti pendaftaran.

Kode pendaftaran: {{ $registration->registration_code }}
Nama: {{ $registration->name }}
Jenjang: {{ \App\Support\EducationLevel::label($registration->education_level) }}
Edisi: {{ strtoupper((string) $registration->edition) }}
@if (filled(config('whatsapp.event.schedule')))
Jadwal: {{ config('whatsapp.event.schedule') }}
@endif
@if (filled(config('whatsapp.event.location')))
Lokasi: {{ config('whatsapp.event.location') }}
@endif

Lihat detail pendaftaran: {{ $detailsUrl }}

Tunjukkan QR tiket saat diperlukan. QR juga terlampir sebagai qr.png.

Terima kasih,
{{ $brand['name'] }}

Butuh bantuan? Balas email ini atau hubungi {{ $brand['support_email'] }}.
Email otomatis dari {{ $brand['name'] }} · {{ $brand['tagline'] }}
