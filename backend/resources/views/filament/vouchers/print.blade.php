@php
    $program = config('app.name', 'BAGEUR');
@endphp
<div class="voucher-print">
    <style>
        .voucher-print { font-family: ui-sans-serif, system-ui, sans-serif; color: #111827; }
        .voucher-print .vp-card {
            border: 2px solid #111827; border-radius: 14px; padding: 18px; margin: 0 0 16px;
            page-break-inside: avoid; display: flex; gap: 16px; align-items: center; justify-content: space-between;
        }
        .voucher-print .vp-code { font-family: ui-monospace, monospace; font-size: 26px; font-weight: 900; letter-spacing: .18em; }
        .voucher-print .vp-meta { font-size: 12px; color: #374151; margin-top: 6px; line-height: 1.5; }
        .voucher-print .vp-qr { width: 96px; height: 96px; flex: 0 0 auto; }
        .voucher-print .vp-qr svg, .voucher-print .vp-qr img { width: 100%; height: 100%; }
        .vp-actions { margin: 0 0 14px; }
        .vp-actions button {
            background: #059669; color: #fff; border: 0; border-radius: 999px; padding: 10px 18px;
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
            <div>
                <div style="font-size:11px;font-weight:900;letter-spacing:.14em;color:#059669;">{{ $program }}</div>
                <div class="vp-code">{{ $voucher->code }}</div>
                <div class="vp-meta">
                    @if ($voucher->price_category_slug) Edisi: {{ $voucher->price_category_slug }} @else Edisi: Semua edisi @endif<br>
                    @if ($voucher->amount) Nominal: Rp {{ number_format($voucher->amount, 0, ',', '.') }}<br> @endif
                    @if ($voucher->volunteer) Relawan: {{ $voucher->volunteer->name }}<br> @endif
                    @if ($voucher->expired_at) Berlaku s.d. {{ $voucher->expired_at->format('d M Y') }} @endif
                </div>
            </div>
            <div class="vp-qr" data-qr="{{ $voucher->code }}"></div>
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