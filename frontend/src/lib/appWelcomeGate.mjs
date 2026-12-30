export { shouldResumeMitra } from './mitraShell.mjs'

export function shouldShowWelcomeScreen({ pathname, search = '', hasEntered, audience = null }) {
  // User Mitra yang membuka app di root diteruskan langsung ke /mitra oleh
  // shouldResumeMitra, jadi welcome gate tidak perlu muncul untuk mereka.
  if (audience === 'mitra') return false

  return pathname === '/' && search === '' && !hasEntered
}
