@php
    $program = config('app.name', 'BAGEUR');
    $brand = '#c2410c';
    $tagline = "Gerakan Menulis Al-Qur'an · Bandung";
@endphp
<div class="voucher-print">
    <style>
        .voucher-print { font-family: ui-sans-serif, system-ui, sans-serif; color: #1c1917; }
        .voucher-print .vp-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 2mm;
        }
        .voucher-print .vp-card {
            position: relative; display: flex; flex-direction: column; justify-content: space-between;
            border: 0.4mm solid {{ $brand }}; border-radius: 2.5mm; padding: 2.2mm; min-width: 0;
            background: #fffdf8; page-break-inside: avoid; break-inside: avoid; overflow: hidden;
            height: 53mm; box-sizing: border-box;
        }
        .voucher-print .vp-accent { position: absolute; left: 0; top: 0; height: 100%; width: 1mm; background: {{ $brand }}; }
        .voucher-print .vp-body { padding-left: 1.5mm; min-width: 0; }
        .voucher-print .vp-program { font-size: 5.5pt; font-weight: 900; letter-spacing: .14em; text-transform: uppercase; color: {{ $brand }}; line-height: 1.1; }
        .voucher-print .vp-tagline { font-size: 4.2pt; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: rgba(28,25,23,.45); margin-top: 1px; }
        .voucher-print .vp-code { font-family: ui-monospace, monospace; font-size: 14pt; font-weight: 900; letter-spacing: .12em; margin-top: 1.5mm; line-height: 1.1; }
        .voucher-print .vp-bottom { display: flex; align-items: flex-end; justify-content: space-between; gap: 1.5mm; margin-top: 1.5mm; }
        .voucher-print .vp-meta { font-size: 5.2pt; color: rgba(28,25,23,.65); line-height: 1.3; font-weight: 600; min-width: 0; }
        .voucher-print .vp-qr-wrap { display: flex; flex-direction: column; align-items: center; gap: 0.5mm; flex: 0 0 auto; }
        .voucher-print .vp-qr { width: 24mm; height: 24mm; background: #fff; border-radius: 1mm; padding: 0.5mm; box-sizing: border-box; }
        .voucher-print .vp-qr svg, .voucher-print .vp-qr img { width: 100%; height: 100%; }
        .voucher-print .vp-qr-label { font-size: 4.2pt; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: rgba(28,25,23,.45); }
        .voucher-print .vp-actions { margin: 0 0 14px; }
        .voucher-print .vp-actions button {
            background: {{ $brand }}; color: #fff; border: 0; border-radius: 999px; padding: 10px 18px;
            font-weight: 800; cursor: pointer;
        }
        @page { size: A4 portrait; margin: 6mm; }
        @media print {
            html, body { background: #fff !important; }
            .voucher-print .vp-actions { display: none; }
            .voucher-print .vp-card { break-inside: avoid; page-break-inside: avoid; }
        }
    </style>

    <div class="vp-actions">
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <div class="vp-grid">
        @foreach ($vouchers as $voucher)
            <div class="vp-card">
                <div class="vp-accent"></div>
                <div class="vp-body">
                    <div class="vp-program">{{ $program }}</div>
                    <div class="vp-tagline">{{ $tagline }}</div>
                    <div class="vp-code">{{ $voucher->code }}</div>
                </div>
                <div class="vp-bottom">
                    <div class="vp-meta">
                        @if ($voucher->price_category_slug) {{ $voucher->price_category_slug }}<br> @endif
                        @if ($voucher->amount) Rp {{ number_format($voucher->amount, 0, ',', '.') }}<br> @endif
                        @if ($voucher->mitra) {{ $voucher->mitra->name }}<br> @endif
                        @if ($voucher->expired_at) s.d. {{ $voucher->expired_at->format('d M Y') }} @endif
                    </div>
                    <div class="vp-qr-wrap">
                        <div class="vp-qr" data-qr="{{ $voucher->code }}"></div>
                        <div class="vp-qr-label">Scan</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js"></script>
    <script>
        document.querySelectorAll('.vp-qr').forEach(function (el) {
            var code = el.getAttribute('data-qr');
            var qr = qrcode(0, 'M');
            qr.addData(code);
            qr.make();
            el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 16 });
        });
    </script>
</div>
