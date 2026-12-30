import { useSyncExternalStore } from 'react'
import { KEYBOARD_MIN_SHRINK_PX, shouldHideMobileNavigation } from '../lib/mobileKeyboard.mjs'

// Tombol Back Android bisa menutup keyboard tanpa blur. Setelah keyboard
// pernah terlihat menyusut, penyusutan yang hilang berarti keyboard ditutup.
let keyboardDismissed = false
let shrinkObserved = false

function readViewport() {
  const viewportHeight = window.innerHeight
  const visualViewportHeight = window.visualViewport?.height ?? viewportHeight

  return { viewportHeight, visualViewportHeight }
}

function getSnapshot() {
  const { viewportHeight, visualViewportHeight } = readViewport()

  return shouldHideMobileNavigation({
    activeElement: document.activeElement,
    viewportHeight,
    visualViewportHeight,
    isSmallScreen: window.matchMedia('(max-width: 1023px)').matches,
    keyboardDismissed,
  })
}

function subscribe(callback: () => void) {
  const update = () => {
    const { viewportHeight, visualViewportHeight } = readViewport()
    const isShrunk = viewportHeight - visualViewportHeight >= KEYBOARD_MIN_SHRINK_PX

    if (isShrunk) {
      shrinkObserved = true
      keyboardDismissed = false
    } else if (shrinkObserved) {
      keyboardDismissed = true
      shrinkObserved = false
    }

    callback()
  }

  // focusout fires before activeElement is updated; read it after focus settles.
  const onFocusChange = () => queueMicrotask(update)

  document.addEventListener('focusin', onFocusChange)
  document.addEventListener('focusout', onFocusChange)
  window.addEventListener('resize', update)
  window.visualViewport?.addEventListener('resize', update)

  return () => {
    document.removeEventListener('focusin', onFocusChange)
    document.removeEventListener('focusout', onFocusChange)
    window.removeEventListener('resize', update)
    window.visualViewport?.removeEventListener('resize', update)
  }
}

// Focus is a conservative fallback for WebViews that resize both viewports,
// where their height difference alone cannot reveal the on-screen keyboard.
export function useMobileKeyboardOpen() {
  return useSyncExternalStore(subscribe, getSnapshot, () => false)
}
