import { createContext, useContext } from 'react'
import type { MitraIdentity, MitraVoucher } from '../lib/api'

export type MitraSessionValue = {
  identity: MitraIdentity | null
  isRestoringSession: boolean
  loginError: string
  vouchers: MitraVoucher[]
  voucherError: string
  isLoadingVouchers: boolean
  login(phone: string, pin: string): Promise<void>
  logout(): Promise<void>
  refreshVouchers(): Promise<void>
  clearSessionError(): void
  markSessionExpired(): void
  setVouchers(vouchers: MitraVoucher[]): void
}

export const MitraSessionContext = createContext<MitraSessionValue | null>(null)

export function useMitraSession(): MitraSessionValue {
  const value = useContext(MitraSessionContext)

  if (!value) {
    throw new Error('useMitraSession must be used within MitraSessionProvider')
  }

  return value
}
