export type ShouldShowWelcomeScreenParams = {
  isNative: boolean
  isStandalone: boolean
  pathname: string
  search?: string
  hasEntered: boolean
}

export function shouldShowWelcomeScreen(params: ShouldShowWelcomeScreenParams): boolean
