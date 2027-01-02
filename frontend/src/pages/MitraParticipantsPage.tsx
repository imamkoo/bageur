import { useEffect, useState } from 'react'
import { MitraLoginForm } from '../components/MitraLoginForm'
import { useMitraSession } from '../hooks/MitraSessionContext'
import { getMitraParticipants, resendMitraProofEmail, type MitraParticipant } from '../lib/api'
import { shouldClearMitraToken } from '../lib/mitraSession.mjs'

const PAYMENT_STATUS_LABEL: Record<string, string> = {
  pending: 'Menunggu bayar',
  success: 'Lunas',
  expired: 'Kedaluwarsa',
  failed: 'Gagal',
  deny: 'Ditolak',
  cancel: 'Dibatalkan',
  challenge: 'Ditinjau',
}

function paymentStatusLabel(status?: string | null): string {
  if (!status) {
    return '-'
  }

  return PAYMENT_STATUS_LABEL[status] ?? status
}

function paymentStatusBadgeClass(status?: string | null): string {
  switch (status) {
    case 'success':
      return 'bg-[#ecfdf5] text-[#047857]'
    case 'pending':
    case 'challenge':
      return 'bg-[#fffbeb] text-[#b45309]'
    case 'failed':
    case 'deny':
    case 'cancel':
      return 'bg-[#fef2f2] text-[#b91c1c]'
    default:
      return 'bg-black/[0.06] text-ink/60'
  }
}

function formatDate(value?: string | null): string {
  if (!value) {
    return '-'
  }

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return value
  }

  return date.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
}

