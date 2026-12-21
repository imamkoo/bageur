import { Link } from 'react-router-dom'
import type { CountdownTone } from '../lib/paymentCountdown.mjs'

type PaymentDeadlineProps = {
  label?: string | null
  tone: CountdownTone
}

const toneClass: Record<Exclude<CountdownTone, 'none' | 'expired'>, string> = {
  normal: 'border-white/18 bg-white/12 text-white',
  urgent: 'border-amber-300/50 bg-amber-400/20 text-amber-50',
}

/** Pill sisa waktu bayar di panel pembayaran; berubah amber pada 5 menit terakhir. */
export function PaymentDeadline({ label, tone }: PaymentDeadlineProps) {
  if (! label || tone === 'none' || tone === 'expired') {
    return null
  }

  return (
    <div
      className={`mb-3 flex items-center justify-between gap-3 rounded-[18px] border px-4 py-3 backdrop-blur-sm ${toneClass[tone]}`}
      role="timer"
      aria-live="off"
    >
      <span className="text-[11px] font-black uppercase tracking-[0.14em] opacity-80">
        {tone === 'urgent' ? 'Segera berakhir' : 'Sisa waktu bayar'}
      </span>
      <span className="text-lg font-black leading-none tabular-nums">{label}</span>
    </div>
  )
}

/** Pengganti tombol bayar saat tenggat 60 menit sudah lewat. */
export function ExpiredPaymentActions() {
  return (
    <div className="rounded-[22px] border border-white/20 bg-black/20 p-4">
      <p className="text-xs font-black uppercase tracking-[0.14em] text-white/75">Waktu bayar habis</p>
      <p className="mt-2 text-sm font-semibold leading-6 text-white/80">
        Batas 60 menit sudah lewat sehingga kursi pendaftaran ini dilepas. Daftar ulang untuk mendapat kursi baru, atau hubungi bantuan bila Anda sudah terlanjur membayar.
      </p>
      <Link
        to="/booking"
        className="mt-4 block rounded-full bg-white px-5 py-3.5 text-center font-black text-[#292524] transition hover:bg-[#fff7ed]"
      >
        Daftar Ulang
      </Link>
      <Link
        to="/support"
        className="mt-2 block rounded-full border border-white/30 px-5 py-3.5 text-center font-black !text-white transition hover:bg-white/10"
      >
        Hubungi Bantuan
      </Link>
    </div>
  )
}
