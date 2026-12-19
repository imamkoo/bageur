export type SupportCategory = 'registration' | 'payment' | 'data' | 'other'

export type SupportFormValues = {
  name: string
  email: string
  category: SupportCategory | ''
  registration_code: string
  message: string
}

export type SupportFormErrors = Partial<
  Record<'name' | 'email' | 'category' | 'registration_code' | 'message', string>
>

export type SupportPayload = {
  name: string
  email: string
  category: SupportCategory
  registration_code?: string
  message: string
}

export const SUPPORT_CATEGORY_OPTIONS: Array<{ value: SupportCategory; label: string }>

export function initialSupportFormValues(): SupportFormValues

export function validateSupportForm(values: Partial<SupportFormValues>): SupportFormErrors

export function buildSupportPayload(values: SupportFormValues): SupportPayload
