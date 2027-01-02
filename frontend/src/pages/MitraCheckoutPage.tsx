import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useMitraSession } from '../hooks/MitraSessionContext'
import {
  createAuthenticatedVoucherOrder,
  createVoucherOrder,
  createVoucherOrderSnapToken,
  getMitraSettings,
  mitraLogin,
  type MitraSettings,
} from '../lib/api'
import { openMidtransSnap } from '../lib/midtransSnap'
import { saveAudience, saveMitraToken } from '../lib/mitraSession.mjs'
import { isValidIndonesianPhone, normalizeIndonesianPhone } from '../lib/phone'
import { computeVoucherOrder } from '../lib/voucherOrder.mjs'

const inputClass =
  'mt-1.5 w-full rounded-2xl border border-black/[0.1] bg-white px-4 py-3 text-sm font-medium text-ink shadow-[0_10px_24px_-22px_rgba(17,17,17,0.5)] transition placeholder:text-ink/35 focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15'
const labelClass = 'text-xs font-black uppercase tracking-[0.14em] text-ink/60'

function formatRupiah(value: number): string {
  return `Rp ${value.toLocaleString('id-ID')}`
}

export function MitraCheckoutPage() {
  const navigate = useNavigate()
  const { identity } = useMitraSession()
  const isAuthenticatedMitra = identity !== null
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [pin, setPin] = useState('')
  const [settings, setSettings] = useState<MitraSettings | null>(null)
  const [quantities, setQuantities] = useState<Record<string, string>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    let active = true

    getMitraSettings()
      .then((loaded) => {
        if (!active) {
          return
        }

        setSettings(loaded)
        setQuantities((current) => {
          const next = { ...current }

          loaded.voucher_types.forEach((type, index) => {
            if (!(type.slug in next)) {
              next[type.slug] = index === 0 ? String(Math.max(1, loaded.min_voucher_qty)) : '0'
            }
          })

          return next
        })
      })
      .catch(() => {
        // Form tetap terkunci sampai pengaturan termuat; backend tetap memvalidasi.
      })

    return () => {
      active = false
    }
  }, [])

  const computation = settings ? computeVoucherOrder(settings.voucher_types, quantities, settings) : null
  const canSubmit = Boolean(computation) && computation?.error === null && (
    isAuthenticatedMitra || (Boolean(name.trim()) && isValidIndonesianPhone(phone) && pin.length >= 4)
  )

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')

    if (!computation || computation.error !== null) {
      return
    }

    setIsSubmitting(true)

    try {
      let order

      if (isAuthenticatedMitra) {
        order = await createAuthenticatedVoucherOrder(
          computation.items.map(({ price_category_slug, quantity }) => ({ price_category_slug, quantity })),
        )
      } else {
        order = await createVoucherOrder({
          name: name.trim(),
          phone: normalizeIndonesianPhone(phone),
          pin,
          items: computation.items.map(({ price_category_slug, quantity }) => ({ price_category_slug, quantity })),
        })

        try {
          const session = await mitraLogin(normalizeIndonesianPhone(phone), pin)
          saveMitraToken(session.token)
          saveAudience('mitra')
        } catch {
          // Pesanan tetap lanjut; Mitra bisa masuk manual dengan PIN nanti.
        }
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
    <div className="text-ink">
      <div>
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="text-xs font-black uppercase tracking-[0.18em] text-brand">Mitra</p>
            <h1 className="mt-2 text-3xl font-black tracking-[-0.04em]">Beli voucher</h1>
            <p className="mt-2 max-w-xl text-sm font-medium text-ink/60">
              Satu voucher untuk satu pendaftaran peserta. Voucher terbit otomatis setelah pembayaran berhasil.
            </p>
          </div>
          {!isAuthenticatedMitra && (
            <Link
              to="/mitra"
              className="rounded-full border border-black/10 px-4 py-2 text-xs font-bold text-ink/70 transition hover:bg-black/[0.04]"
            >
              Sudah punya akun? Masuk
            </Link>
          )}
        </div>

        <form
          onSubmit={handleSubmit}
          className="mt-8 rounded-3xl border border-black/[0.06] bg-gold-soft/20 p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)] sm:p-9"
        >
          <div className="grid gap-4 sm:grid-cols-2">
            {!isAuthenticatedMitra && (
              <>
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
              </>
            )}

            <div className="flex flex-col gap-3 sm:col-span-2">
              <span className={labelClass}>Jumlah Voucher</span>
              {settings ? (
                settings.voucher_types.map((type) => (
                  <label key={type.slug} className="flex flex-col gap-1">
                    <span className="text-sm font-bold text-ink/70">{type.name}</span>
                    <input
                      type="number"
                      inputMode="numeric"
                      min={0}
                      max={10000}
                      value={quantities[type.slug] ?? '0'}
                      onChange={(event) =>
                        setQuantities((current) => ({ ...current, [type.slug]: event.target.value }))
                      }
                      className={inputClass}
                    />
                    <span className="text-[11px] font-semibold text-ink/50">
                      {formatRupiah(type.price)} per voucher. Minimal {settings.min_voucher_qty} bila diisi.
                    </span>
                  </label>
                ))
              ) : (
                <p className="text-sm font-semibold text-ink/50">Memuat jenis voucher...</p>
              )}
            </div>

            <div className="rounded-2xl bg-white p-4 shadow-[0_10px_24px_-22px_rgba(17,17,17,0.5)] sm:col-span-2">
              <p className={labelClass}>Rincian</p>
              <ul className="mt-2 space-y-1 text-sm font-semibold text-ink/70">
                {computation?.items.map((item) => (
                  <li key={item.price_category_slug} className="flex justify-between gap-3">
                    <span>
                      {item.name} {item.quantity} × {formatRupiah(item.unit_price)}
                    </span>
                    <span>{formatRupiah(item.quantity * item.unit_price)}</span>
                  </li>
                ))}
                {computation?.items
                  .filter((item) => item.cashback_per_voucher > 0)
                  .map((item) => (
                    <li key={`cashback-${item.price_category_slug}`} className="flex justify-between gap-3 text-[#047857]">
                      <span>
                        Cashback {item.name} {item.quantity} × {formatRupiah(item.cashback_per_voucher)}
                      </span>
                      <span>−{formatRupiah(item.quantity * item.cashback_per_voucher)}</span>
                    </li>
                  ))}
              </ul>
              <div className="mt-2 flex justify-between gap-3 border-t border-black/[0.06] pt-2 text-lg font-black">
                <span>Total</span>
                <span>{formatRupiah(computation?.total ?? 0)}</span>
              </div>
              {computation?.error ? (
                <p className="mt-2 text-xs font-bold text-[#b91c1c]">{computation.error}</p>
              ) : null}
            </div>
          </div>

          <p className="mt-4 rounded-2xl bg-white/70 p-4 text-xs font-semibold leading-5 text-ink/60">
            Setiap jenis voucher minimal {settings?.min_voucher_qty ?? 5} bila dibeli, baik untuk akun Mitra baru maupun
            yang sudah ada. Cashback hanya diberikan untuk jenis yang jumlahnya mencapai minimum cashback yang diatur
            admin. Nomor HP yang sama dengan akun lama memakai PIN akun itu.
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
      </div>

    </div>
  )
}
