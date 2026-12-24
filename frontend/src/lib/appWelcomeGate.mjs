export function shouldShowWelcomeScreen({ isNative, isStandalone, pathname, search = '', hasEntered, audience = null }) {
  if (audience !== null) return false

  return (isNative || isStandalone) && pathname === '/' && search === '' && !hasEntered
}

export function shouldResumeMitra({ audience, isApp, pathname, search = '' }) {
  return audience === 'mitra' && isApp && pathname === '/' && search === ''
}
