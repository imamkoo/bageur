import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { AppNavbar } from '../components/AppNavbar'
import { MobileAppNavigation } from '../components/MobileAppNavigation'
import { createVoucherOrder, createVoucherOrderSnapToken, getMitraSettings, mitraLogin } from '../lib/api'
import { openMidtransSnap } from '../lib/midtransSnap'
import { saveAudience, saveMitraToken } from '../lib/mitraSession.mjs'
import { isValidIndonesianPhone, normalizeIndonesianPhone } from '../lib/phone'

const inputClass =
  'mt-1.5 w-full rounded-2xl border border-black/[0.1] bg-white px-4 py-3 text-sm font-medium text-ink shadow-[0_10px_24px_-22px_rgba(17,17,17,0.5)] transition placeholder:text-ink/35 focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15'
const labelClass = 'text-xs font-black uppercase tracking-[0.14em] text-ink/60'

const UNIT_PRICE = 35000
const DEFAULT_MIN_QUANTITY = 5

function formatRupiah(value: number): string {
  return `Rp ${value.toLocaleString('id-ID')}`
}

export function MitraCheckoutPage() {
  const navigate = useNavigate()
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [pin, setPin] = useState('')
  const [minQuantity, setMinQuantity] = useState(DEFAULT_MIN_QUANTITY)
  const [quantity, setQuantity] = useState(String(DEFAULT_MIN_QUANTITY))
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    let active = true

    getMitraSettings()
      .then((settings) => {
        if (!active) {
          return
        }

        const minimum = Math.max(1, settings.min_voucher_qty)
        setMinQuantity(minimum)
        setQuantity((current) => {
          const currentNumber = Number(current)

          return Number.isFinite(currentNumber) && currentNumber >= minimum ? current : String(minimum)
        })
      })
      .catch(() => {
        // Form tetap memakai batas default; backend tetap memvalidasi minimum.
      })

    return () => {
      active = false
    }
  }, [])

  const quantityNumber = Number(quantity)
  const estimate = Number.isFinite(quantityNumber) && quantityNumber > 0 ? quantityNumber * UNIT_PRICE : 0
  const canSubmit =
    Boolean(name.trim()) &&
    isValidIndonesianPhone(phone) &&
    pin.length >= 4 &&
    Number.isInteger(quantityNumber) &&
    quantityNumber >= minQuantity &&
    quantityNumber <= 10000

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')
    setIsSubmitting(true)

    try {
      const order = await createVoucherOrder({
        name: name.trim(),
        phone: normalizeIndonesianPhone(phone),
        pin,
        quantity: Math.trunc(quantityNumber),
      })

      try {
        const session = await mitraLogin(normalizeIndonesianPhone(phone), pin)
        saveMitraToken(session.token)
        saveAudience('mitra')
      } catch {
        // Pesanan tetap lanjut; Mitra bisa masuk manual dengan PIN nanti.
      }

      try {
        const token = await createVoucherOrderSnapToken(order.order_code)
        await openMidtransSnap(token.snap_token, token.client_key, token.is_production, {
          onClose: () => {
            navigate(`/mitra/pesanan/${order.order_code}`)
          },
        })
      } catch {
        // Halaman pembayaran bisa dibuka ulang dari halaman pesanan.
        navigate(`/mitra/pesanan/${order.order_code}`)
      }
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : 'Pesanan belum dapat dibuat. Coba lagi.')
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <div className="min-h-dvh bg-cream text-ink">
      <AppNavbar />

      <main className="mx-auto w-full max-w-[820px] px-5 pb-28 pt-10 sm:pt-14 lg:pb-20">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="text-xs font-black uppercase tracking-[0.18em] text-brand">Mitra</p>
            <h1 className="mt-2 text-3xl font-black tracking-[-0.04em]">Beli voucher</h1>
            <p className="mt-2 max-w-xl text-sm font-medium text-ink/60">
              Satu voucher untuk satu pendaftaran peserta. Voucher terbit otomatis setelah pembayaran berhasil.
            </p>
          </div>
          <Link
            to="/mitra"
            className="rounded-full border border-black/10 px-4 py-2 text-xs font-bold text-ink/70 transition hover:bg-black/[0.04]"
          >
            Sudah punya akun? Masuk
          </Link>
        </div>

        <form
          onSubmit={handleSubmit}
          className="mt-8 rounded-3xl border border-black/[0.06] bg-gold-soft/20 p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)] sm:p-9"
        >
          <div className="grid gap-4 sm:grid-cols-2">
            <label className="flex flex-col gap-1 sm:col-span-2">
              <span className={labelClass}>Nama Lengkap</span>
              <input
                type="text"
                value={name}
                placeholder="Nama pemilik akun Mitra"
                onChange={(event) => setName(event.target.value)}
                className={inputClass}
              />
            </label>

            <label className="flex flex-col gap-1">
              <span className={labelClass}>Nomor HP / WhatsApp</span>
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
                placeholder="PIN akun Mitra (min. 4 angka)"
                onChange={(event) => setPin(event.target.value)}
                className={inputClass}
              />
            </label>

            <label className="flex flex-col gap-1">
              <span className={labelClass}>Jumlah Voucher</span>
              <input
                type="number"
                inputMode="numeric"
                min={minQuantity}
                max={10000}
                value={quantity}
                onChange={(event) => setQuantity(event.target.value)}
                className={inputClass}
              />
              <span className="text-[11px] font-semibold text-ink/50">Minimal {minQuantity} voucher per pesanan.</span>
            </label>

            <div className="rounded-2xl bg-white p-4 shadow-[0_10px_24px_-22px_rgba(17,17,17,0.5)]">
              <p className={labelClass}>Perkiraan</p>
              <p className="mt-1 text-2xl font-black">{formatRupiah(estimate)}</p>
              <p className="mt-1 text-[11px] font-semibold leading-4 text-ink/50">
                {formatRupiah(UNIT_PRICE)}/voucher. Cashback hanya berlaku bila jumlah voucher mencapai minimum cashback
                yang diatur admin. Total akhir tampil di halaman pembayaran.
              </p>
            </div>
          </div>

          <p className="mt-4 rounded-2xl bg-white/70 p-4 text-xs font-semibold leading-5 text-ink/60">
            Setiap pembelian minimal {minQuantity} voucher, baik untuk akun Mitra baru maupun yang sudah ada. Cashback
            hanya diberikan bila jumlah voucher mencapai minimum cashback yang diatur admin. Nomor HP yang sama dengan
            akun lama memakai PIN akun itu.
          </p>

          {error ? (
            <p className="mt-4 rounded-2xl bg-[#fef2f2] p-4 text-sm font-bold text-[#b91c1c]">{error}</p>
          ) : null}

          <button
            type="submit"
            disabled={isSubmitting || !canSubmit}
            className="mt-6 w-full rounded-full bg-brand px-6 py-3.5 font-black text-white transition hover:bg-brand-dark disabled:cursor-not-allowed disabled:opacity-50"
          >
            {isSubmitting ? 'Menyiapkan pembayaran...' : 'Lanjut ke pembayaran'}
          </button>
        </form>
      </main>

      <MobileAppNavigation />
    </div>
  )
}
