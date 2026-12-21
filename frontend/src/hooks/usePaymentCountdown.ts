import { useEffect, useState } from 'react'
import { countdownTone, formatCountdown, remainingMs, type CountdownTone } from '../lib/paymentCountdown.mjs'

export type PaymentCountdown = {
  /** Sisa waktu terformat ("42:15"); null bila tenggat tidak tersedia. */
  label: string | null
  tone: CountdownTone
  expired: boolean
}

/** Hitung mundur per detik menuju tenggat pembayaran. */
export function usePaymentCountdown(expiresAt?: string | null): PaymentCountdown {
  const [now, setNow] = useState(() => Date.now())

  useEffect(() => {
    if (! expiresAt) {
      return
    }

    const id = window.setInterval(() => setNow(Date.now()), 1000)

    return () => window.clearInterval(id)
  }, [expiresAt])

  const ms = remainingMs(expiresAt, now)

  return {
    label: ms === null ? null : formatCountdown(ms),
    tone: countdownTone(ms),
    expired: ms !== null && ms <= 0,
  }
}
