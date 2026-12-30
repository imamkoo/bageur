import { useState } from 'react'
import type { FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { useMitraSession } from '../hooks/MitraSessionContext'
import { saveAudience } from '../lib/mitraSession.mjs'
import { normalizeIndonesianPhone } from '../lib/phone'
import { WhatsAppLoginForm } from './WhatsAppLoginForm'

const inputClass =
  'mt-1.5 w-full rounded-2xl border border-black/[0.1] bg-white px-4 py-3 text-sm font-medium text-ink shadow-[0_10px_24px_-22px_rgba(17,17,17,0.5)] transition placeholder:text-ink/35 focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15'
const labelClass = 'text-xs font-black uppercase tracking-[0.14em] text-ink/60'

function MitraFooter({ onSwitch, switchLabel }: { onSwitch: () => void; switchLabel: string }) {
  return (
    <div className="flex flex-col items-center gap-3 text-center">
      <button type="button" onClick={onSwitch} className="text-xs font-bold text-brand underline">
        {switchLabel}
      </button>
      <Link to="/mitra/checkout" className="text-xs font-bold text-brand underline">
        Belum punya akun? Beli voucher untuk menjadi Mitra
      </Link>
      <button
        type="button"
        onClick={() => {
          saveAudience('peserta')
          window.location.assign('/')
        }}
        className="text-xs font-bold text-ink/60 underline"
      >
        Kembali ke mode peserta
      </button>
    </div>
  )
}

export function MitraLoginForm() {
  const { login, loginError } = useMitraSession()
  const [mode, setMode] = useState<'whatsapp' | 'pin'>('whatsapp')
  const [phone, setPhone] = useState('')
  const [pin, setPin] = useState('')
  const [isLoggingIn, setIsLoggingIn] = useState(false)
  const [error, setError] = useState('')

  async function handleLogin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')
    setIsLoggingIn(true)

    try {
      await login(normalizeIndonesianPhone(phone), pin)
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Login Mitra gagal. Periksa nomor HP dan PIN.')
    } finally {
      setIsLoggingIn(false)
    }
  }

  if (mode === 'whatsapp') {
    return (
      <WhatsAppLoginForm
        title="Masuk sebagai Mitra"
        description="Masukkan nomor WhatsApp Anda. Anda akan diarahkan ke chat resmi WhatsApp untuk verifikasi, tanpa mengetik kode."
        footer={<MitraFooter onSwitch={() => setMode('pin')} switchLabel="Masuk dengan PIN" />}
      />
    )
  }

  const message = error || loginError

  return (
    <form
      onSubmit={handleLogin}
      className="mt-4 rounded-3xl border border-black/[0.06] bg-gold-soft/20 p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)] sm:p-9"
    >
      <h2 className="text-xl font-black tracking-[-0.03em]">Masuk sebagai Mitra dengan PIN</h2>

      <div className="mt-5 grid gap-4">
        <label className="flex flex-col gap-1">
          <span className={labelClass}>Nomor HP</span>
          <input
            type="tel"
            inputMode="tel"
            value={phone}
            placeholder="Contoh: 081234567890"
            onChange={(event) => setPhone(event.target.value)}
            className={inputClass}
          />
        </label>

        <label className="flex flex-col gap-1">
          <span className={labelClass}>PIN</span>
          <input
            type="password"
            inputMode="numeric"
            pattern="[0-9]*"
            value={pin}
            placeholder="Masukkan PIN Anda"
            onChange={(event) => setPin(event.target.value)}
            className={inputClass}
          />
        </label>
      </div>

      {message ? <p className="mt-4 rounded-2xl bg-[#fef2f2] p-4 text-sm font-bold text-[#b91c1c]">{message}</p> : null}

      <button
        type="submit"
        disabled={isLoggingIn || !phone || !pin}
        className="mt-6 w-full rounded-full bg-brand px-6 py-3.5 font-black text-white transition hover:bg-brand-dark disabled:cursor-not-allowed disabled:opacity-50"
      >
        {isLoggingIn ? 'Memeriksa...' : 'Masuk'}
      </button>

      <div className="mt-4 border-t border-black/[0.06] pt-4">
        <MitraFooter onSwitch={() => setMode('whatsapp')} switchLabel="Masuk dengan WhatsApp" />
      </div>
    </form>
  )
}
