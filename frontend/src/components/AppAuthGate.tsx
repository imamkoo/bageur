import { useEffect, useState } from 'react'
import { getWhatsAppLoginStatus, type WhatsAppLoginResult } from '../lib/api'
import { canBypassWhatsAppLogin } from '../lib/appAuthGate.mjs'
import { AppWelcomeScreen } from './AppWelcomeScreen'
import { WhatsAppLoginForm } from './WhatsAppLoginForm'

export type AuthRole = 'peserta' | 'mitra'

type AppAuthGateProps = {
  onCheckCode: () => void
  onAuthenticated: (result: WhatsAppLoginResult, role: AuthRole) => void
  onBypass: (role: AuthRole) => void
}

/**
 * Pintu masuk aplikasi: pilih peran, lalu login WhatsApp. Gate ini
 * menggantikan rute sepenuhnya (bukan overlay) agar tidak ada tampilan home
 * yang berkedip di belakangnya.
 */
export function AppAuthGate({ onCheckCode, onAuthenticated, onBypass }: AppAuthGateProps) {
  const [role, setRole] = useState<AuthRole | null>(null)
  const [whatsappConfigured, setWhatsappConfigured] = useState<boolean | null>(null)

  useEffect(() => {
    if (role === null) return

    let active = true

    getWhatsAppLoginStatus()
      .then((status) => {
        if (active) setWhatsappConfigured(status.configured)
      })
      .catch(() => {
        // Status tidak diketahui: bypass tidak ditawarkan, login tetap bisa dicoba.
        if (active) setWhatsappConfigured(null)
      })

    return () => {
      active = false
    }
  }, [role])

  if (role === null) {
    return (
      <AppWelcomeScreen
        onEnterPeserta={() => setRole('peserta')}
        onEnterMitra={() => setRole('mitra')}
        onCheckCode={onCheckCode}
      />
    )
  }

  return (
    <main className="flex min-h-dvh flex-col items-center justify-start overflow-y-auto bg-cream px-4 py-[calc(var(--app-safe-top)+1rem)] pb-[calc(var(--app-safe-bottom)+1.5rem)] sm:justify-center sm:px-6 sm:py-10">
      <div className="w-full max-w-sm">
        <button
          type="button"
          onClick={() => {
            setRole(null)
            setWhatsappConfigured(null)
          }}
          className="mb-1 min-h-9 rounded-full px-2 py-1 text-xs font-black uppercase tracking-[0.15em] text-ink/50 transition hover:bg-white/70 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-ink/20"
        >
          ← Ganti peran
        </button>

        <WhatsAppLoginForm
          title={role === 'mitra' ? 'Masuk sebagai Mitra' : 'Masuk sebagai Peserta'}
          description="Masukkan nomor WhatsApp Anda untuk melanjutkan. Kami arahkan ke chat resmi WhatsApp, tanpa mengetik kode."
          onSuccess={(result) => onAuthenticated(result, role)}
        />

        <div className="mt-3 flex flex-wrap items-center justify-center gap-x-3 gap-y-0.5">
          {canBypassWhatsAppLogin({ configured: whatsappConfigured }) ? (
            <button
              type="button"
              onClick={() => onBypass(role)}
              className="inline-flex min-h-9 items-center justify-center rounded-xl px-2 py-1 text-center text-xs font-bold text-ink/55 underline decoration-ink/30 underline-offset-2 transition hover:bg-white/70 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-ink/20"
            >
              Lanjut tanpa WhatsApp (sementara)
            </button>
          ) : null}

          <button
            type="button"
            onClick={onCheckCode}
            className="inline-flex min-h-9 items-center justify-center rounded-xl px-2 py-1 text-center text-xs font-bold text-ink/55 transition hover:bg-white/70 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-ink/20"
          >
            Cek Kode Pendaftaran
          </button>
        </div>
      </div>
    </main>
  )
}
