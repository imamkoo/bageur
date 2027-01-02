/**
 * Tiket pendaftaran dapat diambil langsung dari /akun tanpa menunggu email.
 * QR memakai endpoint publik backend yang sama dengan gambar di email.
 */
export function registrationQrUrl(apiBaseUrl, code) {
  const base = String(apiBaseUrl ?? '').replace(/\/$/, '')
  const cleanCode = String(code ?? '').trim()

  return `${base}/registrations/${encodeURIComponent(cleanCode)}/qr.png`
}

export function canTakeRegistrationTicket(status, code) {
  return status === 'success' && typeof code === 'string' && code.trim() !== ''
}
