/**
 * Video bawaan section "Teknik penulisan": dikirim bersama aplikasi sehingga
 * section tetap punya tayangan walau admin belum mengunggah video apa pun.
 */
export const DEFAULT_WRITING_TECHNIQUE_VIDEO = '/videos/teknik-penulisan.mp4'

/**
 * Ilustrasi bawaan section "Teknik penulisan": urutan menulis dimulai dari
 * tubuh huruf lalu titik terakhir kharakat.
 */
export const DEFAULT_WRITING_TECHNIQUE_IMAGE = '/images/panduan/teknik-penulisan.svg'

/**
 * Gambar section teknik penulisan: unggahan admin bila ada, jika tidak
 * ilustrasi bawaan.
 *
 * @param {{ image_url?: string | null } | null | undefined} item
 * @returns {string}
 */
export function resolveWritingTechniqueImage(item) {
  const uploaded = String(item?.image_url ?? '').trim()

  return uploaded || DEFAULT_WRITING_TECHNIQUE_IMAGE
}

/**
 * Sumber video section teknik penulisan: unggahan admin menang, lalu tautan
 * YouTube (video bawaan disembunyikan), dan terakhir video bawaan.
 *
 * @param {{ url?: string | null, video_url?: string | null } | null | undefined} item
 * @returns {string | null}
 */
export function resolveWritingTechniqueVideo(item) {
  const uploaded = String(item?.video_url ?? '').trim()

  if (uploaded) {
    return uploaded
  }

  if (String(item?.url ?? '').trim()) {
    return null
  }

  return DEFAULT_WRITING_TECHNIQUE_VIDEO
}
