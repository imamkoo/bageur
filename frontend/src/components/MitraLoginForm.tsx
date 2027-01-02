import { useState } from 'react'
import type { FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { useMitraSession } from '../hooks/MitraSessionContext'
import { saveAudience } from '../lib/mitraSession.mjs'
import { normalizeIndonesianPhone } from '../lib/phone'

const inputClass = 'auth-input'
const labelClass = 'text-xs font-black uppercase tracking-[0.14em] text-ink/60'

function MitraFooter() {
  return (
    <div className="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-center">
      <Link to="/mitra/checkout" className="auth-text-action text-ink/60" aria-label="Belum punya akun? Beli voucher untuk menjadi Mitra">
        Jadi Mitra
      </Link>
      <button
        type="button"
        onClick={() => {
          saveAudience('peserta')
          window.location.assign('/akun')
        }}
        className="auth-text-action text-ink/60"
        aria-label="Kembali ke mode peserta"
      >
        Mode peserta
      </button>
    </div>
  )
}

export function MitraLoginForm() {
  const { login, loginError } = useMitraSession()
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

  const message = error || loginError

  return (
    <form
      onSubmit={handleLogin}
      className="mx-auto mt-2 w-full max-w-md rounded-3xl border border-black/[0.06] bg-white/80 p-5 shadow-sm sm:p-7"
    >
      <h2 className="text-xl font-black tracking-[-0.03em]">Masuk dengan PIN</h2>
      <p className="mt-1 text-sm leading-5 text-ink/60">Gunakan nomor HP dan PIN Mitra Anda.</p>

      <div className="mt-5 grid gap-4">
        <label className="flex flex-col gap-1">
          <span className={labelClass}>Nomor HP</span>
          <input
            type="tel"
            inputMode="tel"
            autoComplete="tel"
            enterKeyHint="next"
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
            autoComplete="current-password"
            enterKeyHint="go"
            value={pin}
            placeholder="Masukkan PIN Anda"
            onChange={(event) => setPin(event.target.value)}
            className={inputClass}
          />
        </label>
      </div>

      {message ? <p role="alert" className="mt-3 rounded-xl bg-[#fef2f2] px-3 py-2 text-sm font-semibold text-[#b91c1c]">{message}</p> : null}

      <button
        type="submit"
        disabled={isLoggingIn || !phone || !pin}
        className="auth-primary-action mt-5"
      >
        {isLoggingIn ? 'Memeriksa...' : 'Masuk'}
      </button>

      <div className="mt-4 border-t border-black/[0.06] pt-4">
        <MitraFooter />
      </div>
    </form>
  )
}
