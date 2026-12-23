@php
    $program = config('app.name', 'BAGEUR');
@endphp
<div class="gp-print">
    <style>
        .gp-print { font-family: ui-sans-serif, system-ui, sans-serif; color: #111827; }
        .gp-print table { border-collapse: collapse; width: 100%; font-size: 12px; }
        .gp-print th, .gp-print td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; }
        .gp-print th { background: #f3f4f6; font-weight: 800; }
        .gp-head { font-size: 11px; font-weight: 900; letter-spacing: .14em; color: #059669; margin-bottom: 8px; }
        .gp-actions { margin: 0 0 12px; }
        .gp-actions button { background: #059669; color: #fff; border: 0; border-radius: 999px; padding: 10px 18px; font-weight: 800; cursor: pointer; }
        @media print { .gp-actions { display: none; } }
    </style>

    <div class="gp-actions">
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <div class="gp-head">{{ $program }}</div>

    <table>
        <thead>
            <tr>
                @foreach ($columns as $label)
                    <th>{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($records as $record)
                <tr>
                    @foreach ($columns as $key)
                        <td>{{ data_get($record, $key) }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>