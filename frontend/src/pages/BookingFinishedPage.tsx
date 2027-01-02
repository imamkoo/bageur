import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { AppNavbar } from '../components/AppNavbar'
import { MidtransPayButton } from '../components/MidtransPayButton'
import { ExpiredPaymentActions, PaymentDeadline } from '../components/PaymentDeadline'
import { RegistrationTicketModal } from '../components/RegistrationTicketModal'
import { getLastRegistration, getRegistrationQrUrl, getRegistrationStatus, saveLastRegistration, type PaymentUiStatus, type Registration } from '../lib/api'
import { bookingDisplay, getPaymentIdentity } from '../lib/community-view.mjs'
import { getEditionLabel } from '../lib/editions'
import { formatRupiah } from '../lib/payment'
import { expiredPaymentUi, paymentStatusUi } from '../lib/paymentStatusUi'
import { canTakeRegistrationTicket } from '../lib/registrationTicket.mjs'
import { usePaymentCountdown } from '../hooks/usePaymentCountdown'

const POLL_INTERVAL_MS = 15_000
const POLL_MAX_ATTEMPTS = 20

function normalizeRegistrationCode(code: string) {
  return code.replace(/\s+/g, '').toUpperCase()
}

function maskNik(nik: string) {
  const digits = nik.replace(/\D/g, '')
  if (digits.length < 4) {
    return digits
  }

  const tail = digits.slice(-4)
  const prefix = digits.slice(0, -4).replace(/\d/g, '•')
  return `${prefix.replace(/(.{4})/g, '$1 ').trim()} ${tail}`.trim()
}

