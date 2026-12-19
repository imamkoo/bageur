import type { SVGAttributes } from 'react';

/**
 * Monogram BAGEUR — huruf "B" dari dua pita hangat (oranye–emas Bandung)
 * dengan detail halaman buka/senyum di counter bawah (Sunda: "bageur" = baik).
 * Path master: brand/bageur-monogram.svg.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 40 42" xmlns="http://www.w3.org/2000/svg">
            <defs>
                <linearGradient id="bageur-warm" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0" stopColor="#F59E0B" />
                    <stop offset="1" stopColor="#EA580C" />
                </linearGradient>
            </defs>
            <path fill="url(#bageur-warm)" d="M8 3h5.5v36H8z" />
            <path
                fill="url(#bageur-warm)"
                d="M13.5 3h11c6.2 0 10.5 3.6 10.5 9.2 0 3.4-1.6 6-4.3 7.4 2.1 1.5 3.3 3.9 3.3 6.9 0 6.4-4.4 10.5-11.3 10.5H13.5v-5.6h10.6c3.9 0 6.1-1.9 6.1-5.1 0-3.3-2.2-5.2-6.1-5.2H13.5v-5.6h10.1c3.5 0 5.5-1.6 5.5-4.3 0-2.7-2-4.2-5.5-4.2H13.5V3z"
            />
            <path
                fill="#7C2D12"
                d="M17 24.5c2.4-1.7 5.4-2.6 8.4-2.6 2.2 0 4.2.5 5.6 1.4v4.6c-1.5-1-3.4-1.5-5.6-1.5-3 0-6 .8-8.4 2.6v-4.5z"
            />
            <path
                fill="#FDE68A"
                opacity="0.85"
                d="M18 26.4c2.1-1.3 4.7-2 7.3-2 1.7 0 3.2.3 4.4.9v1.6c-1.3-.6-2.8-.9-4.4-.9-2.6 0-5.2.6-7.3 1.9v-1.5z"
            />
        </svg>
    );
}
