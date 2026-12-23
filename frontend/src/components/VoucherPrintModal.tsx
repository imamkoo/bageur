import { useEffect, useRef, useState } from 'react'
import type { VolunteerVoucher } from '../lib/api'

type QrInstance = {
  addData: (data: string) => void
  make: () => void
  createSvgTag: (options: { cellSize?: number; margin?: number }) => string
}

type QrWindow = Window & {
  qrcode?: (typeNumber: number, errorCorrectionLevel: string) => QrInstance
}

const QR_SCRIPT_ID = 'qrcode-generator-cdn'
const QR_SCRIPT_SRC = 'https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js'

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

type Props = {
  vouchers: VolunteerVoucher[]
  programName: string
  brandColor: string
  tagline?: string
  onClose: () => void
}

export function VoucherPrintModal({ vouchers, programName, brandColor, tagline, onClose }: Props) {
  const cardsRef = useRef<HTMLDivElement>(null)
  const [qrGeneration, setQrGeneration] = useState(0)

  useEffect(() => {
    const existing = document.getElementById(QR_SCRIPT_ID)

    if (existing) {
      if ((window as QrWindow).qrcode) {
        return
      }

      existing.addEventListener('load', () => setQrGeneration((value) => value + 1))

      return
    }

    const script = document.createElement('script')
    script.id = QR_SCRIPT_ID
    script.src = QR_SCRIPT_SRC
    script.addEventListener('load', () => setQrGeneration((value) => value + 1))
    document.body.appendChild(script)
  }, [])

  useEffect(() => {
    const qrcode = (window as QrWindow).qrcode

    if (!qrcode || !cardsRef.current) {
      return
    }

    cardsRef.current.querySelectorAll<HTMLElement>('[data-qr-code]').forEach((element) => {
      const code = element.dataset.qrCode

      if (!code || element.querySelector('svg')) {
        return
      }

      const qr = qrcode(0, 'M')
      qr.addData(code)
      qr.make()
      element.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2 })
    })
  }, [qrGeneration, vouchers])

  return (
    <div
      className="fixed inset-0 z-50 overflow-y-auto bg-black/50 p-4 sm:p-8"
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
              {vouchers.length} voucher — siap dipotong dan diberikan ke peserta.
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

        <div ref={cardsRef} className="mt-5 grid gap-4">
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
                  <p className="uppercase">Status: {voucher.status}</p>
                </div>
              </div>
              <div
                className="flex shrink-0 flex-col items-center gap-2 border-l-2 border-dashed pl-4"
                style={{ borderColor: brandColor }}
              >
                <div data-qr-code={voucher.code} className="h-24 w-24 rounded-lg bg-white p-1" />
                <p className="text-[9px] font-bold uppercase tracking-[0.12em] text-ink/45">Scan kode</p>
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}