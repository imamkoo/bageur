// `kampung` dipertahankan di tipe ini hanya untuk menampilkan batch historis
// (data lama/administrasi). Paket publik BAGEUR kini Reguler dan VIP saja.
export type Edition = 'kampung' | 'reguler' | 'vip'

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
}

export const vipInvitation = {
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
}

/**
 * Edisi yang boleh dipilih untuk pendaftaran baru. `kampung` tetap ada di tipe
 * Edition hanya agar batch/registrasi historis tetap dapat ditampilkan.
 */
export const publicEditions: Edition[] = ['reguler', 'vip']

export function isPublicEdition(value: unknown): value is Edition {
  return isEdition(value) && publicEditions.includes(value)
}

export const defaultEditionPrices: Record<Edition, number> = {
  kampung: 20_000,
  reguler: 35_000,
  vip: 50_000,
}

export function isEdition(value: unknown): value is Edition {
  return value === 'kampung' || value === 'reguler' || value === 'vip'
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
