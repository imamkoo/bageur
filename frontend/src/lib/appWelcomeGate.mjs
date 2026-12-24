export { shouldResumeMitra } from './mitraShell.mjs'

export function shouldShowWelcomeScreen({ isNative, isStandalone, pathname, search = '', hasEntered, audience = null }) {
  if (audience !== null) return false

  return (isNative || isStandalone) && pathname === '/' && search === '' && !hasEntered
}
