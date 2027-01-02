<!DOCTYPE html>
<html lang="id" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>Tiket Pendaftaran {{ $registration->registration_code }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f5f3ef;color:#1c1917;font-family:Arial,Helvetica,sans-serif;-webkit-text-size-adjust:100%;">
    <div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">
        Tiket pendaftaran {{ $registration->name }} — kode {{ $registration->registration_code }}
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f5f3ef;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background-color:#ffffff;border:1px solid #e7e5e4;border-radius:16px;overflow:hidden;">
                    <tr>
                        <td style="background-color:{{ $brand['color'] }};padding:24px 28px;">
                            <div style="font-size:22px;line-height:1.2;font-weight:800;letter-spacing:1.5px;color:#ffffff;">{{ $brand['name'] }}</div>
                            <div style="margin-top:5px;font-size:12px;line-height:1.4;color:#ffffff;opacity:.9;">{{ $brand['tagline'] }}</div>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:30px 28px 0 28px;">
                            <div style="display:inline-block;background-color:{{ $brand['color_soft'] }};color:{{ $brand['color_dark'] }};font-size:11px;line-height:1.2;font-weight:700;letter-spacing:.7px;padding:6px 11px;border-radius:999px;text-transform:uppercase;">
                                Tiket Pendaftaran
                            </div>
                            <h1 style="margin:16px 0 10px;font-size:24px;line-height:1.3;font-weight:800;color:#1c1917;">
                                Pendaftaran Anda berhasil
                            </h1>
                            <p style="margin:0;font-size:15px;line-height:1.65;color:#44403c;">
                                Halo <strong style="color:#1c1917;">{{ $registration->name }}</strong>, terima kasih telah mendaftar. Simpan email ini sebagai bukti pendaftaran Anda.
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:22px 28px 0 28px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:{{ $brand['color_soft'] }};border:1px solid #f5e7d3;border-radius:12px;">
                                <tr>
                                    <td style="padding:16px 18px;">
                                        <div style="font-size:11px;line-height:1.3;font-weight:700;letter-spacing:.8px;color:#78716c;text-transform:uppercase;">
                                            Kode Pendaftaran
                                        </div>
                                        <div style="margin-top:8px;font-family:'Courier New',Courier,monospace;font-size:18px;line-height:1.45;font-weight:700;color:#1c1917;word-break:break-all;">
                                            {{ $registration->registration_code }}
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:22px 28px 0 28px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #f0eeeb;">
                                <tr>
                                    <td style="width:118px;padding:12px 0 6px;font-size:13px;line-height:1.5;color:#78716c;">Nama</td>
                                    <td style="padding:12px 0 6px;font-size:14px;line-height:1.5;font-weight:600;color:#1c1917;">{{ $registration->name }}</td>
                                </tr>
                                <tr>
                                    <td style="width:118px;padding:6px 0;font-size:13px;line-height:1.5;color:#78716c;">Jenjang</td>
                                    <td style="padding:6px 0;font-size:14px;line-height:1.5;font-weight:600;color:#1c1917;">{{ \App\Support\EducationLevel::label($registration->education_level) }}</td>
                                </tr>
                                <tr>
                                    <td style="width:118px;padding:6px 0;font-size:13px;line-height:1.5;color:#78716c;">Edisi</td>
                                    <td style="padding:6px 0;font-size:14px;line-height:1.5;font-weight:600;color:#1c1917;">{{ strtoupper((string) $registration->edition) }}</td>
                                </tr>
                                @if (filled(config('whatsapp.event.schedule')))
                                    <tr>
                                        <td style="width:118px;padding:6px 0;font-size:13px;line-height:1.5;color:#78716c;">Jadwal</td>
                                        <td style="padding:6px 0;font-size:14px;line-height:1.5;font-weight:600;color:#1c1917;">{{ config('whatsapp.event.schedule') }}</td>
                                    </tr>
                                @endif
                                @if (filled(config('whatsapp.event.location')))
                                    <tr>
                                        <td style="width:118px;padding:6px 0 12px;font-size:13px;line-height:1.5;color:#78716c;">Lokasi</td>
                                        <td style="padding:6px 0 12px;font-size:14px;line-height:1.5;font-weight:600;color:#1c1917;">{{ config('whatsapp.event.location') }}</td>
                                    </tr>
                                @endif
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="padding:24px 28px 0 28px;">
                            <div style="font-size:14px;line-height:1.4;font-weight:700;color:#1c1917;">QR Tiket Pendaftaran</div>
                            <div style="margin-top:4px;font-size:13px;line-height:1.5;color:#78716c;">Tunjukkan QR ini saat diperlukan.</div>
                            <img src="cid:{{ $qrCid }}" width="220" height="220" alt="QR tiket pendaftaran {{ $registration->registration_code }}" style="display:block;width:220px;height:220px;margin:14px auto 0;padding:10px;background-color:#ffffff;border:1px solid #e7e5e4;border-radius:12px;">
                            <div style="margin-top:10px;font-size:12px;line-height:1.5;color:#78716c;">
                                QR juga terlampir sebagai <strong>qr.png</strong>.
                            </div>
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="padding:24px 28px 0 28px;">
                            <a href="{{ $detailsUrl }}" style="display:inline-block;background-color:{{ $brand['color'] }};color:#ffffff;text-decoration:none;font-size:15px;line-height:1.2;font-weight:700;padding:14px 24px;border-radius:999px;">
                                Lihat Detail Pendaftaran
                            </a>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:26px 28px 28px 28px;">
                            <p style="margin:0;font-size:13px;line-height:1.65;color:#78716c;">
                                Butuh bantuan? Balas email ini atau hubungi
                                <a href="mailto:{{ $brand['support_email'] }}" style="color:{{ $brand['color_dark'] }};text-decoration:underline;">{{ $brand['support_email'] }}</a>.
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="padding:18px 28px;background-color:#fafaf9;border-top:1px solid #e7e5e4;">
                            <div style="font-size:12px;line-height:1.65;color:#78716c;">
                                Email otomatis dari {{ $brand['name'] }} · {{ $brand['tagline'] }}<br>
                                © {{ date('Y') }} {{ $brand['name'] }}. Hak cipta dilindungi.
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
