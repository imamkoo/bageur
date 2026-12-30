export function shouldShowLoginQr(device: {
  isNative: boolean
  platform: 'android' | 'ios' | 'web'
  screenWidth: number
  pointerCoarse: boolean
}): boolean
