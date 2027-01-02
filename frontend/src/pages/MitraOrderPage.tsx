import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { VoucherPrintModal } from '../components/VoucherPrintModal'
import { VoucherQr } from '../components/VoucherQr'
import {
  ApiError,
  createVoucherOrderSnapToken,
  getVoucherOrder,
  syncVoucherOrder,
  type MitraVoucher,
  type VoucherOrder,
  type VoucherOrderStatus,
} from '../lib/api'
import { BRAND_COLOR, PROGRAM_NAME, TAGLINE } from '../lib/brand'
import { openMidtransSnap } from '../lib/midtransSnap'
import { usePaymentCountdown } from '../hooks/usePaymentCountdown'

const STATUS_LABEL: Record<VoucherOrderStatus, string> = {
  menunggu: 'Menunggu pembayaran',
  lunas: 'Lunas',
  gagal: 'Gagal',
  kedaluwarsa: 'Kedaluwarsa',
}

const STATUS_BADGE_CLASS: Record<VoucherOrderStatus, string> = {
  menunggu: 'bg-[#fffbeb] text-[#b45309]',
  lunas: 'bg-[#ecfdf5] text-[#047857]',
  gagal: 'bg-[#fef2f2] text-[#b91c1c]',
  kedaluwarsa: 'bg-black/[0.06] text-ink/60',
}

function formatRupiah(value: number): string {
  return `Rp ${value.toLocaleString('id-ID')}`
}

