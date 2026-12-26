/**
 * Ilustrasi untuk setiap poin panduan menulis mushaf. Gambar dicocokkan
 * dengan kata kunci pada judul poin; bila tidak cocok (mis. admin mengganti
 * judul atau menambah langkah baru) tidak ada gambar yang dipaksakan.
 */
const GUIDE_IMAGES = [
  { keywords: ['suci', 'hadas', 'najis'], src: '/images/panduan/suci-hadas-najis.webp', alt: 'Tangan bersuci di bawah keran air' },
  { keywords: ['pakaian', 'tempat'], src: '/images/panduan/pakaian-tempat.webp', alt: 'Pakaian suci dan tempat menulis yang bersih' },
  { keywords: ['tenang', 'konsentrasi'], src: '/images/panduan/tenangkan-diri.webp', alt: 'Meja menulis yang tenang dan tertata' },
  { keywords: ['pensil', '2b'], src: '/images/panduan/pensil-2b.webp', alt: 'Pensil 2B berwarna hitam' },
  { keywords: ['arah', 'kanan', 'kiri'], src: '/images/panduan/arah-tulisan.webp', alt: 'Pensil menulis huruf Arab dari kanan ke kiri' },
  { keywords: ['pojok', 'panduan'], src: '/images/panduan/quran-pojok.webp', alt: "Al-Qur'an pojok sebagai panduan menulis" },
  { keywords: ['tuntas', 'ayat'], src: '/images/panduan/tuntas-satu-ayat.webp', alt: 'Satu ayat selesai ditulis utuh' },
]

/**
 * @param {string | null | undefined} title
 * @returns {{ src: string, alt: string } | null}
 */
export function writingGuideImage(title) {
  const normalized = String(title ?? '').toLowerCase()

  if (!normalized) {
    return null
  }

  const match = GUIDE_IMAGES.find(({ keywords }) => keywords.some((keyword) => normalized.includes(keyword)))

  return match ? { src: match.src, alt: match.alt } : null
}

/**
 * Gambar kartu panduan: pakai gambar yang di-upload dari admin (`image_url`)
 * bila ada, jika tidak fallback ke ilustrasi bawaan berdasarkan judul poin.
 *
 * @param {{ title?: string | null, image_url?: string | null }} item
 * @returns {{ src: string, alt: string } | null}
 */
export function resolveWritingGuideImage(item) {
  const uploaded = String(item?.image_url ?? '').trim()

  if (uploaded) {
    return { src: uploaded, alt: `Ilustrasi ${item?.title ?? 'panduan menulis mushaf'}` }
  }

  return writingGuideImage(item?.title)
}
