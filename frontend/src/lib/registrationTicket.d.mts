export function registrationQrUrl(apiBaseUrl: string, code: string): string
export function canTakeRegistrationTicket(status: string, code: string | null | undefined): boolean
export function splitRegistrationCode(code: string, maxLineLength?: number): string[]
export function ticketDownloadFilename(code: string): string
