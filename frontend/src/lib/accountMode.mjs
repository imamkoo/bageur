// Pemetaan tunggal antara rute dan "mode akun" (Peserta atau Mitra), dipakai
// navbar, shell Mitra, dan halaman akun agar penanda mode selalu konsisten.

export const ACCOUNT_MODES = ['peserta', 'mitra']

/**
 * Posisi mode di dalam ACCOUNT_MODES, dipakai untuk menggeser thumb pemilih mode.
 *
 * @param {string} mode
 * @returns {number}
 */
export function accountModeIndex(mode) {
  const index = ACCOUNT_MODES.indexOf(mode)

  return index === -1 ? 0 : index
}

/**
 * Mode akun berdasarkan path. Semua rute di bawah /mitra dianggap mode Mitra.
 *
 * @param {string} pathname
 * @returns {'peserta' | 'mitra'}
 */
export function accountModeFromPath(pathname) {
  const path = typeof pathname === 'string' ? pathname : ''

  return path === '/mitra' || path.startsWith('/mitra/') ? 'mitra' : 'peserta'
}

/**
 * Rute tujuan saat sebuah mode dipilih.
 *
 * @param {'peserta' | 'mitra'} mode
 * @returns {string}
 */
export function accountModeTarget(mode) {
  return mode === 'mitra' ? '/mitra' : '/akun'
}

/**
 * Label panjang untuk penanda mode di halaman.
 *
 * @param {'peserta' | 'mitra'} mode
 * @returns {string}
 */
export function accountModeLabel(mode) {
  return mode === 'mitra' ? 'Mode Mitra' : 'Mode Peserta'
}

/**
 * Keterangan singkat di bawah label mode.
 *
 * @param {'peserta' | 'mitra'} mode
 * @returns {string}
 */
export function accountModeDescription(mode) {
  return mode === 'mitra'
    ? 'Area akun Mitra: voucher, peserta, dan pesanan.'
    : 'Akun pendaftaran peserta.'
}
