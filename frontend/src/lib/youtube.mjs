const YOUTUBE_ID_PATTERN = /^[A-Za-z0-9_-]{11}$/

/**
 * Ambil ID video YouTube dari berbagai bentuk tautan (watch, youtu.be,
 * shorts, live, embed). Mengembalikan null bila tautan bukan YouTube atau
 * ID-nya tidak valid.
 *
 * @param {string | null | undefined} url
 * @returns {string | null}
 */
export function youtubeVideoId(url) {
  if (!url) {
    return null
  }

  let parsed

  try {
    parsed = new URL(url)
  } catch {
    return null
  }

  const host = parsed.hostname.replace(/^(www|m)\./, '')

  if (host === 'youtu.be') {
    const id = parsed.pathname.split('/').filter(Boolean)[0]

    return id && YOUTUBE_ID_PATTERN.test(id) ? id : null
  }

  if (host !== 'youtube.com' && host !== 'youtube-nocookie.com') {
    return null
  }

  const fromQuery = parsed.searchParams.get('v')

  if (fromQuery && YOUTUBE_ID_PATTERN.test(fromQuery)) {
    return fromQuery
  }

  const segments = parsed.pathname.split('/').filter(Boolean)

  if (segments.length >= 2 && ['embed', 'shorts', 'live', 'v'].includes(segments[0])) {
    return YOUTUBE_ID_PATTERN.test(segments[1]) ? segments[1] : null
  }

  return null
}

/**
 * URL embed yang hanya dimuat setelah pengguna menekan tombol putar.
 *
 * @param {string | null | undefined} url
 * @returns {string | null}
 */
export function youtubeEmbedUrl(url) {
  const id = youtubeVideoId(url)

  return id ? `https://www.youtube-nocookie.com/embed/${id}?autoplay=1&rel=0` : null
}

/**
 * @param {string | null | undefined} url
 * @returns {string | null}
 */
export function youtubeThumbnailUrl(url) {
  const id = youtubeVideoId(url)

  return id ? `https://i.ytimg.com/vi/${id}/hqdefault.jpg` : null
}
