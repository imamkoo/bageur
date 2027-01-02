import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { MitraLoginForm } from '../components/MitraLoginForm'
import { VoucherPrintModal } from '../components/VoucherPrintModal'
import { VoucherQr } from '../components/VoucherQr'
import { VoucherScannerModal } from '../components/VoucherScannerModal'
import { ScanQrIcon } from '../components/icons'
import { useMitraSession } from '../hooks/MitraSessionContext'
import type { MitraVoucher } from '../lib/api'
import { BRAND_COLOR, PROGRAM_NAME, TAGLINE } from '../lib/brand'
import { normalizeVoucherCode, voucherStatusLabel } from '../lib/voucher.mjs'

type VoucherFilter = 'semua' | 'tersisa' | 'terpakai'

const VOUCHERS_PER_PAGE = 12
const PRINT_QUANTITY_PRESETS = [10, 25, 50, 100]

function statusBadgeClass(status: string): string {
  switch (status) {
    case 'terbit':
      return 'bg-[#eff6ff] text-[#1d4ed8]'
    case 'terpakai':
      return 'bg-[#ecfdf5] text-[#047857]'
    case 'batal':
      return 'bg-[#fef2f2] text-[#b91c1c]'
    default:
      return 'bg-black/[0.06] text-ink/70'
  }
}

function statusRank(status: string): number {
  if (status === 'tersedia' || status === 'terbit') {
    return 0
  }

  if (status === 'terpakai') {
    return 1
  }

  return 2
}

