/**
 * Video bawaan section "Teknik penulisan": dikirim bersama aplikasi sehingga
 * section tetap punya tayangan walau admin belum mengunggah video apa pun.
 */
export const DEFAULT_WRITING_TECHNIQUE_VIDEO = '/videos/teknik-penulisan.mp4'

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
