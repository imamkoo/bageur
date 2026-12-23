@php
    $program = config('app.name', 'BAGEUR');
    $brand = '#c2410c';
    $tagline = "Gerakan Menulis Al-Qur'an · Bandung";
@endphp
<div class="voucher-print">
    <style>
        .voucher-print { font-family: ui-sans-serif, system-ui, sans-serif; color: #1c1917; }
        .voucher-print .vp-card {
            position: relative; display: flex; gap: 16px; align-items: center; justify-content: space-between;
            border: 2px solid {{ $brand }}; border-radius: 16px; padding: 20px; margin: 0 0 16px;
            background: #fffdf8; page-break-inside: avoid; overflow: hidden;
        }
        .voucher-print .vp-accent { position: absolute; left: 0; top: 0; height: 100%; width: 6px; background: {{ $brand }}; }
        .voucher-print .vp-body { padding-left: 12px; }
        .voucher-print .vp-program { font-size: 10px; font-weight: 900; letter-spacing: .18em; text-transform: uppercase; color: {{ $brand }}; }
        .voucher-print .vp-tagline { font-size: 9px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: rgba(28,25,23,.45); margin-top: 2px; }
        .voucher-print .vp-code { font-family: ui-monospace, monospace; font-size: 30px; font-weight: 900; letter-spacing: .16em; margin-top: 8px; }
        .voucher-print .vp-meta { font-size: 11px; color: rgba(28,25,23,.6); margin-top: 8px; line-height: 1.6; font-weight: 600; }
        .voucher-print .vp-qr-wrap { display: flex; flex-direction: column; align-items: center; gap: 8px; border-left: 2px dashed {{ $brand }}; padding-left: 16px; flex: 0 0 auto; }
        .voucher-print .vp-qr { width: 96px; height: 96px; background: #fff; border-radius: 8px; padding: 4px; }
        .voucher-print .vp-qr svg, .voucher-print .vp-qr img { width: 100%; height: 100%; }
        .voucher-print .vp-qr-label { font-size: 9px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: rgba(28,25,23,.45); }
        .vp-actions { margin: 0 0 14px; }
        .vp-actions button {
            background: {{ $brand }}; color: #fff; border: 0; border-radius: 999px; padding: 10px 18px;
            font-weight: 800; cursor: pointer;
        }
        @media print {
            .vp-actions { display: none; }
            .vp-card { break-inside: avoid; }
        }
    </style>

    <div class="vp-actions">
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    @foreach ($vouchers as $voucher)
        <div class="vp-card">
            <div class="vp-accent"></div>
            <div class="vp-body">
                <div class="vp-program">{{ $program }}</div>
                <div class="vp-tagline">{{ $tagline }}</div>
                <div class="vp-code">{{ $voucher->code }}</div>
                <div class="vp-meta">
                    @if ($voucher->price_category_slug) Edisi: {{ $voucher->price_category_slug }} @else Edisi: Semua edisi @endif<br>
                    @if ($voucher->amount) Nominal: Rp {{ number_format($voucher->amount, 0, ',', '.') }}<br> @endif
                    @if ($voucher->volunteer) Relawan: {{ $voucher->volunteer->name }}<br> @endif
                    @if ($voucher->expired_at) Berlaku s.d. {{ $voucher->expired_at->format('d M Y') }} @endif
                </div>
            </div>
            <div class="vp-qr-wrap">
                <div class="vp-qr" data-qr="{{ $voucher->code }}"></div>
                <div class="vp-qr-label">Scan kode</div>
            </div>
        </div>
    @endforeach

    <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js"></script>
    <script>
        document.querySelectorAll('.vp-qr').forEach(function (el) {
            var code = el.getAttribute('data-qr');
            var qr = qrcode(0, 'M');
            qr.addData(code);
            qr.make();
            el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2 });
        });
    </script>
</div>