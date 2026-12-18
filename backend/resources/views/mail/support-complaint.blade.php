<x-mail::message>
# Pengaduan Baru

**Kategori:** {{ strtoupper($complaint->category) }}
**Nama:** {{ $complaint->name }}
**Email:** {{ $complaint->email }}
**Kode Pendaftaran:** {{ $complaint->registration_code ?? '—' }}

**Pesan:**

{{ $complaint->message }}

---

Dikirim otomatis dari form bantuan {{ config('app.name') }}.
</x-mail::message>
