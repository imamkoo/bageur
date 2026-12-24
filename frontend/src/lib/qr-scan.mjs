import { VOUCHER_ALPHABET, VOUCHER_CODE_LENGTH } from './voucher.mjs'

/**
 * Logika scan QR voucher: memuat jsQR dari CDN (tanpa dependency npm),
 * mengubah hasil scan menjadi kode voucher yang valid.
 */
export const QR_SCAN_SCRIPT_ID = 'jsqr-local'
// Disalin ke public/vendor agar tetap jalan di APK tanpa internet/CDN.
export const QR_SCAN_SCRIPT_SRC = '/vendor/jsqr.js'
export const QR_SCAN_SCRIPT_FALLBACK_SRC = 'https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js'

let scanScriptPromise = null

function isVoucherChar(char) {
  return VOUCHER_ALPHABET.includes(char)
}

/**
 * QR voucher berisi kode 6 karakter dari alfabet voucher. Input dinormalisasi
 * dulu (huruf besar, tanpa spasi/pemisah). Bila payload lebih panjang (mis.
 * URL), ambil deret terakhir karakter voucher minimal sepanjang kode.
 */
export function extractVoucherCode(rawText, length = VOUCHER_CODE_LENGTH) {
  const normalized = String(rawText ?? '')
    .toUpperCase()
    .replace(/[\s\-_./:?=&#%]+/g, ' ')
    .trim()

  if (normalized.length === 0) {
    return ''
  }

  if ([...normalized].every((char) => isVoucherChar(char))) {
    return normalized.slice(0, length)
  }

  const runs = normalized
    .split(/\s+/)
    .filter((run) => run.length >= length && [...run].every((char) => isVoucherChar(char)))

  return runs.length > 0 ? runs[runs.length - 1].slice(0, length) : ''
}

/**
 * Decode satu frame kamera (ImageData) menjadi kode voucher lengkap.
 * Mengembalikan string kosong bila QR tidak terbaca atau bukan kode voucher.
 */
export function decodeVoucherFromFrame(jsQR, imageData) {
  const result = jsQR(imageData.data, imageData.width, imageData.height, {
    inversionAttempts: 'attemptBoth',
  })
  const code = extractVoucherCode(result?.data)

  return code.length === VOUCHER_CODE_LENGTH ? code : ''
}

export function loadQrScanScript(
  win = typeof window !== 'undefined' ? window : undefined,
  doc = typeof document !== 'undefined' ? document : undefined,
) {
  if (!win || !doc) {
    return Promise.reject(new Error('Scan QR hanya tersedia di browser atau aplikasi.'))
  }

  if (typeof win.jsQR === 'function') {
    return Promise.resolve(win.jsQR)
  }

  if (scanScriptPromise) {
    return scanScriptPromise
  }

  scanScriptPromise = new Promise((resolve, reject) => {
    const finish = () => {
      if (typeof win.jsQR === 'function') {
        resolve(win.jsQR)
      } else {
        scanScriptPromise = null
        reject(new Error('Pemindai QR belum siap. Periksa koneksi lalu coba lagi.'))
      }
    }
    const fail = () => {
      scanScriptPromise = null
      reject(new Error('Pemindai QR gagal dimuat. Periksa koneksi lalu coba lagi.'))
    }
    const existing = doc.getElementById(QR_SCAN_SCRIPT_ID)

    if (existing) {
      existing.addEventListener('load', finish)
      existing.addEventListener('error', fail)
      if (typeof win.jsQR === 'function') {
        finish()
      }
      return
    }

    const loadFallback = () => {
      const fallback = doc.createElement('script')
      fallback.id = QR_SCAN_SCRIPT_ID
      fallback.src = QR_SCAN_SCRIPT_FALLBACK_SRC
      fallback.addEventListener('load', finish)
      fallback.addEventListener('error', fail)
      doc.body.appendChild(fallback)
    }

    const script = doc.createElement('script')
    script.id = QR_SCAN_SCRIPT_ID
    script.src = QR_SCAN_SCRIPT_SRC
    script.addEventListener('load', finish)
    script.addEventListener('error', () => {
      script.remove()
      loadFallback()
    })
    doc.body.appendChild(script)
  })

  return scanScriptPromise
}
