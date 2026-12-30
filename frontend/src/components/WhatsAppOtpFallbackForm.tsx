import { useEffect, useState } from 'react'
import type { FormEvent, ReactNode } from 'react'
import { requestWhatsAppOtp, verifyWhatsAppOtp, type WhatsAppLoginResult } from '../lib/api'
import { saveAudience, saveAuthUser, saveMitraToken } from '../lib/mitraSession.mjs'
import { isValidIndonesianPhone, normalizeIndonesianPhone } from '../lib/phone'
import {
  isCompleteOtp,
  normalizeOtpCode,
  resendCooldownRemaining,
} from '../lib/whatsappAuth.mjs'

const inputClass =
  'mt-1.5 w-full rounded-2xl border border-black/[0.1] bg-white px-4 py-3 text-sm font-medium text-ink shadow-[0_10px_24px_-22px_rgba(17,17,17,0.5)] transition placeholder:text-ink/35 focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15'
const labelClass = 'text-xs font-black uppercase tracking-[0.14em] text-ink/60'

type WhatsAppOtpFallbackFormProps = {
  title?: string
  description?: string
  footer?: ReactNode
  onSuccess?: (result: WhatsAppLoginResult) => void
  onUseReverse?: () => void
}

export function WhatsAppOtpFallbackForm({
  title = 'Masuk dengan WhatsApp',
  description = 'Kami akan mengirim kode OTP 6 digit ke WhatsApp Anda.',
  footer,
  onSuccess,
  onUseReverse,
}: WhatsAppOtpFallbackFormProps) {
  const [step, setStep] = useState<'phone' | 'code'>('phone')
  const [phone, setPhone] = useState('')
  const [code, setCode] = useState('')
  const [sentAt, setSentAt] = useState<number | null>(null)
  const [now, setNow] = useState(() => Date.now())
  const [isSending, setIsSending] = useState(false)
  const [isVerifying, setIsVerifying] = useState(false)
  const [error, setError] = useState('')
  const [info, setInfo] = useState('')

  const cooldown = resendCooldownRemaining(sentAt, now)

  useEffect(() => {
    if (step !== 'code' || sentAt === null) return

    const timer = window.setInterval(() => setNow(Date.now()), 1000)

    return () => window.clearInterval(timer)
  }, [step, sentAt])

  async function sendOtp(event?: FormEvent<HTMLFormElement>) {
    event?.preventDefault()
    setError('')
    setInfo('')

    if (!isValidIndonesianPhone(phone)) {
      setError('Masukkan nomor WhatsApp Indonesia yang valid, misalnya 081234567890.')
      return
    }

    const normalized = normalizeIndonesianPhone(phone)
    setIsSending(true)

    try {
      await requestWhatsAppOtp(normalized)
      setPhone(normalized)
      setCode('')
      setSentAt(Date.now())
      setNow(Date.now())
      setStep('code')
      setInfo('Jika nomor WhatsApp valid, kode OTP telah dikirim. Periksa chat WhatsApp Anda.')
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Kode OTP belum dapat dikirim. Silakan coba lagi.')
    } finally {
      setIsSending(false)
    }
  }

  async function verifyOtp(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')

    if (!isCompleteOtp(code)) {
      setError('Masukkan 6 digit kode OTP dari WhatsApp.')
      return
    }

    setIsVerifying(true)

    try {
      const result = await verifyWhatsAppOtp(phone, code)
      saveMitraToken(result.token)
      saveAuthUser(result)
      saveAudience(result.is_mitra ? 'mitra' : 'peserta')

      if (onSuccess) {
        onSuccess(result)
      } else {
        window.location.assign(result.is_mitra ? '/mitra' : '/akun')
      }
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Kode OTP tidak valid atau sudah kedaluwarsa.')
    } finally {
      setIsVerifying(false)
    }
  }

  return (
    <section className="mt-4 rounded-3xl border border-black/[0.06] bg-gold-soft/20 p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)] sm:p-9">
      <h2 className="text-xl font-black tracking-[-0.03em]">{title}</h2>
      <p className="mt-2 text-sm font-semibold leading-6 text-ink/60">{description}</p>

      {step === 'phone' ? (
        <form onSubmit={(event) => void sendOtp(event)} className="mt-5">
          <label className="flex flex-col gap-1">
            <span className={labelClass}>Nomor WhatsApp</span>
            <input
              type="tel"
              inputMode="tel"
              autoComplete="tel"
              value={phone}
              placeholder="Contoh: 081234567890"
              onChange={(event) => setPhone(event.target.value)}
              className={inputClass}
            />
          </label>

          {error ? (
            <p className="mt-4 rounded-2xl bg-[#fef2f2] p-4 text-sm font-bold text-[#b91c1c]">{error}</p>
          ) : null}

          <button
            type="submit"
            disabled={isSending || !phone}
            className="mt-6 w-full rounded-full bg-brand px-6 py-3.5 font-black text-white transition hover:bg-brand-dark disabled:cursor-not-allowed disabled:opacity-50"
          >
            {isSending ? 'Mengirim kode...' : 'Kirim kode OTP'}
          </button>
        </form>
      ) : (
        <form onSubmit={(event) => void verifyOtp(event)} className="mt-5">
          <p className="rounded-2xl bg-white/70 p-4 text-xs font-bold leading-5 text-ink/70">
            Kode dikirim ke <span className="font-black text-ink">{phone}</span>.
          </p>

          <label className="mt-4 flex flex-col gap-1">
            <span className={labelClass}>Kode OTP</span>
            <input
              type="text"
              inputMode="numeric"
              autoComplete="one-time-code"
              maxLength={6}
              value={code}
              placeholder="6 digit kode dari WhatsApp"
              onChange={(event) => setCode(normalizeOtpCode(event.target.value))}
              className={`${inputClass} text-center text-lg font-black tracking-[0.35em]`}
            />
          </label>

          {error ? (
            <p className="mt-4 rounded-2xl bg-[#fef2f2] p-4 text-sm font-bold text-[#b91c1c]">{error}</p>
          ) : null}
          {info ? (
            <p className="mt-4 rounded-2xl bg-white/70 p-4 text-xs font-bold leading-5 text-ink/70">{info}</p>
          ) : null}

          <button
            type="submit"
            disabled={isVerifying || !isCompleteOtp(code)}
            className="mt-6 w-full rounded-full bg-brand px-6 py-3.5 font-black text-white transition hover:bg-brand-dark disabled:cursor-not-allowed disabled:opacity-50"
          >
            {isVerifying ? 'Memeriksa...' : 'Verifikasi & masuk'}
          </button>

          <div className="mt-4 flex flex-col gap-2 text-center text-xs font-bold">
            <button
              type="button"
              disabled={isSending || cooldown > 0}
              onClick={() => void sendOtp()}
              className="text-brand underline disabled:cursor-not-allowed disabled:text-ink/40 disabled:no-underline"
            >
              {cooldown > 0
                ? `Kirim ulang kode (${cooldown}s)`
                : isSending
                  ? 'Mengirim ulang...'
                  : 'Kirim ulang kode'}
            </button>
            <button
              type="button"
              onClick={() => {
                setStep('phone')
                setError('')
                setInfo('')
              }}
              className="text-ink/60 underline"
            >
              Ganti nomor WhatsApp
            </button>
          </div>
        </form>
      )}

      {onUseReverse ? (
        <div className="mt-4 text-center text-xs font-bold">
          <button type="button" onClick={onUseReverse} className="text-brand underline">
            Masuk dengan WhatsApp tanpa mengetik kode
          </button>
        </div>
      ) : null}

      {footer ? <div className="mt-4 border-t border-black/[0.06] pt-4">{footer}</div> : null}
    </section>
  )
}
