/**
 * Pilihan jenjang untuk dropdown. Nilai data tetap SD/SMP/SMA agar API dan
 * laporan lama tidak berubah; label menyebut sekolah sederajat supaya peserta
 * MI, MTs, dan MA memilih jenjang yang tepat.
 */
export const EDUCATION_LEVEL_OPTIONS = [
  { value: 'SD', label: 'SD-MI' },
  { value: 'SMP', label: 'SMP-MTs' },
  { value: 'SMA', label: 'SMA-MA' },
]

const LABELS = Object.fromEntries(EDUCATION_LEVEL_OPTIONS.map((option) => [option.value, option.label]))

export function educationLevelLabel(level) {
  if (!level) return '-'

  const key = String(level).toUpperCase()

  return LABELS[key] ?? String(level)
}
