import type { SVGAttributes } from 'react';

/**
 * Seal BAGEUR — satu lingkaran dengan siluet Gedung Sate (ikon Kota Bandung).
 * Versi ringkas dari badge, dipakai pada ukuran kecil (header, kartu auth).
 * Path master: brand/bageur-seal.svg.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 1024 1024" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <defs>
                <linearGradient id="bageur-seal-ring" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0" stopColor="#F59E0B" />
                    <stop offset="1" stopColor="#EA580C" />
                </linearGradient>
            </defs>
            <circle cx="512" cy="512" r="500" fill="#FFF8EF" />
            <circle cx="512" cy="512" r="492" fill="none" stroke="url(#bageur-seal-ring)" strokeWidth="36" />
            <circle cx="512" cy="512" r="458" fill="none" stroke="#FDE68A" strokeWidth="6" opacity="0.9" />
            <g transform="translate(512,512) scale(0.82) translate(-512,-340)">
                <g fill="#7C2D12">
                    <rect x="284" y="544" width="456" height="30" rx="14" />
                    <rect x="306" y="474" width="412" height="74" rx="8" />
                    <path d="M296 474 L366 412 H436 V474 Z" />
                    <path d="M728 474 L658 412 H588 V474 Z" />
                    <rect x="318" y="452" width="104" height="26" rx="6" />
                    <rect x="602" y="452" width="104" height="26" rx="6" />
                    <rect x="458" y="356" width="108" height="122" rx="6" />
                    <rect x="436" y="334" width="152" height="28" rx="7" />
                    <rect x="452" y="310" width="120" height="28" rx="6" />
                    <path d="M512 244 L420 314 H604 Z" />
                    <path d="M512 176 L458 246 H566 Z" />
                    <rect x="408" y="304" width="208" height="16" rx="8" />
                    <rect x="507" y="118" width="10" height="62" rx="5" />
                    <circle cx="512" cy="150" r="11" />
                    <circle cx="512" cy="126" r="8" />
                    <circle cx="512" cy="106" r="6" />
                    <g fill="#FFF8EF">
                        <rect x="330" y="492" width="18" height="34" rx="9" />
                        <rect x="360" y="492" width="18" height="34" rx="9" />
                        <rect x="390" y="492" width="18" height="34" rx="9" />
                        <rect x="616" y="492" width="18" height="34" rx="9" />
                        <rect x="646" y="492" width="18" height="34" rx="9" />
                        <rect x="676" y="492" width="18" height="34" rx="9" />
                        <path d="M494 474 h36 v50 a18 18 0 0 1 -36 0 Z" />
                        <rect x="482" y="376" width="14" height="30" rx="7" />
                        <rect x="510" y="376" width="14" height="30" rx="7" />
                        <rect x="538" y="376" width="14" height="30" rx="7" />
                    </g>
                </g>
            </g>
        </svg>
    );
}
