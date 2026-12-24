export type Audience = 'mitra' | 'peserta'

export type ShouldShowWelcomeScreenParams = {
  isNative: boolean
  isStandalone: boolean
  pathname: string
  search?: string
  hasEntered: boolean
  audience?: Audience | null
}

export type ShouldResumeMitraParams = {
  audience: Audience | null
  isApp: boolean
  pathname: string
  search?: string
}

export function shouldShowWelcomeScreen(params: ShouldShowWelcomeScreenParams): boolean
export function shouldResumeMitra(params: ShouldResumeMitraParams): boolean
