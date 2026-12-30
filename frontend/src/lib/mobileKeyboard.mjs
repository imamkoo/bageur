// Navigasi bawah seluler tidak boleh menutupi kolom yang sedang diketik.
// Modul ini murni supaya perilakunya bisa diuji tanpa DOM sungguhan.

const TEXT_INPUT_TYPES = new Set([
  'date',
  'datetime-local',
  'email',
  'month',
  'number',
  'password',
  'search',
  'tel',
  'text',
  'time',
  'url',
  'week',
])

// Ambang selisih tinggi: keyboard menutup ratusan piksel, bar browser hanya
// puluhan, jadi jangan menyembunyikan navigasi karena perubahan kecil.
export const KEYBOARD_MIN_SHRINK_PX = 120

export function isTextEntryField(element) {
  if (!element || element.disabled || element.readOnly) return false
  if (element.isContentEditable === true) return true

  const tagName = String(element.tagName ?? '').toUpperCase()

  if (tagName === 'TEXTAREA' || tagName === 'SELECT') return true
  if (tagName !== 'INPUT') return false

  return TEXT_INPUT_TYPES.has(String(element.type ?? 'text').toLowerCase())
}

/**
 * `keyboardDismissed` dipakai saat pengguna menutup keyboard dengan tombol
 * Back tanpa melepas fokus: navigasi harus muncul lagi meski kolom masih
 * fokus, sampai keyboard benar-benar dibuka kembali.
 */
export function shouldHideMobileNavigation({
  activeElement = null,
  viewportHeight = 0,
  visualViewportHeight = 0,
  isSmallScreen = true,
  keyboardDismissed = false,
} = {}) {
  if (!isSmallScreen) return false

  const shrink = viewportHeight - visualViewportHeight
  const viewportShrunk =
    viewportHeight > 0 && visualViewportHeight > 0 && shrink >= KEYBOARD_MIN_SHRINK_PX

  if (keyboardDismissed && !viewportShrunk) return false

  return isTextEntryField(activeElement) || viewportShrunk
}
