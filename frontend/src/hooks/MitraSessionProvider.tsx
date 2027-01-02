import { useEffect, useState } from 'react'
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
  clearMitraToken,
  finishMitraSession,
  readAuthUser,
  readMitraToken,
  saveAudience,
  saveAuthUser,
  saveMitraToken,
  shouldClearMitraToken,
} from '../lib/mitraSession.mjs'
import { MitraSessionContext, type MitraSessionValue } from './MitraSessionContext'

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
  const [identity, setIdentity] = useState<MitraIdentity | null>(() => {
    const token = readMitraToken()

    if (!token) {
      return null
    }

    // Pulihkan identitas dari cache segera saat muat ulang agar tidak ada
    // jeda layar masuk; data segar diambil oleh efek di bawah.
    const cached = readAuthUser()

    return cached?.is_mitra
      ? { name: cached.name ?? null, phone_number: cached.phone_number ?? null }
      : null
  })
  const [isRestoringSession, setIsRestoringSession] = useState(() => {
    const token = readMitraToken()

    if (!token) {
      return false
    }

    return !readAuthUser()?.is_mitra
  })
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
        void loadVouchers()
      } catch (error) {
        if (shouldClearMitraToken(error)) {
          clearMitraToken()
          setIdentity(null)
        }
        if (active) {
          setLoginError(
            shouldClearMitraToken(error)
              ? 'Sesi Mitra berakhir. Silakan masuk kembali dengan PIN Anda.'
              : 'Tidak dapat memeriksa sesi. Periksa koneksi lalu masuk kembali.',
          )
        }
      } finally {
        if (active) {
          setIsRestoringSession(false)
        }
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
    saveAuthUser(session)
    setIdentity(session)
    void loadVouchers()
  }

  async function logout() {
    try {
      await mitraLogout()
    } catch {
      // Token mungkin sudah tidak valid; sesi lokal tetap dibersihkan.
    }

    finishMitraSession()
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