function formatDateTime(value: string): string {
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

function voucherMeta(voucher: MitraVoucher): string[] {
  const meta: string[] = []

  meta.push(`Jenis ${voucher.price_category_name ?? voucher.price_category_slug ?? 'Reguler'}`)

  if (voucher.amount) {
    meta.push(`Nominal Rp${voucher.amount.toLocaleString('id-ID')}`)
  }

  if (voucher.expired_at) {
    meta.push(`Berlaku s.d. ${formatDateTime(voucher.expired_at)}`)
  }

  if (voucher.used_at) {
    meta.push(`Dipakai ${formatDateTime(voucher.used_at)}`)
  }

  return meta
}

export function MitraPage() {
  const navigate = useNavigate()
  const { identity, isRestoringSession, vouchers, voucherError, isLoadingVouchers, refreshVouchers, logout } = useMitraSession()
  async function handleLogout() {
    await logout()
    // Keluar kembali ke mode peserta, bukan layar masuk Mitra.
    window.location.assign('/')
  }
  const [printVouchers, setPrintVouchers] = useState<MitraVoucher[] | null>(null)
  const [voucherPage, setVoucherPage] = useState(1)
  const [voucherFilter, setVoucherFilter] = useState<VoucherFilter>('semua')
  const [printQuantity, setPrintQuantity] = useState(50)
  const [isScannerOpen, setIsScannerOpen] = useState(false)

  if (isRestoringSession) {
    return (
      <div className="rounded-3xl border border-black/[0.06] bg-white p-10 text-center shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]">
        <p className="text-sm font-bold text-ink/60">Memeriksa sesi Mitra...</p>
      </div>
    )
  }

  if (!identity) {
    return <MitraLoginForm />
  }

  const voucherCounts = vouchers.reduce(
    (counts, voucher) => {
      const rank = statusRank(voucher.status)

      if (rank === 0) {
        counts.available += 1
      } else if (rank === 1) {
        counts.used += 1
      } else {
        counts.inactive += 1
      }

      return counts
    },
    { available: 0, used: 0, inactive: 0 },
  )

  const usedCash = vouchers
    .filter((voucher) => voucher.status === 'terpakai')
    .reduce((sum, voucher) => sum + (voucher.payment ?? voucher.amount ?? 0), 0)

  const filteredVouchers = vouchers.filter((voucher) => {
    if (voucherFilter === 'tersisa') {
      return statusRank(voucher.status) === 0
    }

    if (voucherFilter === 'terpakai') {
      return statusRank(voucher.status) === 1
    }

    return true
  })

  const printCount = Math.min(Math.max(1, printQuantity), Math.max(filteredVouchers.length, 1))

  const totalVoucherPages = Math.max(1, Math.ceil(filteredVouchers.length / VOUCHERS_PER_PAGE))
  const currentPage = Math.min(voucherPage, totalVoucherPages)
  const pagedVouchers = filteredVouchers.slice((currentPage - 1) * VOUCHERS_PER_PAGE, currentPage * VOUCHERS_PER_PAGE)

  function applyFilter(filter: VoucherFilter) {
    setVoucherFilter(filter)
    setVoucherPage(1)
  }

  function setFilteredPrintQuantity(quantity: number) {
    const next = Math.min(Math.max(1, Math.trunc(quantity)), Math.max(filteredVouchers.length, 1))
    setPrintQuantity(next)
    setPrintVouchers(filteredVouchers.slice(0, next))
  }

  function openPrint(vouchersToPrint: MitraVoucher[]) {
    setPrintQuantity(vouchersToPrint.length)
    setPrintVouchers(vouchersToPrint)
  }

  return (
    <div className="space-y-6">
      <section className="rounded-3xl border border-black/[0.06] bg-white p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]">
        <div className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-black/[0.03] px-4 py-3">
          <div>
            <p className="text-[10px] font-black uppercase tracking-[0.14em] text-ink/50">Masuk sebagai</p>
            <p className="mt-0.5 text-sm font-black text-ink">{identity.name ?? 'Mitra'}</p>
            {identity.phone_number ? (
              <p className="text-[11px] font-semibold text-ink/55">{identity.phone_number}</p>
            ) : null}
          </div>
          <div className="flex flex-wrap gap-2">
            <Link
              to="/mitra/peserta"
              className="rounded-full border border-black/10 px-3 py-1.5 text-xs font-bold text-ink/70 transition hover:bg-black/[0.06]"
            >
              Peserta saya
            </Link>
            <Link
              to="/mitra/akun"
              className="rounded-full border border-black/10 px-3 py-1.5 text-xs font-bold text-ink/70 transition hover:bg-black/[0.06]"
            >
              Akun
            </Link>
            <button
              type="button"
              onClick={() => void handleLogout()}
              className="rounded-full border border-[#b91c1c]/25 px-3 py-1.5 text-xs font-black text-[#b91c1c] transition hover:bg-[#fef2f2]"
            >
              Keluar
            </button>
          </div>
        </div>

        <Link
          to="/mitra/checkout"
          className="flex items-center justify-between gap-3 rounded-2xl bg-brand px-5 py-4 text-white shadow-[0_18px_40px_-18px_rgba(0,0,0,0.55)] transition hover:bg-brand-dark"
        >
          <span>
            <span className="block text-base font-black">Beli voucher</span>
            <span className="block text-[11px] font-semibold text-white/75">
              Tambah voucher untuk mendaftarkan peserta
            </span>
          </span>
          <span className="text-xl leading-none">→</span>
        </Link>

        <div className="mt-5 grid gap-3 sm:grid-cols-3">
          <button
            type="button"
            onClick={() => applyFilter(voucherFilter === 'tersisa' ? 'semua' : 'tersisa')}
            aria-pressed={voucherFilter === 'tersisa'}
            className={`rounded-2xl bg-[#ecfdf5] p-4 text-left transition ${
              voucherFilter === 'tersisa' ? 'ring-2 ring-[#047857] ring-offset-2' : 'hover:brightness-95'
            }`}
          >
            <p className="text-[11px] font-black uppercase tracking-[0.12em] text-[#047857]">Voucher Tersisa</p>
            <p className="mt-1 text-2xl font-black text-ink">{voucherCounts.available}</p>
            <p className="text-[11px] font-semibold text-ink/50">
              {voucherFilter === 'tersisa' ? 'Filter aktif — ketuk lagi untuk semua' : 'Ketuk untuk filter tersisa'}
            </p>
          </button>
          <button
            type="button"
            onClick={() => applyFilter(voucherFilter === 'terpakai' ? 'semua' : 'terpakai')}
            aria-pressed={voucherFilter === 'terpakai'}
            className={`rounded-2xl bg-black/[0.05] p-4 text-left transition ${
              voucherFilter === 'terpakai' ? 'ring-2 ring-ink ring-offset-2' : 'hover:bg-black/[0.08]'
            }`}
          >
            <p className="text-[11px] font-black uppercase tracking-[0.12em] text-ink/60">Voucher Terpakai</p>
            <p className="mt-1 text-2xl font-black text-ink">{voucherCounts.used}</p>
            <p className="text-[11px] font-semibold text-ink/50">
              {voucherFilter === 'terpakai' ? 'Filter aktif — ketuk lagi untuk semua' : 'Ketuk untuk filter terpakai'}
            </p>
          </button>
          <div className="rounded-2xl bg-gold-soft/30 p-4">
            <p className="text-[11px] font-black uppercase tracking-[0.12em] text-gold-deep">Uang Tunai</p>
            <p className="mt-1 text-2xl font-black text-ink">Rp {usedCash.toLocaleString('id-ID')}</p>
            <p className="text-[11px] font-semibold text-ink/50">Dari voucher terpakai</p>
          </div>
        </div>

        <div className="mt-5 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="text-sm font-black uppercase tracking-[0.14em] text-ink/60">
              Voucher saya
              {voucherFilter !== 'semua' ? (
                <span className="ml-2 text-[11px] font-black text-brand">
                  ({voucherFilter === 'tersisa' ? 'Tersisa' : 'Terpakai'})
                </span>
              ) : null}
            </h2>
            <p className="mt-0.5 text-[11px] font-semibold text-ink/45">
              {filteredVouchers.length} voucher ditampilkan
            </p>
          </div>
          <div className="flex flex-wrap gap-2">
            <button
              type="button"
              onClick={() => openPrint(filteredVouchers.slice(0, printCount))}
              disabled={filteredVouchers.length === 0}
              className="rounded-full bg-brand px-3 py-1.5 text-xs font-black text-white transition hover:bg-brand-dark disabled:opacity-50"
            >
              Cetak ({printCount})
            </button>
            <button
              type="button"
              onClick={() => void refreshVouchers()}
              disabled={isLoadingVouchers}
              className="rounded-full border border-black/10 px-3 py-1.5 text-xs font-bold text-ink/70 transition hover:bg-black/[0.04] disabled:opacity-50"
            >
              {isLoadingVouchers ? 'Memuat...' : 'Muat ulang'}
            </button>
          </div>
        </div>

        <div className="mt-4 grid grid-cols-2 gap-3">
          <button
            type="button"
            onClick={() => navigate('/mitra/daftar')}
            className="flex min-h-12 items-center justify-center gap-2 rounded-2xl bg-brand px-3 py-3 text-sm font-black text-white shadow-[0_18px_40px_-18px_rgba(0,0,0,0.55)] transition hover:bg-brand-dark"
          >
            Tambah peserta
            <span className="text-base leading-none">→</span>
          </button>

          <button
            type="button"
            onClick={() => setIsScannerOpen(true)}
            className="flex min-h-12 items-center justify-center gap-2 rounded-2xl border-2 border-brand bg-white px-3 py-3 text-sm font-black text-brand shadow-[0_14px_32px_-20px_rgba(0,0,0,0.45)] transition hover:bg-brand hover:text-white"
          >
            <ScanQrIcon className="h-4.5 w-4.5" />
            Scan voucher
          </button>
        </div>

        <div className="mt-3 flex flex-wrap gap-2">
          <button
            type="button"
            onClick={() => applyFilter(voucherFilter === 'tersisa' ? 'semua' : 'tersisa')}
            aria-pressed={voucherFilter === 'tersisa'}
            className={`rounded-full px-3 py-1.5 text-[11px] font-black uppercase transition ${
              voucherFilter === 'tersisa'
                ? 'bg-[#047857] text-white'
                : 'bg-[#ecfdf5] text-[#047857] hover:brightness-95'
            }`}
          >
            Tersedia {voucherCounts.available}
          </button>
          <button
            type="button"
            onClick={() => applyFilter(voucherFilter === 'terpakai' ? 'semua' : 'terpakai')}
            aria-pressed={voucherFilter === 'terpakai'}
            className={`rounded-full px-3 py-1.5 text-[11px] font-black uppercase transition ${
              voucherFilter === 'terpakai'
                ? 'bg-ink text-white'
                : 'bg-black/[0.06] text-ink/70 hover:bg-black/[0.1]'
            }`}
          >
            Terpakai {voucherCounts.used}
          </button>
          {voucherCounts.inactive > 0 ? (
            <span className="rounded-full bg-[#fef2f2] px-3 py-1.5 text-[11px] font-black uppercase text-[#b91c1c]">
              Tidak aktif {voucherCounts.inactive}
            </span>
          ) : null}
          {voucherFilter !== 'semua' ? (
            <button
              type="button"
              onClick={() => applyFilter('semua')}
              className="rounded-full border border-black/10 px-3 py-1.5 text-[11px] font-black uppercase text-ink/60 transition hover:bg-black/[0.04]"
            >
              Semua {vouchers.length}
            </button>
          ) : null}
        </div>

        {filteredVouchers.length > 0 ? (
          <div className="mt-3 flex flex-wrap items-center gap-2">
            <span className="text-[11px] font-black uppercase tracking-[0.12em] text-ink/50">Jumlah cetak</span>
            {PRINT_QUANTITY_PRESETS.filter((preset) => preset < filteredVouchers.length).map((preset) => (
              <button
                key={preset}
                type="button"
                onClick={() => setPrintQuantity(preset)}
                className={`rounded-full px-3 py-1 text-[11px] font-black transition ${
                  printCount === preset
                    ? 'bg-brand text-white'
                    : 'border border-black/10 text-ink/70 hover:bg-black/[0.04]'
                }`}
              >
                {preset}
              </button>
            ))}
            <button
              type="button"
              onClick={() => setPrintQuantity(filteredVouchers.length)}
              className={`rounded-full px-3 py-1 text-[11px] font-black transition ${
                printCount === filteredVouchers.length
                  ? 'bg-brand text-white'
                  : 'border border-black/10 text-ink/70 hover:bg-black/[0.04]'
              }`}
            >
              Semua ({filteredVouchers.length})
            </button>
            <input
              type="number"
              inputMode="numeric"
              min={1}
              max={filteredVouchers.length}
              value={printCount}
              onChange={(event) => {
                const next = Number(event.target.value)
                if (!Number.isNaN(next) && next >= 1) {
                  setPrintQuantity(Math.min(Math.trunc(next), filteredVouchers.length))
                }
              }}
              aria-label="Jumlah voucher yang dicetak"
              className="w-20 rounded-xl border border-black/10 bg-white px-3 py-1 text-xs font-black text-ink focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/20"
            />
          </div>
        ) : null}

        {voucherError ? <p className="mt-3 rounded-2xl bg-[#fef2f2] p-4 text-sm font-bold text-[#b91c1c]">{voucherError}</p> : null}

        {vouchers.length === 0 && !voucherError && !isLoadingVouchers ? (
          <p className="mt-3 text-sm font-medium text-ink/55">Belum ada voucher yang ditugaskan ke Anda.</p>
        ) : filteredVouchers.length === 0 && !isLoadingVouchers ? (
          <p className="mt-3 text-sm font-medium text-ink/55">Tidak ada voucher untuk filter ini.</p>
        ) : (
          <>
            <div className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
              {pagedVouchers.map((voucher) => {
                const isUsed = voucher.status === 'terpakai'

                return (
                  <div
                    key={voucher.code}
                    className={`relative flex flex-col rounded-2xl border border-black/[0.08] bg-white p-3.5 shadow-[0_10px_24px_-22px_rgba(17,17,17,0.5)] ${
                      isUsed ? 'bg-black/[0.03]' : ''
                    }`}
                  >
                    <div className={`flex flex-1 flex-col ${isUsed ? 'pointer-events-none opacity-60 grayscale' : ''}`}>
                      <div className="flex flex-col gap-1.5">
                        <p className="break-all font-mono text-sm font-black tracking-[0.08em] text-ink sm:text-base">
                          {voucher.code}
                        </p>
                        <span className={`self-start whitespace-nowrap rounded-full px-2.5 py-0.5 text-[9px] font-black uppercase leading-none sm:text-[10px] ${statusBadgeClass(voucher.status)}`}>
                          {voucherStatusLabel(voucher.status)}
                        </span>
                        <span className="self-start whitespace-nowrap rounded-full bg-brand/10 px-2.5 py-0.5 text-[9px] font-black uppercase leading-none text-brand sm:text-[10px]">
                          {voucher.price_category_name ?? voucher.price_category_slug ?? 'Reguler'}
                        </span>
                      </div>
                      <div className="relative mt-3 flex justify-center">
                        <VoucherQr code={voucher.code} className="h-28 w-28 rounded-lg bg-white p-1" />
                        {isUsed ? (
                          <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
                            <span className="inline-flex items-center justify-center whitespace-nowrap rounded-full bg-white px-3 py-1.5 text-center text-[9px] font-black uppercase leading-none tracking-normal text-ink shadow-md">
                              Sudah terpakai
                            </span>
                          </div>
                        ) : null}
                      </div>
                      <p className="mt-1 text-center text-[9px] font-bold uppercase tracking-[0.12em] text-ink/35">Scan kode</p>
                      {voucherMeta(voucher).length > 0 ? (
                        <p className="mt-2 text-center text-[10px] font-semibold leading-4 text-ink/55 sm:text-[11px]">{voucherMeta(voucher).join(' · ')}</p>
                      ) : null}
                    </div>
                    <button
                      type="button"
                      onClick={() => openPrint([voucher])}
                      disabled={isUsed}
                      aria-disabled={isUsed}
                      className="mt-3 w-full rounded-full border border-black/10 px-3 py-1.5 text-[11px] font-black text-ink/70 transition hover:bg-black/[0.04] disabled:cursor-not-allowed disabled:opacity-40"
                    >
                      Cetak
                    </button>
                  </div>
                )
              })}
            </div>

            {totalVoucherPages > 1 ? (
              <div className="mt-4 flex items-center justify-between gap-3">
                <button
                  type="button"
                  onClick={() => setVoucherPage((page) => Math.max(1, page - 1))}
                  disabled={currentPage <= 1}
                  className="rounded-full border border-black/10 px-4 py-1.5 text-xs font-black text-ink/70 transition hover:bg-black/[0.04] disabled:opacity-40"
                >
                  ← Sebelumnya
                </button>
                <p className="text-xs font-bold text-ink/60">
                  Halaman {currentPage} dari {totalVoucherPages}
                </p>
                <button
                  type="button"
                  onClick={() => setVoucherPage((page) => Math.min(totalVoucherPages, page + 1))}
                  disabled={currentPage >= totalVoucherPages}
                  className="rounded-full border border-black/10 px-4 py-1.5 text-xs font-black text-ink/70 transition hover:bg-black/[0.04] disabled:opacity-40"
                >
                  Berikutnya →
                </button>
              </div>
            ) : null}
          </>
        )}
      </section>

      {printVouchers ? (
        <VoucherPrintModal
          vouchers={printVouchers}
          programName={PROGRAM_NAME}
          brandColor={BRAND_COLOR}
          tagline={TAGLINE}
          mitraName={identity?.name ?? undefined}
          totalAvailable={filteredVouchers.length}
          onQuantityChange={setFilteredPrintQuantity}
          onClose={() => setPrintVouchers(null)}
        />
      ) : null}

      {isScannerOpen ? (
        <VoucherScannerModal
          onScan={(code) => {
            setIsScannerOpen(false)
            navigate('/mitra/daftar', { state: { prefillCode: normalizeVoucherCode(code) } })
          }}
          onClose={() => setIsScannerOpen(false)}
        />
      ) : null}
    </div>
  )
}
