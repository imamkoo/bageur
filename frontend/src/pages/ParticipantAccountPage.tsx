import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { AppNavbar } from '../components/AppNavbar'
import { WhatsAppLoginForm } from '../components/WhatsAppLoginForm'
import { getParticipantRegistrations, logoutWhatsAppSession, resendRegistrationProofEmail, type ParticipantRegistration } from '../lib/api'
import { educationLevelLabel } from '../lib/educationLevel.mjs'
import {
  finishMitraSession,
  readAuthUser,
  readMitraToken,
  saveAudience,
  type AuthUser,
} from '../lib/mitraSession.mjs'
import { formatRupiah } from '../lib/payment'
import { paymentStatusUi } from '../lib/paymentStatusUi'

function statusLabel(status: ParticipantRegistration['payment_status']) {
  return paymentStatusUi[status]?.label ?? status
}

export function ParticipantAccountPage() {
  const [user, setUser] = useState<AuthUser | null>(() => readAuthUser())
  const [hasToken, setHasToken] = useState(() => readMitraToken() !== null)
  const [registrations, setRegistrations] = useState<ParticipantRegistration[]>([])
  const [isLoading, setIsLoading] = useState(() => readMitraToken() !== null)
  const [error, setError] = useState('')
  const [sessionExpired, setSessionExpired] = useState(false)
  const [proofState, setProofState] = useState<
    Record<number, { status: 'sending' | 'sent' | 'error'; message?: string }>
  >({})

  useEffect(() => {
    if (!hasToken) return

    let active = true

    getParticipantRegistrations()
      .then((data) => {
        if (active) setRegistrations(data)
      })
      .catch((err: unknown) => {
        if (!active) return

        const status = err && typeof err === 'object' && 'status' in err ? (err as { status?: number }).status : null

        if (status === 401) {
          finishMitraSession()
          setHasToken(false)
          setUser(null)
          setSessionExpired(true)
        } else {
          setError(err instanceof Error ? err.message : 'Pendaftaran belum dapat dimuat.')
        }
      })
      .finally(() => {
        if (active) setIsLoading(false)
      })

    return () => {
      active = false
    }
  }, [hasToken])

  async function handleLogout() {
    try {
      await logoutWhatsAppSession()
    } catch {
      // Token mungkin sudah tidak valid; sesi lokal tetap dibersihkan.
    }

    finishMitraSession()
    window.location.assign('/')
  }

  function openMitraMode() {
    saveAudience('mitra')
    window.location.assign('/mitra')
  }

  async function resendProof(registrationId: number) {
    setProofState((prev) => ({ ...prev, [registrationId]: { status: 'sending' } }))

    try {
      await resendRegistrationProofEmail(registrationId)
      setProofState((prev) => ({ ...prev, [registrationId]: { status: 'sent' } }))
    } catch (err) {
      setProofState((prev) => ({
        ...prev,
        [registrationId]: {
          status: 'error',
          message: err instanceof Error ? err.message : 'Tiket belum dapat dikirim ulang.',
        },
      }))
    }
  }

  return (
    <>
      <AppNavbar />
      <main className="min-h-[calc(100vh-73px)] bg-cream px-5 py-10">
        <div className="mx-auto w-full max-w-[860px]">
          {!hasToken ? (
            <>
              {sessionExpired ? (
                <p className="mb-4 rounded-2xl bg-[#fef2f2] p-4 text-sm font-bold text-[#b91c1c]">
                  Sesi Anda berakhir. Silakan masuk kembali dengan WhatsApp.
                </p>
              ) : null}
              <WhatsAppLoginForm
                title="Masuk ke Akun Peserta"
                description="Masukkan nomor WhatsApp yang Anda pakai saat mendaftar untuk melihat pendaftaran, status pembayaran, dan bukti QR."
                onSuccess={() => {
                  setUser(readAuthUser())
                  setHasToken(true)
                  setIsLoading(true)
                  setSessionExpired(false)
                }}
              />
            </>
          ) : (
            <div className="space-y-6">
              <section className="rounded-3xl border border-black/[0.06] bg-white p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]">
                <p className="text-xs font-black uppercase tracking-[0.14em] text-ink/50">Akun Peserta</p>
                <p className="mt-1 text-lg font-black">{user?.name ?? 'Peserta'}</p>
                {user?.phone_number ? (
                  <p className="text-sm font-semibold text-ink/60">{user.phone_number}</p>
                ) : null}

                <div className="mt-5 flex flex-wrap gap-3">
                  {user?.is_mitra ? (
                    <button
                      type="button"
                      onClick={openMitraMode}
                      className="rounded-full border border-black/10 px-4 py-2.5 text-sm font-black text-ink/80 transition hover:bg-black/[0.04]"
                    >
                      Mode Mitra
                    </button>
                  ) : null}
                  <button
                    type="button"
                    onClick={() => void handleLogout()}
                    className="rounded-full border border-[#b91c1c]/25 px-4 py-2.5 text-sm font-black text-[#b91c1c] transition hover:bg-[#fef2f2]"
                  >
                    Keluar
                  </button>
                </div>
              </section>

              {error ? (
                <p className="rounded-2xl bg-[#fef2f2] p-4 text-sm font-bold text-[#b91c1c]">{error}</p>
              ) : null}

              {isLoading ? (
                <p className="rounded-3xl border border-black/[0.06] bg-white p-8 text-center text-sm font-bold text-ink/60">
                  Memuat pendaftaran...
                </p>
              ) : null}

              {!isLoading && !error && registrations.length === 0 ? (
                <section className="rounded-3xl border border-black/[0.06] bg-white p-8 text-center shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]">
                  <p className="text-sm font-bold text-ink/70">
                    Belum ada pendaftaran untuk nomor WhatsApp ini.
                  </p>
                  <Link
                    to="/booking"
                    className="mt-4 inline-flex rounded-full bg-brand px-5 py-3 text-sm font-black text-white transition hover:bg-brand-dark"
                  >
                    Daftar sebagai peserta
                  </Link>
                </section>
              ) : null}

              {registrations.map((registration) => {
                const code = registration.registration_code
                const isPending = registration.payment_status === 'pending'

                return (
                  <section
                    key={registration.id}
                    className="rounded-3xl border border-black/[0.06] bg-white p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]"
                  >
                    <div className="flex flex-wrap items-start justify-between gap-3">
                      <div>
                        <p className="text-xs font-black uppercase tracking-[0.14em] text-ink/50">
                          {code ?? 'Menunggu kode pendaftaran'}
                        </p>
                        <h2 className="mt-1 text-xl font-black tracking-[-0.03em]">{registration.name}</h2>
                        <p className="mt-1 text-sm font-semibold text-ink/60">
                          {educationLevelLabel(registration.education_level)}
                          {registration.batch ? ` · ${registration.batch}` : ''}
                          {registration.district ? ` · ${registration.district}` : ''}
                        </p>
                      </div>
                      <span className="rounded-full bg-ink/[0.05] px-3 py-1.5 text-xs font-black text-ink/70">
                        {statusLabel(registration.payment_status)}
                      </span>
                    </div>

                    <dl className="mt-4 grid gap-2 text-sm font-semibold text-ink/70 sm:grid-cols-2">
                      <div>
                        <dt className="text-[11px] font-black uppercase tracking-[0.12em] text-ink/45">Total</dt>
                        <dd className="text-ink">{formatRupiah(registration.total_payment)}</dd>
                      </div>
                      {registration.page_number ? (
                        <div>
                          <dt className="text-[11px] font-black uppercase tracking-[0.12em] text-ink/45">Halaman</dt>
                          <dd className="text-ink">{registration.page_number}</dd>
                        </div>
                      ) : null}
                      {registration.schedule ? (
                        <div>
                          <dt className="text-[11px] font-black uppercase tracking-[0.12em] text-ink/45">Jadwal</dt>
                          <dd className="text-ink">{registration.schedule}</dd>
                        </div>
                      ) : null}
                      {registration.location ? (
                        <div>
                          <dt className="text-[11px] font-black uppercase tracking-[0.12em] text-ink/45">Lokasi</dt>
                          <dd className="text-ink">{registration.location}</dd>
                        </div>
                      ) : null}
                    </dl>

                    <div className="mt-5 flex flex-wrap items-start gap-5">
                      {isPending && code ? (
                        <Link
                          to={`/booking/details?code=${encodeURIComponent(code)}`}
                          className="inline-flex rounded-full bg-brand px-5 py-3 text-sm font-black text-white transition hover:bg-brand-dark"
                        >
                          Lanjutkan pembayaran
                        </Link>
                      ) : null}

                      {registration.qr_image ? (
                        <figure className="rounded-2xl border border-black/[0.06] bg-white p-3">
                          <img
                            src={registration.qr_image}
                            alt={`QR bukti pendaftaran ${code ?? registration.name}`}
                            className="h-40 w-40"
                          />
                          <figcaption className="mt-1 text-center text-[10px] font-bold uppercase tracking-[0.12em] text-ink/50">
                            QR bukti pendaftaran
                          </figcaption>
                        </figure>
                      ) : null}
                    </div>

                    {code ? (
                      <div className="mt-4 flex flex-wrap items-center gap-3">
                        <button
                          type="button"
                          disabled={proofState[registration.id]?.status === 'sending'}
                          onClick={() => void resendProof(registration.id)}
                          className="rounded-full border border-black/10 px-4 py-2 text-xs font-black text-ink/80 transition hover:bg-black/[0.04] disabled:cursor-not-allowed disabled:text-ink/40"
                        >
                          {proofState[registration.id]?.status === 'sending'
                            ? 'Mengirim...'
                            : 'Kirim ulang ke email'}
                        </button>
                        {proofState[registration.id]?.status === 'sent' ? (
                          <span className="text-xs font-bold text-emerald-700">
                            Tiket dikirim ulang ke email.
                          </span>
                        ) : null}
                        {proofState[registration.id]?.status === 'error' ? (
                          <span className="text-xs font-bold text-[#b91c1c]">
                            {proofState[registration.id]?.message}
                          </span>
                        ) : null}
                      </div>
                    ) : null}
                  </section>
                )
              })}
            </div>
          )}
        </div>
      </main>
    </>
  )
}
