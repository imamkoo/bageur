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

  return date.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })
}

const QUANTITY_PRESETS = [10, 25, 50, 100]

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

export function VoucherPrintModal({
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

  function applyQuantity(rawValue: number) {
    if (!onQuantityChange || Number.isNaN(rawValue)) {
      return
    }

    onQuantityChange(Math.min(Math.max(1, Math.trunc(rawValue)), maxQuantity))
  }

  return (
    <div
      className="fixed inset-0 z-[70] overflow-y-auto bg-black/50 p-4 pt-[calc(var(--app-safe-top)+1rem)] pb-[calc(var(--app-safe-bottom)+1rem)] sm:p-8"
      role="dialog"
      aria-modal="true"
      aria-label="Cetak voucher"
    >
      <style>{`
        @media print {
          body * { visibility: hidden; }
          .vp-print-area, .vp-print-area * { visibility: visible; }
          .vp-print-area { position: absolute; inset: 0; margin: 0; max-width: none; box-shadow: none; border-radius: 0; }
          .vp-no-print { display: none !important; }
        }
      `}</style>

      <div className="vp-print-area mx-auto w-full max-w-2xl rounded-3xl bg-white p-6 shadow-2xl sm:p-8">
        <div className="vp-no-print flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="text-lg font-black tracking-[-0.03em]">Cetak voucher</h2>
            <p className="text-xs font-semibold text-ink/55">
              {vouchers.length} voucher siap dicetak dan dipotong.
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

        <div className="mt-5 grid gap-4">
          {vouchers.map((voucher) => (
            <div
              key={voucher.code}
              className="relative flex items-center justify-between gap-4 overflow-hidden rounded-2xl border-2 bg-[#fffdf8] p-5"
              style={{ borderColor: brandColor }}
            >
              <div className="absolute left-0 top-0 h-full w-1.5" style={{ background: brandColor }} />
              <div className="pl-3">
                <p className="text-[10px] font-black uppercase tracking-[0.18em]" style={{ color: brandColor }}>
                  {programName}
                </p>
                {tagline ? (
                  <p className="text-[9px] font-bold uppercase tracking-[0.12em] text-ink/45">{tagline}</p>
                ) : null}
                <p className="mt-2 font-mono text-3xl font-black tracking-[0.16em] text-ink">{voucher.code}</p>
                <div className="mt-2 text-[11px] font-semibold leading-5 text-ink/60">
                  {voucher.amount ? <p>Nominal: {formatRupiah(voucher.amount)}</p> : null}
                  {voucher.expired_at ? <p>Berlaku s.d. {formatExpiry(voucher.expired_at)}</p> : null}
                  {mitraName ? <p>{mitraName}</p> : null}
                </div>
              </div>
              <div
                className="flex shrink-0 flex-col items-center gap-2 border-l-2 border-dashed pl-4"
                style={{ borderColor: brandColor }}
              >
                <VoucherQr code={voucher.code} className="h-24 w-24 rounded-lg bg-white p-1" />
                <p className="text-[9px] font-bold uppercase tracking-[0.12em] text-ink/45">Scan kode</p>
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}