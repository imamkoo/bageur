// `kampung` dipertahankan di tipe ini hanya untuk menampilkan batch historis
// (data lama/administrasi). Paket publik BAGEUR kini Reguler dan VIP saja.
export type Edition = 'kampung' | 'reguler' | 'vip' | 'uji_coba'

const regulerBenefits = [
  'Surat Yasin Follow the Line',
  'Satu lembar Al-Qur’an FTL (A4 hitam-putih) yang akan ditulis berjamaah, satu orang satu halaman berbeda',
  'Pensil, penghapus, dan rautan',
  'Piagam Penghargaan dari Pemerintah Daerah',
]

const vipBenefits = [
  'Surat Yasin Follow the Line',
  'Amplop berisi satu lembar Al-Qur’an FTL (A4 hitam-putih) yang akan ditulis berjamaah, satu orang satu halaman berbeda',
  'Pensil, penghapus, dan rautan',
  'Piagam Penghargaan dari Pemerintah Daerah',
  'Papan jalan (clipboard)',
]

export const editionBenefits: Record<Edition, string[]> = {
  kampung: [
    'Satu halaman Al-Qur’an yang akan ditulis (A3 berwarna)',
    'Pensil, penghapus, dan rautan',
    'Cover Al-Qur’an + finishing',
  ],
  reguler: regulerBenefits,
  vip: vipBenefits,
  uji_coba: regulerBenefits,
}

export type VipInvitation = {
  kicker: string
  title: string
  description: string
  notes: string[]
}

export const vipInvitation: VipInvitation = {
  kicker: 'Paket VIP',
  title: 'VIP',
  description:
    'Jalur khusus untuk Masjid, Komunitas, dan Umum. Kuota mengikuti ketersediaan; detail lokasi dan tamu kehormatan diumumkan setelah dikonfirmasi panitia.',
  notes: [
    'Kategori Masjid, Komunitas, atau Umum',
    'Perlengkapan menulis lengkap',
    'Kuota terbatas',
  ],
}

export function getVipInvitation() {
  return vipInvitation
}

export const editionLabels: Record<Edition, string> = {
  kampung: 'Mushaf Kampung',
  reguler: 'Reguler',
  vip: 'VIP',
  uji_coba: 'Mushaf Uji Coba',
}

export const editionDescriptions: Record<Edition, string> = {
  kampung: '',
  reguler: 'Untuk peserta umum dengan alur pendaftaran standar.',
  vip: 'Untuk peserta prioritas dengan fasilitas akses khusus.',
  uji_coba: 'Kategori uji coba terbatas. Batch tersendiri dan memerlukan PIN dari panitia.',
}

export type EditionContentSource = {
  slug: string
  description?: string | null
  benefits?: string[] | null
  invitation?: {
    kicker?: string | null
    title?: string | null
    description?: string | null
    notes?: string[] | null
  } | null
}

export type EditionContent = {
  description: string
  benefits: string[]
  invitation: VipInvitation
}

function cleanText(value: string | null | undefined): string | null {
  const trimmed = value?.trim()
  return trimmed ? trimmed : null
}

function cleanList(values: string[] | null | undefined): string[] | null {
  const cleaned = (values ?? []).map((value) => value.trim()).filter(Boolean)
  return cleaned.length > 0 ? cleaned : null
}

/**
 * Gabungkan konten yang dikelola admin dengan copy bawaan. Kolom yang kosong
 * atau hanya berisi spasi tetap memakai bawaan agar tampilan tidak pernah
 * kehilangan teks.
 */
export function resolveEditionContent(source: EditionContentSource): EditionContent {
  const edition = isEdition(source.slug) ? source.slug : 'reguler'
  const invitation = source.invitation ?? {}

  return {
    description: cleanText(source.description) ?? editionDescriptions[edition],
    benefits: cleanList(source.benefits) ?? editionBenefits[edition],
    invitation: {
      kicker: cleanText(invitation.kicker) ?? vipInvitation.kicker,
      title: cleanText(invitation.title) ?? vipInvitation.title,
      description: cleanText(invitation.description) ?? vipInvitation.description,
      notes: cleanList(invitation.notes) ?? vipInvitation.notes,
    },
  }
}

export function buildEditionContent(
  categories: EditionContentSource[],
): Record<Edition, EditionContent> {
  return Object.fromEntries(
    (Object.keys(editionLabels) as Edition[]).map((slug) => [
      slug,
      resolveEditionContent(categories.find((category) => category.slug === slug) ?? { slug }),
    ]),
  ) as Record<Edition, EditionContent>
}

/**
 * Edisi yang boleh dipilih untuk pendaftaran baru. `kampung` tetap ada di tipe
 * Edition hanya agar batch/registrasi historis tetap dapat ditampilkan.
 */
export const publicEditions: Edition[] = ['reguler', 'vip', 'uji_coba']

export function isPublicEdition(value: unknown): value is Edition {
  return isEdition(value) && publicEditions.includes(value)
}

export const defaultEditionPrices: Record<Edition, number> = {
  kampung: 20_000,
  reguler: 35_000,
  vip: 50_000,
  uji_coba: 35_000,
}

export function isEdition(value: unknown): value is Edition {
  return value === 'kampung' || value === 'reguler' || value === 'vip' || value === 'uji_coba'
}

/**
 * Tebak edisi dari data batch publik. Nama batch global adalah penanda yang
 * dipakai backend (Mushaf VIP / Mushaf Uji Coba), sedangkan batch Kampung
 * ditandai lewat institution_type.
 */
export function inferEditionFromBatch(batch: {
  institution_type?: string | null
  name?: string | null
}): Edition {
  if (batch.institution_type === 'KAMPUNG') return 'kampung'

  const name = batch.name ?? ''
  if (/\buji coba\b/i.test(name)) return 'uji_coba'
  if (/\bvip\b/i.test(name)) return 'vip'

  return 'reguler'
}

export function toEdition(value: unknown): Edition {
  return isEdition(value) ? value : 'reguler'
}

export function getEditionLabel(value: string | null | undefined): string {
  if (!value) return '-'
  return isEdition(value) ? editionLabels[value] : value.toUpperCase()
}

export function getEditionBenefits(value: string | null | undefined): string[] {
  return isEdition(value) ? editionBenefits[value] : []
}
