@php
    $preview = \App\Support\WritingGuideImages::current($get('title'), $get('image'));
@endphp

<div style="display: flex; flex-direction: column; gap: 0.4rem;">
    <span style="font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; opacity: 0.6;">
        Gambar saat ini
    </span>

    @if ($preview)
        <img
            src="{{ $preview['url'] }}"
            alt="{{ $preview['alt'] }}"
            style="width: 100%; max-width: 22rem; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 0.75rem; border: 1px solid rgba(0, 0, 0, 0.12); background: #f7f3ea;"
        />
        <span style="font-size: 0.75rem; opacity: 0.7;">
            {{ $preview['source'] === 'upload'
                ? 'Dari unggahan Anda — menggantikan gambar bawaan.'
                : 'Gambar bawaan (belum diganti). Unggah gambar di bawah untuk menggantinya.' }}
        </span>
    @else
        <span style="font-size: 0.75rem; opacity: 0.7;">
            Belum ada gambar bawaan untuk judul ini. Unggah gambar bila perlu.
        </span>
    @endif
</div>
