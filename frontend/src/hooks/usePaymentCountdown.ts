import { useEffect, useState } from 'react'
import { countdownTone, formatCountdown, remainingMs, resolveDeadline, type CountdownTone } from '../lib/paymentCountdown.mjs'

export type PaymentCountdown = {
  /** Sisa waktu terformat ("42:15"); null bila tenggat tidak tersedia. */
  label: string | null
  tone: CountdownTone
  expired: boolean
}

/**
 * Hitung mundur per detik menuju tenggat pembayaran.
 * `expiresAt` menang; bila kosong dipakai `createdAt` + jendela bayar 60 menit.
 */
export function usePaymentCountdown(expiresAt?: string | null, createdAt?: string | null): PaymentCountdown {
  const [now, setNow] = useState(() => Date.now())
  const deadline = resolveDeadline(expiresAt, createdAt)

  useEffect(() => {
    if (! deadline) {
      return
    }

    const id = window.setInterval(() => setNow(Date.now()), 1000)

    return () => window.clearInterval(id)
  }, [deadline])

  const ms = remainingMs(deadline, now)

  return {
    label: ms === null ? null : formatCountdown(ms),
    tone: countdownTone(ms),
    expired: ms !== null && ms <= 0,
  }
}
