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

/**
 * Pecah kode panjang di tanda hubung agar muat di gambar tiket tanpa
 * mengecilkan huruf terlalu kecil. Segmen yang sangat panjang tetap dipotong.
 */
export function splitRegistrationCode(code, maxLineLength = 28) {
  const normalized = String(code ?? '').trim()

  if (normalized === '') {
    return []
  }

  const segments = normalized.split('-').filter(Boolean)
  const lines = []
  let current = ''

  for (const segment of segments) {
    const candidate = current === '' ? segment : `${current}-${segment}`

    if (current !== '' && candidate.length > maxLineLength) {
      lines.push(current)
      current = segment
    } else {
      current = candidate
    }
  }

  if (current !== '') {
    lines.push(current)
  }

  return lines.flatMap((line) => {
    if (line.length <= maxLineLength) {
      return [line]
    }

    const chunks = []

    for (let index = 0; index < line.length; index += maxLineLength) {
      chunks.push(line.slice(index, index + maxLineLength))
    }

    return chunks
  })
}

export function ticketDownloadFilename(code) {
  const cleanCode = String(code ?? '')
    .trim()
    .replace(/[^A-Za-z0-9_-]+/g, '-')
    .replace(/^-+|-+$/g, '')

  return `tiket-${cleanCode || 'pendaftaran'}.png`
}
