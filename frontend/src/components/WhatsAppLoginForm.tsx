import { App } from '@capacitor/app'
import { Capacitor } from '@capacitor/core'
import type { PluginListenerHandle } from '@capacitor/core'
import { useEffect, useRef, useState } from 'react'
import type { FormEvent, MouseEvent, ReactNode } from 'react'
import {
  getWhatsAppReverseLoginStatus,
  startWhatsAppReverseLogin,
  type WhatsAppLoginResult,
} from '../lib/api'
import { shouldShowLoginQr } from '../lib/loginDevice.mjs'
import { saveAudience, saveAuthUser, saveMitraToken } from '../lib/mitraSession.mjs'
import { isValidIndonesianPhone, normalizeIndonesianPhone } from '../lib/phone'
import { WhatsAppOtpFallbackForm } from './WhatsAppOtpFallbackForm'

const POLL_INTERVAL_MS = 2000

const inputClass = 'auth-input'
const labelClass = 'text-xs font-black uppercase tracking-[0.14em] text-ink/60'
const errorClass = 'mt-3 rounded-xl bg-[#fef2f2] px-3 py-2 text-sm font-semibold text-[#b91c1c]'

type WhatsAppLoginFormProps = {
  title?: string
  description?: string
  footer?: ReactNode
  onSuccess?: (result: WhatsAppLoginResult) => void
}

type ReverseSession = {
  token: string
  code: string
  waUrl: string
  qrDataUrl: string | null
  expiresAt: number
  startedAt: number
  cooldownSeconds: number
}

function formatRemaining(seconds: number) {
  const minutes = Math.floor(seconds / 60)
  const rest = seconds % 60

  return `${minutes}:${String(rest).padStart(2, '0')}`
}

