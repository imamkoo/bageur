export function shouldShowWelcomeScreen({ isNative, isStandalone, pathname, search = '', hasEntered }) {
  return (isNative || isStandalone) && pathname === '/' && search === '' && !hasEntered
}
