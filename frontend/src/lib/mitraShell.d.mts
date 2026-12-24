export type MitraTab = {
  to: string
  label: string
  end?: true
}

export const MITRA_TABS: ReadonlyArray<MitraTab>

export function isMitraRoute(pathname: string): boolean
export function mitraActiveTab(pathname: string): string | null
export function shouldResumeMitra(input: {
  audience: string | null
  isApp: boolean
  pathname: string
  search?: string
}): boolean
