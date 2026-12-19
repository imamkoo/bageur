export type RegistrationCampaignStatus = {
  is_open: boolean
  message?: string | null
}

export type CampaignGateState = {
  canRegister: boolean
  notice: string | null
}

export function campaignGateState(input?: {
  status?: RegistrationCampaignStatus | null
  isLoading?: boolean
  error?: string | null
}): CampaignGateState
