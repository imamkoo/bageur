import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { AccountModeSwitch } from '../components/AccountModeSwitch'
import { AppNavbar } from '../components/AppNavbar'
import { MobileAppNavigation } from '../components/MobileAppNavigation'
import { RegistrationTicketModal } from '../components/RegistrationTicketModal'
import { WhatsAppLoginForm } from '../components/WhatsAppLoginForm'
import {
  getLocalRegistrations,
  getParticipantRegistrations,
  getRegistrationQrUrl,
  getWhatsAppLoginStatus,
  logoutWhatsAppSession,
  resendRegistrationProofEmail,
  type LocalParticipantRegistration,
  type ParticipantRegistration,
  type PaymentUiStatus,
  type WhatsAppLoginResult,
} from '../lib/api'
import { educationLevelLabel } from '../lib/educationLevel.mjs'
import { accountModeDescription, accountModeLabel } from '../lib/accountMode.mjs'
import { canTakeRegistrationTicket } from '../lib/registrationTicket.mjs'
import {
  finishMitraSession,
  readAuthUser,
  readMitraToken,
  saveAudience,
  type AuthUser,
} from '../lib/mitraSession.mjs'
import { formatRupiah } from '../lib/payment'
import { paymentStatusUi } from '../lib/paymentStatusUi'

function statusLabel(status: PaymentUiStatus) {
  return paymentStatusUi[status]?.label ?? status
}