function formatDateTime(value?: string | null): string {
  if (!value) {
    return '-'
  }

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return value
  }

  return date.toLocaleString('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

export function MitraOrderPage() {
  const { kode = '' } = useParams<{ kode: string }>()
  const [order, setOrder] = useState<VoucherOrder | null>(null)
  const [isLoading, setIsLoading] = useState(true)
  const [notFound, setNotFound] = useState(false)
  const [loadError, setLoadError] = useState('')
  const [isSyncing, setIsSyncing] = useState(false)
  const [syncNote, setSyncNote] = useState('')
  const [isPaying, setIsPaying] = useState(false)
  const [payError, setPayError] = useState('')
  const [printVouchers, setPrintVouchers] = useState<MitraVoucher[] | null>(null)
  const countdown = usePaymentCountdown(order?.expires_at, order?.created_at)
  const isExpired = order?.status === 'menunggu' && countdown.expired

  useEffect(() => {
    let active = true

    async function fetchOrder() {
      try {
        const data = await getVoucherOrder(kode)

        if (!active) {
          return
        }

        setOrder(data)
        setNotFound(false)
        setLoadError('')
      } catch (error) {
        if (!active) {
          return
        }

        if (error instanceof ApiError && error.status === 404) {
          setNotFound(true)
        } else {
          setLoadError(error instanceof Error ? error.message : 'Pesanan belum dapat dimuat.')
        }
      } finally {
        if (active) {
          setIsLoading(false)
        }
      }
    }

    void fetchOrder()

    return () => {
      active = false
    }
  }, [kode])

  // Selama menunggu bayar, status ditarik ulang berkala; berhenti setelah final.
  useEffect(() => {
    if (order?.status !== 'menunggu') {
      return
    }

    const timer = window.setInterval(() => {
      getVoucherOrder(kode)
        .then((data) => setOrder(data))
        .catch(() => {
          // Abaikan gangguan sementara; tombol cek status tetap tersedia.
        })
    }, 6000)

    return () => window.clearInterval(timer)
  }, [order?.status, kode])

  async function reload() {
    setIsLoading(true)

    try {
      const data = await getVoucherOrder(kode)
      setOrder(data)
      setNotFound(false)
      setLoadError('')
    } catch (error) {
      if (error instanceof ApiError && error.status === 404) {
        setNotFound(true)
      } else {
        setLoadError(error instanceof Error ? error.message : 'Pesanan belum dapat dimuat.')
      }
    } finally {
      setIsLoading(false)
    }
  }

  async function handleSync() {
    setIsSyncing(true)
    setSyncNote('')

    try {
      const updated = await syncVoucherOrder(kode)
      setOrder(updated)

      if (updated.status === 'menunggu') {
        setSyncNote('Pembayaran belum tercatat di gateway. Jika baru membayar, tunggu beberapa saat lalu cek lagi.')
      }
    } catch (error) {
      setSyncNote(error instanceof Error ? error.message : 'Status pembayaran belum dapat diperiksa. Coba lagi.')
    } finally {
      setIsSyncing(false)
    }
  }

  async function handlePay() {
    setIsPaying(true)
    setPayError('')

    try {
      const token = await createVoucherOrderSnapToken(kode)
      await openMidtransSnap(token.snap_token, token.client_key, token.is_production, {
        onClose: () => {
          void reload()
        },
      })
    } catch (error) {
      setPayError(error instanceof Error ? error.message : 'Halaman pembayaran belum dapat dibuka. Coba lagi.')
    } finally {
      setIsPaying(false)
    }
  }

  function openPrint() {
    if (!order?.vouchers?.length) {
      return
    }

    setPrintVouchers(
      order.vouchers.map((voucher) => {
        const item = order.items.find((line) => line.price_category_slug === voucher.price_category_slug)

        return {
          code: voucher.code,
          status: voucher.status,
          amount: item?.unit_price ?? 0,
          price_category_slug: voucher.price_category_slug,
          price_category_name: voucher.price_category_name ?? item?.name,
          expired_at: voucher.expired_at ?? null,
          used_at: voucher.used_at ?? null,
          payment: voucher.payment ?? null,
        }
      }),
    )
  }

  return (
    <div className="text-ink">
      <div>
        <Link to="/mitra" className="text-xs font-black uppercase tracking-[0.14em] text-brand underline">
          ← Kembali ke Mitra
        </Link>

        {isLoading ? (
          <div className="mt-8 flex items-center gap-3 rounded-3xl border border-black/[0.06] bg-white p-6" role="status">
            <span className="h-6 w-6 rounded-full border-2 border-primary/20 border-t-brand motion-safe:animate-spin" />
            <p className="text-sm font-bold text-ink/60">Memuat pesanan...</p>
          </div>
        ) : notFound ? (
          <section className="mt-8 rounded-3xl border border-black/[0.06] bg-white p-6 text-center shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)] sm:p-9">
            <h1 className="text-2xl font-black tracking-[-0.04em]">Pesanan tidak ditemukan</h1>
            <p className="mt-2 text-sm font-medium text-ink/60">
              Periksa kembali kode pesanan Anda, atau buat pesanan baru.
            </p>
            <Link
              to="/mitra/checkout"
              className="mt-6 inline-block rounded-full bg-brand px-6 py-3 text-sm font-black text-white transition hover:bg-brand-dark"
            >
              Beli voucher
            </Link>
          </section>
        ) : loadError ? (
          <section className="mt-8 rounded-3xl border border-black/[0.06] bg-white p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)] sm:p-9">
            <h1 className="text-2xl font-black tracking-[-0.04em]">Pesanan gagal dimuat</h1>
            <p className="mt-2 text-sm font-medium text-ink/60">{loadError}</p>
            <button
              type="button"
              onClick={() => void reload()}
              className="mt-6 rounded-full bg-brand px-6 py-3 text-sm font-black text-white transition hover:bg-brand-dark"
            >
              Coba lagi
            </button>
          </section>
        ) : order ? (
          <div className="mt-6 space-y-5">
            <section className="rounded-3xl border border-black/[0.06] bg-white p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)] sm:p-8">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <p className="text-xs font-black uppercase tracking-[0.14em] text-ink/50">Kode pesanan</p>
                  <p className="mt-1 font-mono text-xl font-black tracking-[0.08em]">{order.order_code}</p>
                  <p className="mt-1 text-xs font-semibold text-ink/50">Dibuat {formatDateTime(order.created_at)}</p>
                </div>
                <span
                  className={`rounded-full px-3 py-1.5 text-[11px] font-black uppercase tracking-[0.12em] ${
                    isExpired ? STATUS_BADGE_CLASS.kedaluwarsa : STATUS_BADGE_CLASS[order.status]
                  }`}
                >
                  {isExpired ? STATUS_LABEL.kedaluwarsa : STATUS_LABEL[order.status]}
                </span>
              </div>

              <div className="mt-5 rounded-2xl bg-black/[0.03] p-4 text-sm font-semibold text-ink/70">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <p className="text-[11px] font-black uppercase tracking-[0.12em] text-ink/45">Rincian voucher</p>
                  <p className="text-[11px] font-black uppercase tracking-[0.12em] text-ink/45">{order.quantity} voucher</p>
                </div>
                <ul className="mt-3 space-y-2">
                  {order.items.map((item) => (
                    <li
                      key={item.price_category_slug}
                      className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 border-b border-black/[0.06] pb-2 last:border-0 last:pb-0"
                    >
                      <div className="min-w-0">
                        <p className="font-black text-ink">{item.name ?? item.price_category_slug}</p>
                        <p className="text-xs font-semibold text-ink/50">
                          {item.quantity} × {formatRupiah(item.unit_price)}
                        </p>
                        {item.cashback_per_voucher > 0 ? (
                          <p className="text-xs font-semibold text-[#047857]">
                            −{formatRupiah(item.cashback_per_voucher * item.quantity)} cashback
                          </p>
                        ) : null}
                      </div>
                      <p className="font-black text-ink">{formatRupiah(item.subtotal)}</p>
                    </li>
                  ))}
                </ul>
                <div className="mt-3 flex justify-between gap-3 border-t border-black/[0.08] pt-3 text-base font-black text-ink">
                  <span>Total bayar</span>
                  <span>{formatRupiah(order.total_amount)}</span>
                </div>
              </div>

              {order.status === 'menunggu' && !isExpired ? (
                <div className="mt-5 rounded-2xl bg-[#fffbeb] p-4">
                  <p className="text-sm font-black text-[#b45309]">Selesaikan pembayaran</p>
                  <p className="mt-1 text-xs font-semibold leading-5 text-ink/60">
                    Voucher terbit otomatis begitu pembayaran diterima. Batas bayar {formatDateTime(order.expires_at)}
                    {countdown.label ? (
                      <>
                        {' · '}
                        <span
                          className={
                            countdown.tone === 'urgent' ? 'font-black text-[#b91c1c]' : 'font-black text-[#b45309]'
                          }
                        >
                          sisa {countdown.label}
                        </span>
                      </>
                    ) : null}
                    .
                  </p>

                  {syncNote ? (
                    <p className="mt-3 rounded-xl bg-white p-3 text-xs font-bold text-ink/70">{syncNote}</p>
                  ) : null}
                  {payError ? (
                    <p className="mt-3 rounded-xl bg-[#fef2f2] p-3 text-xs font-bold text-[#b91c1c]">{payError}</p>
                  ) : null}

                  <div className="mt-4 flex flex-col gap-2 sm:flex-row">
                    <button
                      type="button"
                      onClick={() => void handlePay()}
                      disabled={isPaying}
                      className="flex-1 rounded-full bg-brand px-5 py-3 text-sm font-black text-white transition hover:bg-brand-dark disabled:cursor-not-allowed disabled:opacity-50"
                    >
                      {isPaying ? 'Membuka...' : 'Bayar sekarang'}
                    </button>
                    <button
                      type="button"
                      onClick={() => void handleSync()}
                      disabled={isSyncing}
                      className="flex-1 rounded-full border border-brand px-5 py-3 text-sm font-black text-brand transition hover:bg-brand hover:text-white disabled:cursor-not-allowed disabled:opacity-50"
                    >
                      {isSyncing ? 'Memeriksa...' : 'Cek status pembayaran'}
                    </button>
                  </div>
                </div>
              ) : null}

              {order.status === 'lunas' ? (
                <div className="mt-5 rounded-2xl bg-[#ecfdf5] p-4">
                  <p className="text-sm font-black text-[#047857]">Pembayaran diterima</p>
                  <p className="mt-1 text-xs font-semibold leading-5 text-ink/60">
                    {order.quantity} voucher sudah masuk ke akun Mitra Anda.
                    {order.paid_at ? ` Dibayar ${formatDateTime(order.paid_at)}.` : ''}
                  </p>
                </div>
              ) : null}

              {isExpired || order.status === 'gagal' || order.status === 'kedaluwarsa' ? (
                <div className="mt-5 rounded-2xl bg-[#fef2f2] p-4">
                  <p className="text-sm font-black text-[#b91c1c]">Pesanan tidak dilanjutkan</p>
                  <p className="mt-1 text-xs font-semibold leading-5 text-ink/60">
                    Tidak ada voucher yang diterbitkan. Silakan buat pesanan baru.
                  </p>
                  <Link
                    to="/mitra/checkout"
                    className="mt-3 inline-block rounded-full bg-brand px-5 py-2.5 text-xs font-black text-white transition hover:bg-brand-dark"
                  >
                    Beli voucher lagi
                  </Link>
                </div>
              ) : null}
            </section>

            {order.status === 'lunas' && order.vouchers?.length ? (
              <section className="rounded-3xl border border-black/[0.06] bg-white p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)] sm:p-8">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <h2 className="text-sm font-black uppercase tracking-[0.14em] text-ink/60">Voucher Anda</h2>
                  <button
                    type="button"
                    onClick={openPrint}
                    className="rounded-full bg-brand px-4 py-2 text-xs font-black text-white transition hover:bg-brand-dark"
                  >
                    Cetak semua ({order.vouchers.length})
                  </button>
                </div>

                <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                  {order.vouchers.map((voucher) => (
                    <div
                      key={voucher.code}
                      className="flex flex-col items-center rounded-2xl border border-black/[0.08] bg-white p-3 text-center shadow-[0_10px_24px_-22px_rgba(17,17,17,0.5)]"
                    >
                      <p className="font-mono text-sm font-black tracking-[0.12em]">{voucher.code}</p>
                      <div className="mt-2">
                        <VoucherQr code={voucher.code} className="h-24 w-24 rounded-lg bg-white p-1" />
                      </div>
                      <div className="mt-2 flex flex-wrap items-center justify-center gap-1">
                        <span className="rounded-full bg-brand/10 px-2.5 py-0.5 text-[10px] font-black uppercase text-brand">
                          {order.items.find((line) => line.price_category_slug === voucher.price_category_slug)?.name ??
                            voucher.price_category_slug ??
                            'Reguler'}
                        </span>
                        <span className="rounded-full bg-black/[0.05] px-2.5 py-0.5 text-[10px] font-black uppercase text-ink/60">
                          {voucher.status}
                        </span>
                      </div>
                    </div>
                  ))}
                </div>
              </section>
            ) : null}
          </div>
        ) : null}
      </div>

      {printVouchers ? (
        <VoucherPrintModal
          vouchers={printVouchers}
          programName={PROGRAM_NAME}
          brandColor={BRAND_COLOR}
          tagline={TAGLINE}
          onClose={() => setPrintVouchers(null)}
        />
      ) : null}

    </div>
  )
}
