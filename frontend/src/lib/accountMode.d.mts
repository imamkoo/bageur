export type AccountMode = 'peserta' | 'mitra'

export declare const ACCOUNT_MODES: readonly AccountMode[]

export declare function accountModeIndex(mode: string): number

export declare function accountModeFromPath(pathname: string | null | undefined): AccountMode

export declare function accountModeTarget(mode: AccountMode): string

export declare function accountModeLabel(mode: AccountMode): string

export declare function accountModeDescription(mode: AccountMode): string