export function BookingFinishedPage() {
  const location = useLocation()
  const [registrationVersion, setRegistrationVersion] = useState(0)
  const [ticket, setTicket] = useState<{ name: string; code: string } | null>(null)

  const registration = useMemo(() => {
    void registrationVersion

    return getLastRegistration() ?? (location.state as Registration | null)
  }, [location.state, registrationVersion])

  const display = bookingDisplay(registration ?? {})
  const paymentIdentity = display.paymentReference

  const applyPaymentStatusToSession = useCallback(
    (status: PaymentUiStatus) => {
      const raw = getLastRegistration() ?? (location.state as Registration | null)
      if (!raw || getPaymentIdentity(raw) === null) {
        return
      }
      saveLastRegistration({ ...raw, status })
      setRegistrationVersion((v) => v + 1)
    },
    [location.state],
  )

  const refreshRegistrationStatus = useCallback(async () => {
    const raw = getLastRegistration() ?? (location.state as Registration | null)
    const code = raw ? getPaymentIdentity(raw) : null
    if (!code) {
      return
    }

    try {
      const res = await getRegistrationStatus(code)
      const row = res.data.find(
        (r) => normalizeRegistrationCode(r.registration_code ?? r.payment_reference ?? '') === normalizeRegistrationCode(code),
      )
      if (row && raw) {
        // Hanya pakai field2 yang aman dari RegistrationStatus (statusLookup);
        // jangan timpa relasi object (`district`, `batch`) di Registration.
        const merged: Registration = {
          ...raw,
          registration_code: row.registration_code,
          payment_reference: row.payment_reference ?? raw.payment_reference,
          allocation_state: row.allocation_state ?? raw.allocation_state,
          community_name: row.community_name ?? raw.community_name,
          status: row.status,
          page_number: row.page_number,
          total_payment: row.total_payment,
          payment_expires_at: row.payment_expires_at ?? raw.payment_expires_at,
          updated_at: row.updated_at,
        }
        saveLastRegistration(merged)
        setRegistrationVersion((v) => v + 1)
      }
    } catch {
      /* lacak ulang bisa dilakukan manual */
    }
  }, [location.state])

  // Auto-polling status pembayaran selama pending. Stop kalau tab tidak visible,
  // status berubah ke success/failed, atau kuota 20 putaran (~5 menit) tercapai.
  const pollAttemptsRef = useRef(0)
  useEffect(() => {
    if (registration?.status !== 'pending') {
      pollAttemptsRef.current = 0
      return
    }

    let cancelled = false
    pollAttemptsRef.current = 0

    const intervalId = window.setInterval(() => {
      if (cancelled) {
        return
      }
      if (document.visibilityState !== 'visible') {
        return
      }
      if (pollAttemptsRef.current >= POLL_MAX_ATTEMPTS) {
        window.clearInterval(intervalId)
        return
      }
      pollAttemptsRef.current += 1
      void refreshRegistrationStatus()
    }, POLL_INTERVAL_MS)

    return () => {
      cancelled = true
      window.clearInterval(intervalId)
    }
  }, [registration?.status, refreshRegistrationStatus, paymentIdentity])

  const batchLabel = registration?.batch?.name
  const districtLabel = registration?.district?.name
  const pageLabel = registration?.page_number ? `Halaman ${registration.page_number}` : null
  const countdown = usePaymentCountdown(registration?.payment_expires_at, registration?.created_at)
  const isPaymentExpired = registration?.status === 'pending' && countdown.expired
  const statusUi = registration
    ? (isPaymentExpired ? expiredPaymentUi : paymentStatusUi[registration.status])
    : null
  const primaryActionClass = registration?.status === 'success'
    ? 'bg-emerald-600 shadow-[0_18px_48px_rgba(5,150,105,0.18)] hover:bg-emerald-700'
    : registration?.status === 'failed'
      ? 'bg-[#c2410c] shadow-[0_18px_48px_rgba(41,37,36,0.16)] hover:bg-black'
      : 'bg-[#c2410c] shadow-[0_18px_48px_rgba(194,65,12,0.2)] hover:bg-[#9a3412]'
  const ticketCode = registration?.registration_code ?? null
  const canTakeTicket = registration ? canTakeRegistrationTicket(registration.status, ticketCode) : false

  return (
    <>
      <AppNavbar />
      <main className="min-h-[calc(100vh-73px)] bg-[#fdfaf5] px-5 py-8">
        <section className="mx-auto grid w-full max-w-[1040px] gap-6 rounded-[36px] border border-black/6 bg-white/96 p-6 shadow-[0_24px_80px_rgba(41,37,36,0.07)] sm:p-8 lg:p-10">
          <div
            className={`flex h-14 w-14 items-center justify-center rounded-full text-2xl font-black text-white ${registration ? statusUi?.iconClass : 'bg-[#c2410c]'}`}
          >
            ✓
          </div>
          <div>
            <p className="text-sm font-black uppercase tracking-[0.16em] text-[#92400e]">Pendaftaran tersimpan</p>
            <h1 className="mt-4 max-w-[760px] text-[40px] font-black leading-[0.95] tracking-[-0.06em] text-[#292524] sm:text-[64px]">
              Kode pendaftaran sudah dibuat.
            </h1>
            <p className="mt-5 max-w-[640px] text-base font-medium leading-7 text-[#292524]/70 sm:text-lg sm:leading-8">
              Simpan kode pendaftaran Anda dengan aman. Kode ini digunakan untuk memeriksa status pembayaran kapan saja melalui halaman lacak status.
            </p>
          </div>

          {registration ? (
            <div className="grid gap-5 lg:grid-cols-[1.04fr_0.82fr]">
              <div className="rounded-[30px] border border-black/6 bg-[#ffffff] p-5 shadow-[inset_0_1px_0_rgba(255,255,255,0.6)] sm:p-6">
                <div className="flex flex-col gap-3 border-b border-black/8 pb-5 sm:flex-row sm:items-end sm:justify-between">
                  <div>
                    <p className="text-xs font-black uppercase tracking-[0.16em] text-[#292524]/70">Kode Pendaftaran</p>
                    <p className="mt-3 break-words text-2xl font-black leading-8 tracking-[-0.03em] text-[#292524]">
                      {display.code ?? display.paymentReference ?? 'Menunggu kode pendaftaran'}
                    </p>
                  </div>
                  <p className={`w-fit rounded-full px-4 py-2 text-sm font-black ${statusUi?.badgeClass}`}>{statusUi?.label}</p>
                </div>
                <div className="mt-6 grid gap-3 sm:grid-cols-2">
                  <Info label="Nama" value={registration.name} />
                  <Info label="Status" value={statusUi?.label ?? registration.status} />
                  <Info label="Jenjang" value={registration.education_level} />
                  <Info label="Kategori" value={getEditionLabel(registration.edition)} />
                  {districtLabel ? <Info label="Kecamatan" value={districtLabel} /> : null}
                  {batchLabel ? <Info label="Gelombang / Jilid" value={batchLabel} /> : null}
                  {pageLabel ? <Info label="Nomor Halaman" value={pageLabel} /> : null}
                  {registration.nik ? <Info label="NIK" value={maskNik(registration.nik)} /> : null}
                  {registration.address ? <Info label="Alamat" value={registration.address} /> : null}
                </div>
                {registration.address ? (
                  <div className="mt-5 rounded-[22px] border border-[#f59e0b]/14 bg-[#fff7ed] p-4">
                    <p className="text-xs font-black uppercase tracking-[0.16em] text-[#92400e]">Cek Alamat Pengiriman</p>
                    <p className="mt-2 text-sm font-semibold leading-6 text-[#292524]/72">
                      Pastikan alamat di atas sudah benar dan lengkap untuk pengiriman. Bila ada kekeliruan, segera hubungi layanan bantuan sambil menyertakan kode pendaftaran ini.
                    </p>
                  </div>
                ) : null}
              </div>
              <div className={`rounded-[30px] p-5 text-white sm:p-6 ${statusUi?.asideClass}`}>
                <p className="text-xs font-black uppercase tracking-[0.16em] text-white/75">{statusUi?.eyebrow}</p>
                <p className="mt-3 text-[38px] font-black tracking-[-0.06em]">{formatRupiah(registration.financial.total_payment)}</p>
                <p className="mt-2 text-lg font-black text-white">{statusUi?.label}</p>
                <p className="mt-4 text-sm font-semibold leading-6 text-white/72">
                  {statusUi?.bodyText}
                </p>
                <div className="mt-6 grid gap-3">
                  <PaymentMeta label="Kategori" value={getEditionLabel(registration.edition).toUpperCase()} />
                  <PaymentMeta label="Nomor Halaman" value={pageLabel ?? '-'} />
                </div>
                <div className="mt-6 border-t border-white/15 pt-6">
                  <p className="mb-3 text-xs font-black uppercase tracking-[0.14em] text-white/75">Pembayaran</p>
                  {registration.status === 'pending' && paymentIdentity ? (
                    isPaymentExpired ? (
                      <ExpiredPaymentActions />
                    ) : (
                      <>
                        <PaymentDeadline label={countdown.label} tone={countdown.tone} />
                        <MidtransPayButton
                          paymentIdentity={paymentIdentity}
                          onSyncedPaymentStatus={applyPaymentStatusToSession}
                          onFlowEnd={() => void refreshRegistrationStatus()}
                          label="Bayar sekarang"
                          variant="onDark"
                        />
                      </>
                    )
                  ) : (
                    <StatusAction status={registration.status} label={statusUi?.actionLabel ?? statusUi?.label ?? ''} />
                  )}
                  <p className="mt-3 text-xs font-semibold leading-5 text-white/75">
                    {statusUi?.actionNote}
                  </p>
                </div>
              </div>
            </div>
          ) : (
            <div className="rounded-[28px] border border-[#f59e0b]/10 bg-[#fff7ed] p-6 text-[#292524]">
              <p className="font-black">Belum ada data pendaftaran di perangkat ini.</p>
              <p className="mt-2 text-sm font-medium text-[#292524]/70">Silakan daftar terlebih dahulu untuk melihat bukti dan kode pendaftaran Anda.</p>
            </div>
          )}

          {canTakeTicket && ticketCode && registration ? (
            <div className="flex flex-col gap-4 rounded-[26px] border border-emerald-200 bg-emerald-50/70 p-5 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <p className="text-xs font-black uppercase tracking-[0.14em] text-emerald-700">
                  Pembayaran berhasil
                </p>
                <p className="mt-1 text-lg font-black text-emerald-950">Tiket siap diambil</p>
                <p className="mt-1 text-sm font-semibold leading-6 text-emerald-900/70">
                  QR dan kode pendaftaran tersedia di perangkat ini; tidak perlu menunggu email.
                </p>
              </div>
              <button
                type="button"
                onClick={() => setTicket({ name: registration.name, code: ticketCode })}
                className="inline-flex shrink-0 justify-center rounded-full bg-emerald-600 px-6 py-3.5 text-sm font-black text-white shadow-[0_14px_34px_rgba(5,150,105,0.24)] transition hover:bg-emerald-700"
              >
                Ambil Tiket
              </button>
            </div>
          ) : null}

          <div className="flex flex-col gap-3 sm:flex-row">
            <Link
              to={paymentIdentity ? `/booking/details?code=${encodeURIComponent(paymentIdentity)}` : '/booking/details'}
              className={
                canTakeTicket
                  ? 'rounded-full border border-black/10 bg-white px-6 py-4 text-center font-black text-[#292524] shadow-[0_16px_42px_rgba(41,37,36,0.06)] transition hover:border-[#f59e0b] hover:text-[#92400e]'
                  : `rounded-full px-7 py-4 text-center text-base font-black !text-white transition duration-300 hover:!text-white ${primaryActionClass}`
              }
            >
              Lacak Kode
            </Link>
            <Link
              to="/"
              className="rounded-full border border-black/10 bg-white px-6 py-4 text-center font-black text-[#292524] shadow-[0_16px_42px_rgba(41,37,36,0.06)] transition hover:border-[#f59e0b] hover:text-[#92400e]"
            >
              Kembali ke Beranda
            </Link>
          </div>
        </section>
      </main>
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

type InfoProps = {
  label: string
  value: string
}

function Info({ label, value }: InfoProps) {
  return (
    <div className="rounded-[20px] border border-black/6 bg-white/92 p-4 shadow-[0_10px_24px_rgba(41,37,36,0.04)]">
      <p className="text-xs font-black uppercase tracking-[0.12em] text-[#292524]/70">{label}</p>
      <p className="mt-2 break-words font-black text-[#292524]">{value}</p>
    </div>
  )
}

type PaymentMetaProps = {
  label: string
  value: string
}

function PaymentMeta({ label, value }: PaymentMetaProps) {
  return (
    <div className="rounded-[18px] border border-white/14 bg-white/10 p-4 backdrop-blur-sm">
      <p className="text-[11px] font-black uppercase tracking-[0.14em] text-white/75">{label}</p>
      <p className="mt-2 font-black text-white">{value}</p>
    </div>
  )
}

type StatusActionProps = {
  label: string
  status: Registration['status']
}

function StatusAction({ label, status }: StatusActionProps) {
  const actionClass = paymentStatusUi[status].staticActionClass

  if (! actionClass) {
    return null
  }

  return <div className={`${actionClass} !text-white`}>{label}</div>
}