export function MitraParticipantsPage() {
  const { identity, isRestoringSession, markSessionExpired } = useMitraSession()
  const [participants, setParticipants] = useState<MitraParticipant[]>([])
  const [search, setSearch] = useState('')
  const [error, setError] = useState('')
  const [isLoading, setIsLoading] = useState(true)
  const [reloadToken, setReloadToken] = useState(0)
  const [proofState, setProofState] = useState<
    Record<number, { status: 'sending' | 'sent' | 'error'; message?: string }>
  >({})

  useEffect(() => {
    if (!identity) {
      return
    }

    let active = true

    getMitraParticipants()
      .then((data) => {
        if (active) {
          setParticipants(data)
        }
      })
      .catch((err: unknown) => {
        if (!active) {
          return
        }

        if (shouldClearMitraToken(err)) {
          markSessionExpired()
        }

        setError(err instanceof Error ? err.message : 'Daftar peserta belum dapat dimuat.')
      })
      .finally(() => {
        if (active) {
          setIsLoading(false)
        }
      })

    return () => {
      active = false
    }
    // markSessionExpired stabil dari provider; reload dipicu tombol Muat ulang.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [identity, reloadToken])

  function reloadParticipants() {
    setIsLoading(true)
    setError('')
    setReloadToken((token) => token + 1)
  }

  async function resendProof(registrationId: number) {
    setProofState((prev) => ({ ...prev, [registrationId]: { status: 'sending' } }))

    try {
      await resendMitraProofEmail(registrationId)
      setProofState((prev) => ({ ...prev, [registrationId]: { status: 'sent' } }))
    } catch (err) {
      if (shouldClearMitraToken(err)) {
        markSessionExpired()
      }

      setProofState((prev) => ({
        ...prev,
        [registrationId]: {
          status: 'error',
          message: err instanceof Error ? err.message : 'Tiket belum dapat dikirim ulang.',
        },
      }))
    }
  }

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

  const query = search.trim().toLowerCase()
  const filteredParticipants = query
    ? participants.filter((participant) =>
        [participant.name, participant.registration_code, participant.voucher_code].some((value) =>
          (value ?? '').toLowerCase().includes(query),
        ),
      )
    : participants

  return (
    <div className="space-y-6">
      <section className="rounded-3xl border border-black/[0.06] bg-white p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="text-xs font-black uppercase tracking-[0.14em] text-ink/50">Akun Mitra</p>
            <h1 className="mt-1 text-lg font-black text-ink">Peserta saya</h1>
            <p className="mt-0.5 text-sm font-semibold text-ink/60">
              Peserta yang mendaftar memakai voucher dari akun Mitra ini. Pendaftaran pribadi Anda ada di
              mode Peserta.
            </p>
          </div>
          <button
            type="button"
            onClick={reloadParticipants}
            disabled={isLoading}
            className="rounded-full border border-black/10 px-3 py-1.5 text-xs font-bold text-ink/70 transition hover:bg-black/[0.04] disabled:opacity-50"
          >
            {isLoading ? 'Memuat...' : 'Muat ulang'}
          </button>
        </div>

        <label className="mt-4 block">
          <span className="sr-only">Cari peserta</span>
          <input
            type="search"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
            placeholder="Cari nama, kode pendaftaran, atau kode voucher"
            className="w-full rounded-2xl border border-black/10 bg-white px-4 py-2.5 text-sm font-semibold text-ink placeholder:text-ink/35 focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/20"
          />
        </label>

        {error ? (
          <p className="mt-3 rounded-2xl bg-[#fef2f2] p-4 text-sm font-bold text-[#b91c1c]">{error}</p>
        ) : null}

        {!error && filteredParticipants.length === 0 && !isLoading ? (
          <p className="mt-4 text-sm font-medium text-ink/55">
            {participants.length === 0
              ? 'Belum ada peserta yang memakai voucher Anda.'
              : 'Tidak ada peserta yang cocok dengan pencarian.'}
          </p>
        ) : null}

        <div className="mt-4 grid gap-3 sm:grid-cols-2">
          {filteredParticipants.map((participant) => (
            <article
              key={participant.id}
              className="flex flex-col rounded-2xl border border-black/[0.08] bg-white p-4 shadow-[0_10px_24px_-22px_rgba(17,17,17,0.5)]"
            >
              <div className="flex items-start justify-between gap-2">
                <div className="min-w-0">
                  <p className="truncate text-sm font-black text-ink">{participant.name}</p>
                  <p className="mt-0.5 break-all font-mono text-[11px] font-bold text-ink/50">
                    {participant.registration_code ?? '-'}
                  </p>
                </div>
                <span
                  className={`shrink-0 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[9px] font-black uppercase leading-4 ${paymentStatusBadgeClass(participant.payment_status)}`}
                >
                  {paymentStatusLabel(participant.payment_status)}
                </span>
              </div>

              <dl className="mt-3 grid grid-cols-2 gap-2 text-[11px]">
                <div>
                  <dt className="font-black uppercase tracking-[0.1em] text-ink/40">Kategori</dt>
                  <dd className="font-bold text-ink/70">{participant.edition ?? '-'}</dd>
                </div>
                <div>
                  <dt className="font-black uppercase tracking-[0.1em] text-ink/40">Jenjang</dt>
                  <dd className="font-bold text-ink/70">{participant.education_level ?? '-'}</dd>
                </div>
                <div>
                  <dt className="font-black uppercase tracking-[0.1em] text-ink/40">Tanggal daftar</dt>
                  <dd className="font-bold text-ink/70">{formatDate(participant.registration_date)}</dd>
                </div>
              </dl>

              <div className="mt-3 flex flex-wrap gap-1.5">
                <span className="rounded-full bg-brand/10 px-2.5 py-0.5 text-[10px] font-black uppercase leading-4 text-brand">
                  Voucher {participant.voucher_code ?? '-'}
                </span>
                {participant.voucher_type ? (
                  <span className="rounded-full bg-black/[0.05] px-2.5 py-0.5 text-[10px] font-black uppercase leading-4 text-ink/60">
                    {participant.voucher_type}
                  </span>
                ) : null}
              </div>

              {participant.registration_code ? (
                <div className="mt-3 flex flex-wrap items-center gap-2">
                  <button
                    type="button"
                    disabled={proofState[participant.id]?.status === 'sending'}
                    onClick={() => void resendProof(participant.id)}
                    className="rounded-full border border-black/10 px-3 py-1.5 text-[11px] font-black text-ink/75 transition hover:bg-black/[0.04] disabled:cursor-not-allowed disabled:text-ink/40"
                  >
                    {proofState[participant.id]?.status === 'sending' ? 'Mengirim...' : 'Kirim ulang email tiket'}
                  </button>
                  {proofState[participant.id]?.status === 'sent' ? (
                    <span className="text-[11px] font-bold text-emerald-700">Tiket dikirim ulang ke email.</span>
                  ) : null}
                  {proofState[participant.id]?.status === 'error' ? (
                    <span className="text-[11px] font-bold text-[#b91c1c]">{proofState[participant.id]?.message}</span>
                  ) : null}
                </div>
              ) : null}
            </article>
          ))}
        </div>
      </section>
    </div>
  )
}