export function ParticipantAccountPage() {
  const [user, setUser] = useState<AuthUser | null>(() => readAuthUser())
  const [hasToken, setHasToken] = useState(() => readMitraToken() !== null)
  const [registrations, setRegistrations] = useState<ParticipantRegistration[]>([])
  const [localRegistrations] = useState<LocalParticipantRegistration[]>(() => getLocalRegistrations())
  const [isLoading, setIsLoading] = useState(() => readMitraToken() !== null)
  const [error, setError] = useState('')
  const [proofState, setProofState] = useState<
    Record<number, { status: 'sending' | 'sent' | 'error'; message?: string }>
  >({})
  const [whatsappConfigured, setWhatsappConfigured] = useState(false)
  const [isConnectOpen, setIsConnectOpen] = useState(false)
  const [ticket, setTicket] = useState<{ name: string; code: string } | null>(null)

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

  useEffect(() => {
    if (hasToken) return

    let active = true

    getWhatsAppLoginStatus()
      .then((status) => {
        if (active) setWhatsappConfigured(Boolean(status.configured))
      })
      .catch(() => {
        if (active) setWhatsappConfigured(false)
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

  function handleConnected(result: WhatsAppLoginResult) {
    setIsConnectOpen(false)
    setUser({ name: result.name, phone_number: result.phone_number, is_mitra: result.is_mitra })
    setIsLoading(true)
    setHasToken(true)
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

  const latestLocal = localRegistrations[0] ?? null
  const profileName = user?.name ?? latestLocal?.name ?? 'Peserta'
  const profilePhone = user?.phone_number ?? latestLocal?.phone_number ?? null

  return (
    <>
      <AppNavbar />
      <main className="min-h-[calc(100vh-73px)] bg-cream px-5 py-10">
        <div className="mx-auto w-full max-w-[860px]">
          <div className="space-y-6">
              <div className="flex flex-wrap items-center gap-2 rounded-2xl border border-black/[0.06] bg-white px-4 py-3 shadow-[0_10px_30px_-26px_rgba(17,17,17,0.5)]">
                <span className="rounded-full bg-brand/10 px-3 py-1 text-[11px] font-black uppercase tracking-[0.12em] text-brand">
                  {accountModeLabel('peserta')}
                </span>
                <span className="text-xs font-semibold text-ink/55">{accountModeDescription('peserta')}</span>
                <AccountModeSwitch variant="light" className="ml-auto lg:hidden" />
              </div>
              <section className="rounded-3xl border border-black/[0.06] bg-white p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]">
                <p className="text-xs font-black uppercase tracking-[0.14em] text-ink/50">Profil Peserta</p>
                <p className="mt-1 text-lg font-black">{profileName}</p>
                {profilePhone ? (
                  <p className="text-sm font-semibold text-ink/60">{profilePhone}</p>
                ) : null}

                {hasToken ? (
                  <div className="mt-3 inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-black text-emerald-700 ring-1 ring-emerald-200">
                    {user?.is_mitra ? 'Sesi Mitra aktif' : user ? 'WhatsApp tersambung' : 'Sesi aktif'}
                  </div>
                ) : (
                  <div className="mt-4 rounded-2xl border border-black/[0.06] bg-cream/70 p-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                      <div className="min-w-0">
                        <p className="text-sm font-black text-ink/80">Sambungkan WhatsApp</p>
                        <p className="mt-0.5 text-xs font-semibold text-ink/55">
                          {whatsappConfigured
                            ? 'Tampilkan semua pendaftaran dari nomor WhatsApp Anda di profil ini.'
                            : 'Login WhatsApp belum aktif. Data pendaftaran di perangkat ini tetap tampil di profil.'}
                        </p>
                      </div>
                      <button
                        type="button"
                        disabled={!whatsappConfigured}
                        onClick={() => setIsConnectOpen(true)}
                        className="rounded-full bg-brand px-4 py-2.5 text-sm font-black text-white transition hover:bg-brand-dark disabled:cursor-not-allowed disabled:bg-ink/15 disabled:text-ink/45"
                      >
                        Sambungkan WhatsApp
                      </button>
                    </div>
                  </div>
                )}

                {!hasToken && latestLocal?.registration_code ? (
                  <div className="mt-4 rounded-2xl border border-black/[0.06] bg-cream/70 p-4">
                    <p className="text-[11px] font-black uppercase tracking-[0.12em] text-ink/45">
                      Kode pendaftaran terakhir
                    </p>
                    <div className="mt-1 flex flex-wrap items-center gap-2">
                      <span className="text-base font-black tracking-[0.04em] text-ink">
                        {latestLocal.registration_code}
                      </span>
                      <span className="rounded-full bg-ink/[0.05] px-3 py-1 text-xs font-black text-ink/70">
                        {statusLabel(latestLocal.status)}
                      </span>
                    </div>
                  </div>
                ) : null}

                {hasToken ? (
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
                ) : null}
              </section>

              {!hasToken ? (
                localRegistrations.length === 0 ? (
                  <section className="rounded-3xl border border-black/[0.06] bg-white p-8 text-center shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]">
                    <p className="text-sm font-bold text-ink/70">
                      Belum ada data pendaftaran di perangkat ini.
                    </p>
                    <p className="mt-1 text-xs font-semibold text-ink/55">
                      Pendaftaran yang Anda buat di perangkat ini akan tampil di profil. Jika sudah pernah
                      mendaftar, cek kode pendaftaran atau sambungkan WhatsApp saat login WhatsApp aktif.
                    </p>
                    <div className="mt-4 flex flex-wrap justify-center gap-3">
                      <Link
                        to="/booking"
                        className="inline-flex rounded-full bg-brand px-5 py-3 text-sm font-black text-white transition hover:bg-brand-dark"
                      >
                        Daftar sebagai peserta
                      </Link>
                      <Link
                        to="/booking/details"
                        className="inline-flex rounded-full border border-black/10 px-5 py-3 text-sm font-black text-ink/75 transition hover:bg-black/[0.04]"
                      >
                        Cek Kode Pendaftaran
                      </Link>
                    </div>
                  </section>
                ) : (
                  localRegistrations.map((registration) => {
                    const code = registration.registration_code
                    const detailHref = code
                      ? `/booking/details?code=${encodeURIComponent(code)}`
                      : `/booking/details?phone=${encodeURIComponent(registration.phone_number)}`

                    return (
                      <section
                        key={`${registration.id}-${code ?? registration.phone_number}`}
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
                              {registration.batch_name ? ` · ${registration.batch_name}` : ''}
                              {registration.district_name ? ` · ${registration.district_name}` : ''}
                            </p>
                          </div>
                          <span className="rounded-full bg-ink/[0.05] px-3 py-1.5 text-xs font-black text-ink/70">
                            {statusLabel(registration.status)}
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
                        </dl>

                        <div className="mt-5 flex flex-wrap items-center gap-3">
                          {canTakeRegistrationTicket(registration.status, code) && code ? (
                            <button
                              type="button"
                              onClick={() => setTicket({ name: registration.name, code })}
                              className="inline-flex rounded-full bg-brand px-5 py-3 text-sm font-black text-white transition hover:bg-brand-dark"
                            >
                              Ambil Tiket
                            </button>
                          ) : null}
                          <Link
                            to={detailHref}
                            className={
                              canTakeRegistrationTicket(registration.status, code)
                                ? 'inline-flex rounded-full border border-black/10 px-5 py-3 text-sm font-black text-ink/75 transition hover:bg-black/[0.04]'
                                : 'inline-flex rounded-full bg-brand px-5 py-3 text-sm font-black text-white transition hover:bg-brand-dark'
                            }
                          >
                            {registration.status === 'pending' ? 'Lanjutkan pembayaran' : 'Lihat detail pendaftaran'}
                          </Link>
                        </div>
                      </section>
                    )
                  })
                )
              ) : (
                <>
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

                          {canTakeRegistrationTicket(registration.payment_status, code) && code ? (
                            <button
                              type="button"
                              onClick={() => setTicket({ name: registration.name, code })}
                              className="inline-flex rounded-full bg-brand px-5 py-3 text-sm font-black text-white transition hover:bg-brand-dark"
                            >
                              Ambil Tiket
                            </button>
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
                </>
              )}
          </div>
        </div>
      </main>
      <MobileAppNavigation />
      {isConnectOpen ? (
        <div
          className="fixed inset-0 z-[80] flex items-start justify-center overflow-y-auto bg-ink/60 px-4 py-[calc(var(--app-safe-top)+1rem)] backdrop-blur-sm sm:items-center"
          onClick={() => setIsConnectOpen(false)}
        >
          <div
            role="dialog"
            aria-modal="true"
            aria-label="Sambungkan WhatsApp"
            className="w-full max-w-md pb-[calc(var(--app-safe-bottom)+1rem)]"
            onClick={(event) => event.stopPropagation()}
          >
            <button
              type="button"
              onClick={() => setIsConnectOpen(false)}
              className="mb-2 rounded-full bg-white/90 px-3 py-1.5 text-xs font-black text-ink/70 transition hover:bg-white"
            >
              Tutup
            </button>
            <WhatsAppLoginForm
              title="Sambungkan WhatsApp"
              description="Masukkan nomor WhatsApp Anda untuk menyambungkan akun dan menampilkan semua pendaftaran dari nomor ini."
              onSuccess={handleConnected}
            />
          </div>
        </div>
      ) : null}
      {ticket ? (
        <RegistrationTicketModal
          name={ticket.name}
          code={ticket.code}
          qrUrl={getRegistrationQrUrl(ticket.code)}
          detailHref={`/booking/details?code=${encodeURIComponent(ticket.code)}`}
          onClose={() => setTicket(null)}
        />
      ) : null}
    </>
  )
}
