import { createContext, useContext, useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import {
  getMitraMe,
  getMyVouchers,
  mitraLogin,
  mitraLogout,
  type MitraIdentity,
  type MitraVoucher,
} from '../lib/api'
import {
  clearAudience,
  clearMitraToken,
  readMitraToken,
  saveAudience,
  saveMitraToken,
  shouldClearMitraToken,
} from '../lib/mitraSession.mjs'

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

const MitraSessionContext = createContext<MitraSessionValue | null>(null)

function statusRank(status: string): number {
  if (status === 'tersedia' || status === 'terbit') {
    return 0
  }

  if (status === 'terpakai') {
    return 1
  }

  return 2
}

export function MitraSessionProvider({ children }: { children: ReactNode }) {
  const [identity, setIdentity] = useState<MitraIdentity | null>(null)
  const [isRestoringSession, setIsRestoringSession] = useState(() => readMitraToken() !== null)
  const [loginError, setLoginError] = useState('')
  const [vouchers, setVouchers] = useState<MitraVoucher[]>([])
  const [voucherError, setVoucherError] = useState('')
  const [isLoadingVouchers, setIsLoadingVouchers] = useState(false)

  function markSessionExpired() {
    clearMitraToken()
    setIdentity(null)
    setLoginError('Sesi Mitra berakhir. Silakan masuk kembali dengan PIN Anda.')
  }

  async function loadVouchers() {
    setIsLoadingVouchers(true)
    setVoucherError('')

    try {
      const fetched = await getMyVouchers()
      setVouchers([...fetched].sort((a, b) => statusRank(a.status) - statusRank(b.status)))
    } catch (error) {
      if (shouldClearMitraToken(error)) {
        markSessionExpired()
      }
      setVoucherError(error instanceof Error ? error.message : 'Voucher belum dapat dimuat.')
    } finally {
      setIsLoadingVouchers(false)
    }
  }

  useEffect(() => {
    let active = true
    const token = readMitraToken()

    if (!token) {
      return
    }

    void (async () => {
      try {
        const me = await getMitraMe()
        if (!active) return
        setIdentity(me)
        await loadVouchers()
      } catch (error) {
        if (shouldClearMitraToken(error)) {
          clearMitraToken()
        }
        if (active) {
          setLoginError(
            shouldClearMitraToken(error)
              ? 'Sesi Mitra berakhir. Silakan masuk kembali dengan PIN Anda.'
              : 'Tidak dapat memeriksa sesi. Periksa koneksi lalu masuk kembali.',
          )
        }
      } finally {
        if (active) setIsRestoringSession(false)
      }
    })()

    return () => {
      active = false
    }
    // Restore sekali saat shell dipasang.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  async function login(phone: string, pin: string) {
    setLoginError('')
    const session = await mitraLogin(phone, pin)
    saveMitraToken(session.token)
    saveAudience('mitra')
    setIdentity(session)
    await loadVouchers()
  }

  async function logout() {
    try {
      await mitraLogout()
    } catch {
      // Token mungkin sudah tidak valid; sesi lokal tetap dibersihkan.
    }

    clearMitraToken()
    clearAudience()
    setIdentity(null)
    setVouchers([])
    setVoucherError('')
    setLoginError('')
  }

  const value: MitraSessionValue = {
    identity,
    isRestoringSession,
    loginError,
    vouchers,
    voucherError,
    isLoadingVouchers,
    login,
    logout,
    refreshVouchers: loadVouchers,
    clearSessionError: () => setLoginError(''),
    markSessionExpired,
    setVouchers,
  }

  return <MitraSessionContext.Provider value={value}>{children}</MitraSessionContext.Provider>
}

export function useMitraSession(): MitraSessionValue {
  const value = useContext(MitraSessionContext)

  if (!value) {
    throw new Error('useMitraSession must be used within MitraSessionProvider')
  }

  return value
}
