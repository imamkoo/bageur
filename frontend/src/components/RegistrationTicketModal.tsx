import { useState } from 'react'
import { Link } from 'react-router-dom'
import { BRAND_COLOR, PROGRAM_NAME } from '../lib/brand'
import { ticketDownloadFilename } from '../lib/registrationTicket.mjs'
import { buildRegistrationTicketPng } from '../lib/registrationTicketImage'

type Props = {
  name: string
  code: string
  qrUrl: string
  detailHref?: string
  onClose: () => void
}

export function RegistrationTicketModal({ name, code, qrUrl, detailHref, onClose }: Props) {
  const [copiedCode, setCopiedCode] = useState<string | null>(null)
  const [failedQrUrl, setFailedQrUrl] = useState<string | null>(null)
  const [isDownloading, setIsDownloading] = useState(false)
  const [downloadMessage, setDownloadMessage] = useState<string | null>(null)
  const copied = copiedCode === code
  const qrFailed = failedQrUrl === qrUrl

  async function copyCode() {
    try {
      await navigator.clipboard.writeText(code)
      setCopiedCode(code)
    } catch {
      setCopiedCode(null)
    }
  }

  async function downloadTicket() {
    if (isDownloading) {
      return
    }

    setIsDownloading(true)
    setDownloadMessage(null)

    try {
      const blob = await buildRegistrationTicketPng({
        qrUrl,
        code,
        name,
        brandName: PROGRAM_NAME,
        brandColor: BRAND_COLOR,
      })
      const objectUrl = URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = objectUrl
      link.download = ticketDownloadFilename(code)
      document.body.appendChild(link)
      link.click()
      link.remove()
      window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000)
    } catch {
      const link = document.createElement('a')
      link.href = qrUrl
      link.download = `qr-${code}.png`
      document.body.appendChild(link)
      link.click()
      link.remove()
      setDownloadMessage('Gambar tiket gagal dibuat; QR polos diunduh sebagai cadangan.')
    } finally {
      setIsDownloading(false)
    }
  }

  return (
    <div
      className="fixed inset-0 z-[95] flex items-start justify-center overflow-y-auto bg-ink/65 px-4 py-[calc(var(--app-safe-top)+1rem)] backdrop-blur-sm sm:items-center sm:py-6"
      onClick={onClose}
    >
      <section
        role="dialog"
        aria-modal="true"
        aria-label="Tiket Pendaftaran"
        className="relative w-full max-w-[420px] overflow-hidden rounded-[28px] border border-black/[0.06] bg-white shadow-[0_34px_100px_rgba(17,17,17,0.28)]"
        onClick={(event) => event.stopPropagation()}
      >
        <div className="h-1.5 bg-brand" />

        <div className="p-5 sm:p-6">
          <div className="flex items-start justify-between gap-4">
            <div className="min-w-0">
              <p className="text-[11px] font-black uppercase tracking-[0.16em] text-ink/45">
                Tiket Pendaftaran
              </p>
              <h2 className="mt-1.5 break-words text-xl font-black leading-tight tracking-[-0.03em] text-ink">
                {name}
              </h2>
            </div>
            <button
              type="button"
              onClick={onClose}
              aria-label="Tutup tiket"
              className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-black/10 text-lg font-black leading-none text-ink/60 transition hover:bg-black/[0.04] hover:text-ink"
            >
              ×
            </button>
          </div>

          <div className="mt-4 rounded-2xl border border-black/[0.06] bg-cream/70 p-4">
            <div className="flex items-center justify-between gap-3">
              <p className="text-[11px] font-black uppercase tracking-[0.12em] text-ink/45">
                Kode Pendaftaran
              </p>
              <button
                type="button"
                onClick={() => void copyCode()}
                className="rounded-full border border-black/10 bg-white px-3 py-1 text-[11px] font-black text-ink/70 transition hover:bg-black/[0.03]"
              >
                {copied ? 'Tersalin' : 'Salin Kode'}
              </button>
            </div>
            <p className="mt-2 break-all font-mono text-sm font-black leading-6 text-ink">{code}</p>
          </div>

          <figure className="mt-4 flex flex-col items-center rounded-[22px] border border-dashed border-black/15 bg-[#fdfaf5] p-4">
            {qrFailed ? (
              <div className="flex h-48 w-48 flex-col items-center justify-center rounded-2xl border border-black/[0.06] bg-white p-4 text-center sm:h-52 sm:w-52">
                <p className="text-sm font-black text-ink/75">QR belum dapat dimuat</p>
                <p className="mt-1 text-xs font-semibold leading-5 text-ink/55">
                  Coba Unduh Tiket atau buka detail pendaftaran.
                </p>
              </div>
            ) : (
              <img
                src={qrUrl}
                alt={`QR tiket pendaftaran ${code}`}
                onError={() => setFailedQrUrl(qrUrl)}
                className="h-48 w-48 rounded-2xl bg-white object-contain p-2 sm:h-52 sm:w-52"
              />
            )}
            <figcaption className="mt-3 text-center text-xs font-bold leading-5 text-ink/55">
              Tunjukkan QR ini saat diperlukan.
            </figcaption>
          </figure>

          <div className="mt-5 flex flex-col gap-2.5">
            <p className="text-center text-[11px] font-semibold leading-5 text-ink/50">
              Gambar berisi QR dan kode pendaftaran.
            </p>
            <button
              type="button"
              disabled={isDownloading}
              onClick={() => void downloadTicket()}
              className="inline-flex justify-center rounded-full bg-brand px-5 py-3.5 text-sm font-black text-white transition hover:bg-brand-dark disabled:cursor-wait disabled:opacity-60"
            >
              {isDownloading ? 'Menyiapkan...' : 'Unduh Tiket'}
            </button>
            {downloadMessage ? (
              <p className="rounded-2xl bg-amber-50 px-4 py-3 text-center text-[11px] font-semibold leading-5 text-amber-800">
                {downloadMessage}
              </p>
            ) : null}
            {detailHref ? (
              <Link
                to={detailHref}
                onClick={onClose}
                className="inline-flex justify-center rounded-full border border-black/10 px-5 py-3.5 text-sm font-black text-ink/75 transition hover:bg-black/[0.04]"
              >
                Lihat Detail Pendaftaran
              </Link>
            ) : null}
          </div>

          <p className="mt-4 text-center text-[11px] font-semibold leading-5 text-ink/45">
            Tiket ini juga bisa diambil kapan saja dari menu Akun.
          </p>
        </div>
      </section>
    </div>
  )
}
