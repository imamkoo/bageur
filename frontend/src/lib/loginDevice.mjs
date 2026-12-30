/**
 * Tentukan apakah QR login WhatsApp perlu ditampilkan.
 *
 * - Web/desktop: tampilkan QR kecuali di ponsel (pointer kasar + layar sempit).
 * - Aplikasi native: hanya di tablet (layar lebar >= 600px); di ponsel
 *   WhatsApp biasanya ada di perangkat yang sama sehingga cukup buka chat.
 *
 * @param {{ isNative: boolean, platform: 'android'|'ios'|'web', screenWidth: number, pointerCoarse: boolean }} device
 * @returns {boolean}
 */
export function shouldShowLoginQr({ isNative, screenWidth, pointerCoarse }) {
  if (!isNative) return !(pointerCoarse && screenWidth < 1024)

  return screenWidth >= 600
}
