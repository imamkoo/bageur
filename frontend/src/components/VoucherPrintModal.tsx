import { memo } from 'react'
import { VoucherQr } from './VoucherQr'
import type { MitraVoucher } from '../lib/api'

function formatRupiah(value: number): string {
  return `Rp ${value.toLocaleString('id-ID')}`
}

function formatExpiry(value: string): string {
  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return value
  }

  return date.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
}

const QUANTITY_PRESETS = [10, 25, 50, 100]

/**
 * Jumlah voucher per lembar A4: grid 5 kolom x 4 baris = 20 voucher.
 * A4 landscape (297x210mm) dengan margin @page 8mm menyisakan area cetak
 * 281x194mm. Dengan tinggi 4 baris ± 45mm, layout tetap muat satu lembar
 * walau Chrome Print Preview menambahkan header/footer; sebelumnya A4
 * portrait 5 baris membuat baris ke-5 terpotong ke halaman berikutnya.
 */
export const VOUCHERS_PER_A4 = 20

type Props = {
  vouchers: MitraVoucher[]
  programName: string
  brandColor: string
  tagline?: string
  mitraName?: string
  totalAvailable?: number
  onQuantityChange?: (quantity: number) => void
  onClose: () => void
}

export const VoucherPrintModal = memo(function VoucherPrintModal({
  vouchers,
  programName,
  brandColor,
  tagline,
  mitraName,
  totalAvailable,
  onQuantityChange,
  onClose,
}: Props) {
  const maxQuantity = Math.max(totalAvailable ?? vouchers.length, 1)
  const showQuantityControl = Boolean(onQuantityChange) && maxQuantity > 1
  const sheetCount = Math.max(1, Math.ceil(vouchers.length / VOUCHERS_PER_A4))

  function applyQuantity(rawValue: number) {
    if (!onQuantityChange || Number.isNaN(rawValue)) {
      return
    }

    onQuantityChange(Math.min(Math.max(1, Math.trunc(rawValue)), maxQuantity))
  }

  return (
    <div
      className="vp-dialog fixed inset-0 z-[70] overflow-y-auto bg-black/50 p-4 pt-[calc(var(--app-safe-top)+1rem)] pb-[calc(var(--app-safe-bottom)+1rem)] sm:p-8"
      role="dialog"
      aria-modal="true"
      aria-label="Cetak voucher"
    >
      {/* Area gelap di luar lembar: klik untuk menutup popup. */}
      <div
        aria-hidden="true"
        onClick={onClose}
        className="vp-no-print absolute inset-0"
      />
      <style>{`
        @page {
          size: A4 landscape;
          margin: 8mm;
        }
        @media print {
          html, body { background: #fff !important; }
          body * { visibility: hidden; }
          .vp-dialog { position: static !important; overflow: visible !important; background: #fff !important; padding: 0 !important; }
          .vp-print-area, .vp-print-area * { visibility: visible; }
          .vp-print-area { position: absolute; inset: 0; margin: 0; max-width: none; width: 100%; box-shadow: none; border-radius: 0; padding: 0; background: #fff; }
          .vp-no-print { display: none !important; }
          .vp-sheets { margin: 0 !important; }
          .vp-sheet {
            break-after: page;
            page-break-after: always;
            border: 0 !important;
            border-radius: 0 !important;
            padding: 0 !important;
            margin: 0 !important;
            background: #fff !important;
          }
          .vp-sheet:last-child { break-after: auto; page-break-after: auto; }
          .vp-grid {
            display: grid !important;
            grid-template-columns: repeat(5, 1fr) !important;
            grid-template-rows: repeat(4, 1fr) !important;
            gap: 2mm !important;
            height: 193mm !important;
          }
          .vp-card {
            break-inside: avoid;
            page-break-inside: avoid;
            height: auto !important;
            min-height: 0 !important;
            overflow: hidden !important;
            border-width: 0.4mm !important;
            border-radius: 2.5mm !important;
            padding: 2mm !important;
          }
          .vp-qr { width: 22mm !important; height: 22mm !important; }
          .vp-code { font-size: 13pt !important; letter-spacing: 0.12em !important; }
          .vp-program { font-size: 5.2pt !important; }
          .vp-tagline { font-size: 4pt !important; }
          .vp-meta { font-size: 5pt !important; line-height: 1.2 !important; }
          .vp-qr-label { font-size: 4pt !important; }
          .vp-accent { width: 1mm !important; }
        }
      `}</style>

      <div className="vp-print-area relative mx-auto w-full max-w-4xl rounded-3xl bg-white p-6 shadow-2xl sm:p-8">
        <div className="vp-no-print flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="text-lg font-black tracking-[-0.03em]">Cetak voucher</h2>
            <p className="text-xs font-semibold text-ink/55">
              {vouchers.length} voucher siap dicetak · {sheetCount} lembar A4 ({VOUCHERS_PER_A4} voucher/lembar)
            </p>
          </div>
          <div className="flex gap-2">
            <button
              type="button"
              onClick={() => window.print()}
              className="rounded-full bg-brand px-5 py-2.5 text-xs font-black text-white transition hover:bg-brand-dark"
            >
              Cetak / Simpan PDF
            </button>
            <button
              type="button"
              onClick={onClose}
              className="rounded-full border border-black/10 px-5 py-2.5 text-xs font-black text-ink/70 transition hover:bg-black/[0.04]"
            >
              Tutup
            </button>
          </div>
        </div>

        {showQuantityControl ? (
          <div className="vp-no-print mt-4 flex flex-wrap items-center gap-2 border-t border-black/[0.06] pt-4">
            <span className="text-[11px] font-black uppercase tracking-[0.12em] text-ink/50">Jumlah cetak</span>
            <input
              type="number"
              inputMode="numeric"
              min={1}
              max={maxQuantity}
              value={vouchers.length}
              onChange={(event) => applyQuantity(Number(event.target.value))}
              aria-label="Jumlah voucher yang dicetak"
              className="w-20 rounded-xl border border-black/10 bg-white px-3 py-1.5 text-sm font-black text-ink focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/20"
            />
            {QUANTITY_PRESETS.filter((preset) => preset < maxQuantity).map((preset) => (
              <button
                key={preset}
                type="button"
                onClick={() => applyQuantity(preset)}
                className={`rounded-full px-3 py-1.5 text-[11px] font-black transition ${
                  vouchers.length === preset
                    ? 'bg-brand text-white'
                    : 'border border-black/10 text-ink/70 hover:bg-black/[0.04]'
                }`}
              >
                {preset}
              </button>
            ))}
            <button
              type="button"
              onClick={() => applyQuantity(maxQuantity)}
              className={`rounded-full px-3 py-1.5 text-[11px] font-black transition ${
                vouchers.length === maxQuantity
                  ? 'bg-brand text-white'
                  : 'border border-black/10 text-ink/70 hover:bg-black/[0.04]'
              }`}
            >
              Semua ({maxQuantity})
            </button>
          </div>
        ) : null}

        <div className="vp-sheets mt-5 space-y-5">
          {Array.from({ length: sheetCount }, (_, sheetIndex) => {
            const sheetVouchers = vouchers.slice(sheetIndex * VOUCHERS_PER_A4, (sheetIndex + 1) * VOUCHERS_PER_A4)

            return (
              <div
                key={sheetIndex}
                className="vp-sheet rounded-2xl border border-dashed border-black/15 bg-white p-3"
              >
                <p className="vp-no-print mb-2 text-[10px] font-black uppercase tracking-[0.14em] text-ink/40">
                  Lembar {sheetIndex + 1} · {sheetVouchers.length} voucher
                </p>
                <div className="vp-grid grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                  {sheetVouchers.map((voucher) => (
                    <div
                      key={voucher.code}
                      className="vp-card relative flex min-w-0 flex-col overflow-hidden rounded-xl border-2 bg-[#fffdf8] p-2.5"
                      style={{ borderColor: brandColor }}
                    >
                      <div
                        className="vp-accent absolute left-0 top-0 h-full w-1"
                        style={{ background: brandColor }}
                      />
                      <div className="pl-1.5">
                        <p
                          className="vp-program text-[8px] font-black uppercase leading-tight tracking-[0.14em]"
                          style={{ color: brandColor }}
                        >
                          {programName}
                        </p>
                        {tagline ? (
                          <p className="vp-tagline truncate text-[7px] font-bold uppercase leading-tight tracking-[0.08em] text-ink/45">
                            {tagline}
                          </p>
                        ) : null}
                        <p className="vp-code mt-1 truncate font-mono text-base font-black tracking-[0.14em] text-ink">
                          {voucher.code}
                        </p>
                      </div>

                      <div className="mt-1.5 flex flex-1 items-end justify-between gap-1.5">
                        <div className="vp-meta min-w-0 text-[8px] font-semibold leading-[1.3] text-ink/65">
                          {voucher.amount ? <p className="truncate">{formatRupiah(voucher.amount)}</p> : null}
                          {voucher.price_category_name ?? voucher.price_category_slug ? (
                            <p className="truncate">
                              {voucher.price_category_name ?? voucher.price_category_slug}
                            </p>
                          ) : null}
                          {voucher.expired_at ? (
                            <p className="truncate">s.d. {formatExpiry(voucher.expired_at)}</p>
                          ) : null}
                          {mitraName ? <p className="truncate">{mitraName}</p> : null}
                        </div>
                        <div className="flex shrink-0 flex-col items-center gap-0.5">
                          <VoucherQr code={voucher.code} className="vp-qr h-24 w-24 rounded bg-white p-0.5" />
                          <p className="vp-qr-label text-[7px] font-bold uppercase tracking-[0.1em] text-ink/45">
                            Scan
                          </p>
                        </div>
                      </div>
                    </div>
                  ))}
                </div>
              </div>
            )
          })}
        </div>
      </div>
    </div>
  )
})
