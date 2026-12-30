<x-mail::message>
# Tiket Pendaftaran

Halo **{{ $registration->name }}**,

Pendaftaran Anda sudah kami terima. Simpan email ini sebagai bukti pendaftaran.

**Kode pendaftaran:** {{ $registration->registration_code }}

**Jenjang:** {{ \App\Support\EducationLevel::label($registration->education_level) }}

**Edisi:** {{ strtoupper((string) $registration->edition) }}

@if (filled(config('whatsapp.event.schedule')) || filled(config('whatsapp.event.location')))
**Jadwal:** {{ config('whatsapp.event.schedule') ?? '-' }}

**Lokasi:** {{ config('whatsapp.event.location') ?? '-' }}
@endif

Pindai QR di bawah ini saat diperlukan:

![QR tiket pendaftaran]({{ $qrDataUrl }})

QR juga terlampir sebagai `qr.png` bila gambar di atas tidak tampil.

Terima kasih,
{{ config('app.name') }}
</x-mail::message>
