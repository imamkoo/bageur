/**
 * Paket installer Play Store. Aplikasi yang terpasang dari Play Store harus
 * diperbarui lewat Play Store (in-app update), bukan mengunduh APK langsung.
 */
export const PLAY_STORE_INSTALLER = 'com.android.vending'

/**
 * True bila aplikasi bukan instalasi Play Store (sideload/browser/unknown).
 * Instalasi dari Play Store (installer `com.android.vending`) mengembalikan false.
 * Instalasi non-Play Store tidak menampilkan prompt unduh APK.
 */
export function isDirectInstall(installer) {
  return installer !== PLAY_STORE_INSTALLER
}