export function WhatsAppLoginForm({
  title = 'Masuk dengan WhatsApp',
  description = 'Masukkan nomor WhatsApp Anda. Kami arahkan ke chat resmi WhatsApp untuk verifikasi, tanpa mengetik kode.',
  footer,
  onSuccess,
}: WhatsAppLoginFormProps) {
  const [mode, setMode] = useState<'reverse' | 'otp'>('reverse')
  const [step, setStep] = useState<'phone' | 'waiting' | 'expired'>('phone')
  const [phone, setPhone] = useState('')
  const [session, setSession] = useState<ReverseSession | null>(null)
  const [now, setNow] = useState(() => Date.now())
  const [isStarting, setIsStarting] = useState(false)
  const [error, setError] = useState('')
  const onSuccessRef = useRef(onSuccess)
  const handledRef = useRef(false)

  useEffect(() => {
    onSuccessRef.current = onSuccess
  }, [onSuccess])

  useEffect(() => {
    if (step !== 'waiting') return

    const timer = window.setInterval(() => setNow(Date.now()), 1000)

    return () => window.clearInterval(timer)
  }, [step])

  useEffect(() => {
    if (step !== 'waiting' || !session) return

    let cancelled = false

    async function checkStatus() {
      if (cancelled || handledRef.current || !session) return

      if (Date.now() >= session.expiresAt) {
        setStep('expired')
        return
      }

      try {
        const result = await getWhatsAppReverseLoginStatus(session.token)

        if (cancelled || handledRef.current) return

        if (result.status === 'confirmed') {
          handledRef.current = true
          saveMitraToken(result.token)
          saveAuthUser(result)
          saveAudience(result.is_mitra ? 'mitra' : 'peserta')

          if (onSuccessRef.current) {
            onSuccessRef.current(result)
          } else {
            window.location.assign(result.is_mitra ? '/mitra' : '/akun')
          }

          return
        }

        if (result.status === 'expired') {
          setStep('expired')
        }
      } catch {
        // Gangguan jaringan sesaat: polling berikutnya mencoba lagi.
      }
    }

    const timer = window.setInterval(() => void checkStatus(), POLL_INTERVAL_MS)
    const onVisible = () => {
      if (document.visibilityState === 'visible') void checkStatus()
    }
    const isNativePlatform = Capacitor.isNativePlatform()

    let appStateListener: PluginListenerHandle | null = null

    if (!isNativePlatform) {
      document.addEventListener('visibilitychange', onVisible)
    } else {
      // APK membuka WhatsApp di luar WebView; saat kembali, cek status seketika
      // alih-alih menunggu interval polling berikutnya.
      void App.addListener('appStateChange', ({ isActive }) => {
        if (isActive) void checkStatus()
      }).then((handle) => {
        if (cancelled) {
          void handle.remove()
        } else {
          appStateListener = handle
        }
      })
    }

    void checkStatus()

    return () => {
      cancelled = true
      window.clearInterval(timer)
      document.removeEventListener('visibilitychange', onVisible)
      void appStateListener?.remove()
    }
  }, [step, session])

  const secondsLeft = session ? Math.max(0, Math.ceil((session.expiresAt - now) / 1000)) : 0
  const resendCooldown = session
    ? Math.max(0, session.cooldownSeconds - Math.floor((now - session.startedAt) / 1000))
    : 0
  const showLoginQr =
    Boolean(session?.qrDataUrl) &&
    shouldShowLoginQr({
      isNative: Capacitor.isNativePlatform(),
      platform: Capacitor.getPlatform() as 'android' | 'ios' | 'web',
      screenWidth: typeof window === 'undefined' ? 0 : window.screen.width,
      pointerCoarse: typeof window !== 'undefined' && window.matchMedia('(pointer: coarse)').matches,
    })

  async function startLogin(event?: FormEvent<HTMLFormElement>) {
    event?.preventDefault()
    setError('')

    if (!isValidIndonesianPhone(phone)) {
      setError('Masukkan nomor WhatsApp Indonesia yang valid, misalnya 081234567890.')
      return
    }

    const normalized = normalizeIndonesianPhone(phone)
    setIsStarting(true)

    try {
      const started = await startWhatsAppReverseLogin(normalized)
      const timestamp = Date.now()

      handledRef.current = false
      setPhone(normalized)
      setSession({
        token: started.token,
        code: started.code,
        waUrl: started.wa_url,
        qrDataUrl: started.qr_data_url ?? null,
        expiresAt: timestamp + started.expires_in * 1000,
        startedAt: timestamp,
        cooldownSeconds: started.cooldown_seconds,
      })
      setNow(timestamp)
      setStep('waiting')
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Login WhatsApp belum dapat dimulai. Silakan coba lagi.')
    } finally {
      setIsStarting(false)
    }
  }

  function resetToPhone() {
    handledRef.current = false
    setSession(null)
    setStep('phone')
    setError('')
  }

  function copyCode() {
    if (!session || typeof navigator === 'undefined' || !navigator.clipboard) return

    void navigator.clipboard.writeText(session.code).catch(() => undefined)
  }

  function openWhatsApp(event: MouseEvent<HTMLAnchorElement>) {
    if (!session || !Capacitor.isNativePlatform()) return

    // WebView Android tidak membuka target="_blank"; arahkan intent ke aplikasi
    // WhatsApp lewat navigasi utama agar halaman polling tetap hidup.
    event.preventDefault()
    window.location.assign(session.waUrl)
  }

  if (mode === 'otp') {
    return (
      <WhatsAppOtpFallbackForm
        title={title}
        description="Kami akan mengirim kode OTP 6 digit ke WhatsApp Anda."
        footer={footer}
        onSuccess={onSuccess}
        onUseReverse={() => setMode('reverse')}
      />
    )
  }

  return (
    <section className="mt-2 rounded-3xl border border-black/[0.06] bg-white/80 p-5 shadow-sm sm:p-7">
      <h2 className="text-xl font-black tracking-[-0.03em]">{title}</h2>
      <p className="mt-1 text-sm leading-5 text-ink/60">{description}</p>

      {step === 'phone' ? (
        <form onSubmit={(event) => void startLogin(event)} className="mt-5">
          <label className="flex flex-col gap-1">
            <span className={labelClass}>Nomor WhatsApp</span>
            <input
              type="tel"
              inputMode="tel"
              autoComplete="tel"
              enterKeyHint="go"
              value={phone}
              placeholder="Contoh: 081234567890"
              onChange={(event) => setPhone(event.target.value)}
              className={inputClass}
            />
          </label>

          {error ? <p role="alert" className={errorClass}>{error}</p> : null}

          <button type="submit" disabled={isStarting || !phone} className="auth-primary-action mt-5">
            {isStarting ? 'Menyiapkan...' : 'Masuk dengan WhatsApp'}
          </button>

          <div className="mt-2 flex justify-center">
            <button type="button" onClick={() => setMode('otp')} className="auth-text-action text-brand">
              Pakai kode OTP
            </button>
          </div>
        </form>
      ) : (
        <div className="mt-5">
          {step === 'waiting' && session ? (
            <>
              <div className="rounded-xl bg-black/[0.04] px-3 py-2 text-xs leading-5 text-ink/70">
                Buka WhatsApp, kirim pesan yang sudah terisi, lalu kembali ke halaman ini. Anda masuk otomatis.
              </div>

              <p className="mt-3 text-center text-[11px] font-black uppercase tracking-[0.14em] text-ink/50">
                Kode Anda
              </p>
              <p className="mt-0.5 text-center text-2xl font-black tracking-[0.25em] text-ink">{session.code}</p>

              {showLoginQr && session.qrDataUrl ? (
                <div className="mt-3 text-center">
                  <img src={session.qrDataUrl} alt="QR login WhatsApp" className="mx-auto w-48" />
                  <p className="mt-1 text-xs font-bold text-ink/60">
                    Pindai QR ini dengan WhatsApp di HP Anda.
                  </p>
                </div>
              ) : null}

              <a
                href={session.waUrl}
                target="_blank"
                rel="noopener noreferrer"
                onClick={openWhatsApp}
                className="auth-primary-action mt-3"
              >
                Buka WhatsApp
              </a>

              <p className="mt-3 text-center text-xs font-bold text-ink/60">
                {secondsLeft > 0
                  ? `Menunggu konfirmasi... kode berlaku ${formatRemaining(secondsLeft)}`
                  : 'Kode kedaluwarsa.'}
              </p>

              {error ? <p role="alert" className={errorClass}>{error}</p> : null}

              <div className="mt-2 flex flex-wrap items-center justify-center gap-x-3">
                <button type="button" onClick={copyCode} className="auth-text-action text-brand">
                  Salin kode
                </button>
                <button
                  type="button"
                  disabled={isStarting || resendCooldown > 0}
                  onClick={() => void startLogin()}
                  className="auth-text-action text-brand disabled:cursor-not-allowed disabled:text-ink/40 disabled:no-underline"
                >
                  {resendCooldown > 0
                    ? `Kirim ulang kode (${resendCooldown}s)`
                    : isStarting
                      ? 'Menyiapkan...'
                      : 'Kirim ulang kode'}
                </button>
                <button type="button" onClick={resetToPhone} className="auth-text-action text-ink/60">
                  Ganti nomor
                </button>
              </div>
            </>
          ) : (
            <>
              <p className="rounded-xl bg-[#fef2f2] px-3 py-2 text-sm font-semibold text-[#b91c1c]">
                Kode sudah kedaluwarsa. Minta kode baru untuk masuk.
              </p>

              {error ? <p role="alert" className={errorClass}>{error}</p> : null}

              <button type="button" disabled={isStarting} onClick={() => void startLogin()} className="auth-primary-action mt-4">
                {isStarting ? 'Menyiapkan...' : 'Minta kode baru'}
              </button>
              <div className="mt-2 flex justify-center">
                <button type="button" onClick={resetToPhone} className="auth-text-action text-ink/60">
                  Ganti nomor
                </button>
              </div>
            </>
          )}
        </div>
      )}

      {footer ? <div className="mt-4 border-t border-black/[0.06] pt-3">{footer}</div> : null}
    </section>
  )
}
