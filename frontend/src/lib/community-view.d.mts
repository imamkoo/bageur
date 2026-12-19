export type CommunityProgress = {
  fullMushafs: number
  remainder: number
}

export type CommunityMeta =
  | {
      current_page: number
      last_page: number
      per_page: number
      total: number
    }
  | null

export type CommunityPeriodLike = {
  id?: number
  name?: string
  status?: string
} | null

export type CommunityItem = {
  id: number
  name: string
  base_district?: { id: number; name: string }
  success_count?: number
  full_mushafs?: number
  remainder?: number
  edition?: string
  period_id?: number | null
  period_state?: string
}

export function normalizeCommunityResponse(payload: unknown): {
  data: CommunityItem[]
  meta: CommunityMeta
  period: CommunityPeriodLike
}

export function communityProgress(successCount?: number, groupSize?: number): CommunityProgress

export function communitySelectorState(input?: {
  period?: CommunityPeriodLike
  isLoading?: boolean
}): { isPeriodOpen: boolean; notice: string | null }

export type PaymentIdentitySource = {
  registration_code?: string | null
  payment_reference?: string | null
}

export function getPaymentIdentity(registration?: PaymentIdentitySource): string | null

export type BookingDisplay = {
  canPay: boolean
  paymentReference: string | null
  code: string | null
  page: number | null
  allocationLabel: string | null
  communityName?: string
}

export function bookingDisplay(
  registration?: PaymentIdentitySource & {
    status?: string | null
    allocation_state?: string | null
    page_number?: number | null
    community_name?: string | null
  },
): BookingDisplay
