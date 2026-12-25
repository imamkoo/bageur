/**
 * Paket installer Play Store. Aplikasi yang terpasang dari Play Store harus
 * diperbarui lewat Play Store (in-app update), bukan mengunduh APK langsung.
 */
export const PLAY_STORE_INSTALLER = 'com.android.vending'

/**
 * True bila aplikasi boleh memperbarui dirinya dengan mengunduh APK langsung.
 * Instalasi dari Play Store (installer `com.android.vending`) mengembalikan false;
 * selain itu (sideload, browser, package installer, atau tidak diketahui) true.
 */
export function isDirectInstall(installer) {
  return installer !== PLAY_STORE_INSTALLER
}
