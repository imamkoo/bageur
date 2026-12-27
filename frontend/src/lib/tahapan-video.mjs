/**
 * Media query layar sempit (HP). Video tahapan versi HP adalah berkas portrait
 * yang diputar di layar sempit; layar lebar memakai versi Browser (landscape).
 */
export const TAHAPAN_VIDEO_Hp = '(max-width: 639px)'

const DEFAULT_PREFIXES = {
  pendaftaran: '/videos/tahapan-pendaftaran',
  'jadi-mitra': '/videos/tahapan-jadi-mitra',
  'kelola-voucher': '/videos/tahapan-kelola-voucher',
}

/**
 * Video bawaan untuk satu tahapan, dikirim bersama aplikasi.
 *
 * @param {'pendaftaran' | 'jadi-mitra' | 'kelola-voucher'} slug
 * @param {boolean} isPhone
 * @returns {string}
 */
export function defaultTahapanVideo(slug, isPhone) {
  const prefix = DEFAULT_PREFIXES[slug] ?? `/videos/tahapan-${slug}`

  return `${prefix}-${isPhone ? 'hp' : 'browser'}.mp4`
}

/**
 * Sumber video satu tahapan: unggahan admin untuk ukuran layar saat ini bila
 * ada, jika tidak video bawaan. Versi Browser dan HP diunggah terpisah.
 *
 * @param {{ video_browser_url?: string | null, video_hp_url?: string | null } | null | undefined} item
 * @param {'pendaftaran' | 'jadi-mitra' | 'kelola-voucher'} slug
 * @param {boolean} isPhone
 * @returns {string}
 */
export function resolveTahapanVideo(item, slug, isPhone) {
  const uploaded = String((isPhone ? item?.video_hp_url : item?.video_browser_url) ?? '').trim()

  return uploaded || defaultTahapanVideo(slug, isPhone)
}
