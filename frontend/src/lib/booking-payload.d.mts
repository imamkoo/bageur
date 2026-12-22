export type BookingValues = {
  edition?: string | null
  institution_type?: string | null
  community_id?: number | string | null
  period_id?: number | string | null
  period_status?: string | null
  [key: string]: unknown
}

export function validateBookingValues(values?: BookingValues): Record<string, string>

export type BookingPayload = {
  name?: unknown
  phone_number?: unknown
  edition?: unknown
  institution_type?: unknown
  district_id: number
  education_level?: unknown
  email?: unknown
  nik?: unknown
  address?: unknown
  community_id?: number
  period_id?: number
  school_name?: unknown
  mosque_id?: number
  exclude_from_school_suggestions?: boolean
  voucher_code?: string
}

export function buildBookingPayload(input?: BookingValues): BookingPayload
