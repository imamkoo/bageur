export const OTP_RESEND_COOLDOWN_SECONDS = 60
export const OTP_CODE_LENGTH = 6

/** Ambil hanya angka dari input kode OTP, maksimal 6 digit. */
export function normalizeOtpCode(value) {
  return String(value ?? '')
    .replace(/\D+/g, '')
    .slice(0, OTP_CODE_LENGTH)
}

export function isCompleteOtp(code) {
  return /^\d{6}$/.test(String(code ?? ''))
}

/** Sisa detik sebelum tombol kirim ulang kode OTP aktif kembali. */
export function resendCooldownRemaining(sentAt, now = Date.now(), cooldownSeconds = OTP_RESEND_COOLDOWN_SECONDS) {
  if (!sentAt) return 0

  const elapsed = Math.floor((now - sentAt) / 1000)

  return Math.max(0, cooldownSeconds - elapsed)
}
