import { Link } from 'react-router-dom'

type Props = {
  name: string
  code: string
  qrUrl: string
  detailHref: string
  onClose: () => void
}

export function RegistrationTicketModal({ name, code, qrUrl, detailHref, onClose }: Props) {
  return (
    <div
      className="fixed inset-0 z-[95] flex items-start justify-center overflow-y-auto bg-ink/60 px-4 py-[calc(var(--app-safe-top)+1rem)] backdrop-blur-sm sm:items-center"
      onClick={onClose}
    >
      <section
        role="dialog"
        aria-modal="true"
        aria-label="Tiket Pendaftaran"
        className="w-full max-w-md rounded-3xl border border-black/[0.06] bg-white p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]"
        onClick={(event) => event.stopPropagation()}
      >
        <div className="flex items-start justify-between gap-4">
          <div>
            <p className="text-xs font-black uppercase tracking-[0.14em] text-ink/50">
              Tiket Pendaftaran
            </p>
            <h2 className="mt-1 text-xl font-black tracking-[-0.03em]">{name}</h2>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Tutup tiket"
            className="rounded-full border border-black/10 px-3 py-1.5 text-xs font-black text-ink/70 transition hover:bg-black/[0.04]"
          >
            Tutup
          </button>
        </div>

        <div className="mt-4 rounded-2xl border border-black/[0.06] bg-cream/70 p-4">
          <p className="text-[11px] font-black uppercase tracking-[0.12em] text-ink/45">
            Kode Pendaftaran
          </p>
          <p className="mt-1 break-all font-mono text-sm font-black text-ink">{code}</p>
        </div>

        <figure className="mt-4 flex flex-col items-center rounded-2xl border border-black/[0.06] bg-white p-4">
          <img
            src={qrUrl}
            alt={`QR tiket pendaftaran ${code}`}
            className="h-52 w-52 object-contain"
          />
          <figcaption className="mt-2 text-center text-xs font-bold text-ink/55">
            Tunjukkan QR ini saat diperlukan.
          </figcaption>
        </figure>

        <div className="mt-5 flex flex-col gap-3">
          <a
            href={qrUrl}
            download={`qr-${code}.png`}
            className="inline-flex justify-center rounded-full bg-brand px-5 py-3 text-sm font-black text-white transition hover:bg-brand-dark"
          >
            Unduh QR
          </a>
          <Link
            to={detailHref}
            onClick={onClose}
            className="inline-flex justify-center rounded-full border border-black/10 px-5 py-3 text-sm font-black text-ink/75 transition hover:bg-black/[0.04]"
          >
            Lihat Detail Pendaftaran
          </Link>
        </div>
      </section>
    </div>
  )
}
