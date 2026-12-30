export const KEYBOARD_MIN_SHRINK_PX: number

export function isTextEntryField(element: unknown): boolean

export function shouldHideMobileNavigation(params: {
  activeElement?: unknown
  viewportHeight?: number
  visualViewportHeight?: number
  isSmallScreen?: boolean
  keyboardDismissed?: boolean
}): boolean

