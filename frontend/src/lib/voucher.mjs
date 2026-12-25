/**
 * Kode voucher: huruf besar tanpa I, L, O dan angka tanpa 0, 1 supaya
 * Mitra tidak salah ketik saat membaca dari kertas di jaringan buruk.
 */
export const VOUCHER_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'

export const VOUCHER_CODE_LENGTH = 6

export function normalizeVoucherCode(input) {
  return String(input ?? '')
    .toUpperCase()
    .split('')
    .filter((char) => VOUCHER_ALPHABET.includes(char))
    .join('')
    .slice(0, VOUCHER_CODE_LENGTH)
}

/**
 * Label status voucher untuk tampilan. Status `terbit` (voucher diserahkan
 * ke Mitra) dan `tersedia` sama-sama ditampilkan "Tersedia" agar teks
 * konsisten di seluruh aplikasi.
 */
export function voucherStatusLabel(status) {
  switch (status) {
    case 'tersedia':
    case 'terbit':
      return 'Tersedia'
    case 'terpakai':
      return 'Terpakai'
    case 'batal':
      return 'Batal'
    default:
      return status ? String(status) : '-'
  }
}
