export const OTP_RESEND_COOLDOWN_SECONDS: number
export const OTP_CODE_LENGTH: number
export function normalizeOtpCode(value: unknown): string
export function isCompleteOtp(code: unknown): boolean
export function resendCooldownRemaining(sentAt: number | null | undefined, now?: number, cooldownSeconds?: number): number
