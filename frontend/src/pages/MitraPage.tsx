import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { AppNavbar } from '../components/AppNavbar'
import { MobileAppNavigation } from '../components/MobileAppNavigation'
import { VoucherPrintModal } from '../components/VoucherPrintModal'
import { VoucherQr } from '../components/VoucherQr'
import { VoucherScannerModal } from '../components/VoucherScannerModal'
import { ScanQrIcon } from '../components/icons'
import {
  bulkRegisterMitra,
  getDistricts,
  getMitraMe,
  getMyVouchers,
  getPriceCategories,
  mitraLogin,
  mitraLogout,
  type ApiDistrict,
  type ApiPriceCategory,
  type BulkRegistrationItem,
  type EducationLevel,
  type InstitutionType,
  type MitraIdentity,
  type MitraVoucher,
} from '../lib/api'
import { BRAND_COLOR, PROGRAM_NAME, TAGLINE } from '../lib/brand'
import {
  clearMitraToken,
  readMitraToken,
  saveAudience,
  saveMitraToken,
  shouldClearMitraToken,
} from '../lib/mitraSession.mjs'
import { isValidIndonesianPhone, normalizeIndonesianPhone } from '../lib/phone'
import { normalizeVoucherCode, VOUCHER_CODE_LENGTH } from '../lib/voucher.mjs'

const inputClass =
  'mt-1.5 w-full rounded-2xl border border-black/[0.1] bg-white px-4 py-3 text-sm font-medium text-ink shadow-[0_10px_24px_-22px_rgba(17,17,17,0.5)] transition placeholder:text-ink/35 focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15'
const labelClass = 'text-xs font-black uppercase tracking-[0.14em] text-ink/60'
const errorClass = 'mt-1.5 text-xs font-semibold text-[#b91c1c]'

const educationLevels: EducationLevel[] = ['SD', 'SMP', 'SMA', 'UMUM']
const VOUCHERS_PER_PAGE = 12
const PRINT_QUANTITY_PRESETS = [10, 25, 50, 100]
const institutionChoices: { value: InstitutionType; label: string }[] = [
  { value: 'SEKOLAH', label: 'Sekolah' },
  { value: 'MASJID', label: 'Masjid' },
  { value: 'UMUM', label: 'Umum / Lembaga / Perguruan Tinggi' },
]

type ParticipantRow = {
  id: string
  voucher_code: string
  name: string
  phone_number: string
  edition: string
  district_id: string
  education_level: EducationLevel
  institution_type: InstitutionType
  school_name: string
  nik: string
  address: string
}

type RowErrors = Partial<Record<keyof ParticipantRow, string>>

type RowResult = {
  success: boolean
  registration_code: string | null
  error: string | null
}

type VoucherFilter = 'semua' | 'tersisa' | 'terpakai'

function createId(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID()
  }

  return `row-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`
}

function newRow(edition: string, districtId: string): ParticipantRow {
  return {
    id: createId(),
    voucher_code: '',
    name: '',
    phone_number: '',
    edition,
    district_id: districtId,
    education_level: 'SMA',
    institution_type: 'SEKOLAH',
    school_name: '',
    nik: '',
    address: '',
  }
}

function validateRow(row: ParticipantRow): RowErrors {
  const errors: RowErrors = {}

  if (row.voucher_code.length !== VOUCHER_CODE_LENGTH) {
    errors.voucher_code = `Kode voucher harus ${VOUCHER_CODE_LENGTH} karakter.`
  }

  if (!row.name.trim()) {
    errors.name = 'Nama peserta wajib diisi.'
  }

  if (!isValidIndonesianPhone(row.phone_number)) {
    errors.phone_number = 'Nomor WhatsApp tidak valid.'
  }

  if (!row.district_id) {
    errors.district_id = 'Pilih kecamatan.'
  }

  if (!row.edition) {
    errors.edition = 'Pilih kategori pendaftaran.'
  }

  if (row.institution_type === 'SEKOLAH') {
    if (!row.school_name.trim()) {
      errors.school_name = 'Nama sekolah wajib diisi.'
    }
  } else {
    if (!/^\d{16}$/.test(row.nik)) {
      errors.nik = 'NIK harus 16 digit.'
    }

    if (!row.address.trim()) {
      errors.address = 'Alamat wajib diisi.'
    }
  }

  return errors
}

function toBulkItem(row: ParticipantRow): BulkRegistrationItem {
  return {
    voucher_code: row.voucher_code,
    name: row.name.trim(),
    phone_number: normalizeIndonesianPhone(row.phone_number),
    edition: row.edition,
    district_id: Number(row.district_id),
    education_level: row.education_level,
    institution_type: row.institution_type,
    ...(row.institution_type === 'SEKOLAH'
      ? { school_name: row.school_name.trim() }
      : { nik: row.nik.trim(), address: row.address.trim() }),
  }
}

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
  const [phone, setPhone] = useState('')
  const [pin, setPin] = useState('')
  const [identity, setIdentity] = useState<MitraIdentity | null>(null)
  const [isLoggingIn, setIsLoggingIn] = useState(false)
  const [isRestoringSession, setIsRestoringSession] = useState(() => readMitraToken() !== null)
  const [loginError, setLoginError] = useState('')

  const [vouchers, setVouchers] = useState<MitraVoucher[]>([])
  const [voucherError, setVoucherError] = useState('')
  const [isLoadingVouchers, setIsLoadingVouchers] = useState(false)
  const [printVouchers, setPrintVouchers] = useState<MitraVoucher[] | null>(null)
  const [voucherPage, setVoucherPage] = useState(1)
  const [voucherFilter, setVoucherFilter] = useState<VoucherFilter>('semua')
  const [printQuantity, setPrintQuantity] = useState(50)
  const [isRegistrationOpen, setIsRegistrationOpen] = useState(false)
  const [scanTarget, setScanTarget] = useState<'new' | string | null>(null)

  const [districts, setDistricts] = useState<ApiDistrict[]>([])
  const [editions, setEditions] = useState<ApiPriceCategory[]>([])
  const [catalogError, setCatalogError] = useState('')

  const [rows, setRows] = useState<ParticipantRow[]>([newRow('reguler', '')])
  const [rowErrors, setRowErrors] = useState<Record<string, RowErrors>>({})
  const [results, setResults] = useState<Record<string, RowResult>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [submitMessage, setSubmitMessage] = useState('')

  useEffect(() => {
    let isMounted = true

    async function loadCatalog() {
      try {
        const [districtResponse, categoryResponse] = await Promise.all([getDistricts(), getPriceCategories()])

        if (!isMounted) {
          return
        }

        setDistricts(districtResponse)
        setEditions(categoryResponse.filter((category) => !category.requires_pin))
      } catch (error) {
        if (isMounted) {
          setCatalogError(error instanceof Error ? error.message : 'Data kecamatan belum dapat dimuat.')
        }
      }
    }

    void loadCatalog()

    return () => {
      isMounted = false
    }
  }, [])

  async function loadVouchers() {
    setIsLoadingVouchers(true)
    setVoucherError('')

    try {
      const fetched = await getMyVouchers()
      setVouchers([...fetched].sort((a, b) => statusRank(a.status) - statusRank(b.status)))
    } catch (error) {
      if (shouldClearMitraToken(error)) {
        clearMitraToken()
        setIdentity(null)
        setLoginError('Sesi Mitra berakhir. Silakan masuk kembali dengan PIN Anda.')
      }
      setVoucherError(error instanceof Error ? error.message : 'Voucher belum dapat dimuat.')
    } finally {
      setIsLoadingVouchers(false)
    }
  }

  useEffect(() => {
    let active = true
    const token = readMitraToken()

    if (!token) {
      return
    }

    void (async () => {
      try {
        const me = await getMitraMe()
        if (!active) return
        setIdentity(me)
        await loadVouchers()
      } catch (error) {
        if (shouldClearMitraToken(error)) {
          clearMitraToken()
        }
        if (active) {
          setLoginError(
            shouldClearMitraToken(error)
              ? 'Sesi Mitra berakhir. Silakan masuk kembali dengan PIN Anda.'
              : 'Tidak dapat memeriksa sesi. Periksa koneksi lalu masuk kembali.',
          )
        }
      } finally {
        if (active) setIsRestoringSession(false)
      }
    })()

    return () => {
      active = false
    }
  }, [])

  async function handleLogin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setLoginError('')
    setIsLoggingIn(true)

    const normalizedPhone = normalizeIndonesianPhone(phone)

    try {
      const session = await mitraLogin(normalizedPhone, pin)
      saveMitraToken(session.token)
      saveAudience('mitra')
      setIdentity(session)
      setPhone(normalizedPhone)
      await loadVouchers()
    } catch (error) {
      setLoginError(error instanceof Error ? error.message : 'Login Mitra gagal. Periksa nomor HP dan PIN.')
    } finally {
      setIsLoggingIn(false)
    }
  }

  async function logout() {
    try {
      await mitraLogout()
    } catch {
      // Token mungkin sudah tidak valid; sesi lokal tetap dibersihkan.
    }

    clearMitraToken()
    setIdentity(null)
    setPin('')
    setVouchers([])
    setPrintVouchers(null)
    setVoucherPage(1)
    setVoucherFilter('semua')
    setVoucherError('')
    setResults({})
    setSubmitMessage('')
  }

  function switchToPeserta() {
    saveAudience('peserta')
    navigate('/')
  }

  function updateRow(id: string, field: keyof ParticipantRow, value: string) {
    setRows((current) =>
      current.map((row) => {
        if (row.id !== id) {
          return row
        }

        if (field === 'voucher_code') {
          return { ...row, voucher_code: normalizeVoucherCode(value) }
        }

        if (field === 'nik') {
          return { ...row, nik: value.replace(/\D/g, '').slice(0, 16) }
        }

        return { ...row, [field]: value }
      }),
    )

    setRowErrors((current) => {
      if (!current[id]) {
        return current
      }

      const next = { ...current }
      delete next[id]
      return next
    })
  }

  function addRow() {
    setRows((current) => [...current, newRow(editions[0]?.slug ?? 'reguler', '')])
  }

  function openScanner(target: string) {
    setScanTarget(target)
  }

  function handleScan(code: string) {
    const target = scanTarget
    const wasRegistrationOpen = isRegistrationOpen

    setScanTarget(null)

    if (!target) {
      return
    }

    if (target === 'new') {
      // Scan dari tombol utama saat form pendaftaran tertutup = mulai
      // pendaftaran baru. Baris lama tidak boleh terbawa: kode terakhir yang
      // di-scan harus menggantikan kode sebelumnya.
      if (!wasRegistrationOpen) {
        const fresh = { ...newRow(editions[0]?.slug ?? 'reguler', ''), voucher_code: code }
        setRows([fresh])
        setRowErrors({})
        setResults({})
        setSubmitMessage('')
        setIsRegistrationOpen(true)
        return
      }

      // Form sudah terbuka: isi baris terakhir yang masih kosong, atau
      // tambah baris baru di bawah (urutan scan = urutan peserta).
      setRows((current) => {
        const last = current[current.length - 1]

        if (last && last.voucher_code.length === 0) {
          return current.map((row) => (row.id === last.id ? { ...row, voucher_code: code } : row))
        }

        return [...current, { ...newRow(editions[0]?.slug ?? 'reguler', ''), voucher_code: code }]
      })
      setIsRegistrationOpen(true)
      return
    }

    updateRow(target, 'voucher_code', code)
  }

  function removeRow(id: string) {
    setRows((current) => (current.length > 1 ? current.filter((row) => row.id !== id) : current))
    setResults((current) => {
      const next = { ...current }
      delete next[id]
      return next
    })
  }

  async function sendRows(targetRows: ParticipantRow[]) {
    if (!identity) {
      return
    }

    setIsSubmitting(true)
    setSubmitMessage('')

    try {
      const response = await bulkRegisterMitra({
        idempotency_key: createId(),
        registrations: targetRows.map(toBulkItem),
      })

      setResults((current) => {
        const next = { ...current }
        for (const result of response) {
          const row = targetRows[result.index]
          if (row) {
            next[row.id] = {
              success: result.success,
              registration_code: result.registration_code,
              error: result.error,
            }
          }
        }
        return next
      })

      const failed = response.filter((result) => !result.success).length
      setSubmitMessage(
        failed === 0
          ? `${response.length} peserta berhasil didaftarkan.`
          : `${response.length - failed} peserta berhasil, ${failed} gagal. Periksa alasan di tiap baris.`,
      )
    } catch (error) {
      if (shouldClearMitraToken(error)) {
        clearMitraToken()
        setIdentity(null)
        setLoginError('Sesi Mitra berakhir. Silakan masuk kembali dengan PIN Anda.')
      }
      setSubmitMessage(error instanceof Error ? error.message : 'Pendaftaran belum dapat diproses. Coba lagi.')
    } finally {
      setIsSubmitting(false)
    }
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()

    const nextErrors: Record<string, RowErrors> = {}
    for (const row of rows) {
      const errors = validateRow(row)
      if (Object.keys(errors).length > 0) {
        nextErrors[row.id] = errors
      }
    }

    setRowErrors(nextErrors)

    if (Object.keys(nextErrors).length > 0) {
      setSubmitMessage('Ada isian yang perlu diperiksa sebelum dikirim.')
      return
    }

    await sendRows(rows)
  }

  async function retryFailed() {
    const failedRows = rows.filter((row) => results[row.id] && !results[row.id].success)

    if (failedRows.length > 0) {
      await sendRows(failedRows)
    }
  }

  const hasFailedResults = Object.values(results).some((result) => !result.success)
  const successCount = Object.values(results).filter((result) => result.success).length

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
    <div className="min-h-dvh bg-cream text-ink">
      <AppNavbar />

      <main className="mx-auto w-full max-w-[820px] px-5 pb-28 pt-10 sm:pt-14 lg:pb-20">
        {isRestoringSession ? (
          <div className="mt-8 rounded-3xl border border-black/[0.06] bg-white p-10 text-center shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]">
            <p className="text-sm font-bold text-ink/60">Memeriksa sesi Mitra...</p>
          </div>
        ) : !identity ? (
            <form
              onSubmit={handleLogin}
              className="mt-8 rounded-3xl border border-black/[0.06] bg-gold-soft/20 p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)] sm:p-9"
            >
              <h2 className="text-xl font-black tracking-[-0.03em]">Masuk sebagai Mitra</h2>

              <div className="mt-5 grid gap-4">
                <label className="flex flex-col gap-1">
                  <span className={labelClass}>Nomor HP</span>
                  <input
                    type="tel"
                    inputMode="tel"
                    value={phone}
                    placeholder="Contoh: 081234567890"
                    onChange={(event) => setPhone(event.target.value)}
                    className={inputClass}
                  />
                </label>

                <label className="flex flex-col gap-1">
                  <span className={labelClass}>PIN</span>
                  <input
                    type="password"
                    inputMode="numeric"
                    pattern="[0-9]*"
                    value={pin}
                    placeholder="Masukkan PIN Anda"
                    onChange={(event) => setPin(event.target.value)}
                    className={inputClass}
                  />
                </label>
              </div>

              {loginError ? <p className="mt-4 rounded-2xl bg-[#fef2f2] p-4 text-sm font-bold text-[#b91c1c]">{loginError}</p> : null}

              <button
                type="submit"
                disabled={isLoggingIn || !phone || !pin}
                className="mt-6 w-full rounded-full bg-brand px-6 py-3.5 font-black text-white transition hover:bg-brand-dark disabled:cursor-not-allowed disabled:opacity-50"
              >
                {isLoggingIn ? 'Memeriksa...' : 'Masuk'}
              </button>

              <Link
                to="/mitra/checkout"
                className="mt-4 block w-full text-center text-xs font-bold text-brand underline"
              >
                Belum punya akun? Beli voucher untuk menjadi Mitra
              </Link>
            </form>
        ) : (
          <div className="mt-8 space-y-6">
            <section className="rounded-3xl border border-black/[0.06] bg-white p-6 shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]">
              <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                  <p className="text-xs font-black uppercase tracking-[0.14em] text-ink/50">Masuk sebagai</p>
                  <p className="mt-1 text-lg font-black">{identity.name ?? 'Mitra'}</p>
                  <p className="text-sm font-semibold text-ink/60">{identity.phone_number ?? phone}</p>
                </div>
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    onClick={switchToPeserta}
                    className="rounded-full border border-black/10 px-4 py-2 text-xs font-bold text-ink/70 transition hover:bg-black/[0.04]"
                  >
                    Mode peserta
                  </button>
                  <button
                    type="button"
                    onClick={logout}
                    className="rounded-full border border-black/10 px-4 py-2 text-xs font-bold text-ink/70 transition hover:bg-black/[0.04]"
                  >
                    Keluar
                  </button>
                </div>
              </div>

              <Link
                to="/mitra/checkout"
                className="mt-5 flex items-center justify-between gap-3 rounded-2xl bg-brand px-5 py-4 text-white shadow-[0_18px_40px_-18px_rgba(0,0,0,0.55)] transition hover:bg-brand-dark"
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
                    onClick={() => void loadVouchers()}
                    disabled={isLoadingVouchers}
                    className="rounded-full border border-black/10 px-3 py-1.5 text-xs font-bold text-ink/70 transition hover:bg-black/[0.04] disabled:opacity-50"
                  >
                    {isLoadingVouchers ? 'Memuat...' : 'Muat ulang'}
                  </button>
                </div>
              </div>

              <button
                type="button"
                onClick={() => setIsRegistrationOpen(true)}
                className="mt-4 flex w-full items-center justify-center gap-2 rounded-2xl bg-brand px-6 py-4 text-base font-black text-white shadow-[0_18px_40px_-18px_rgba(0,0,0,0.55)] transition hover:bg-brand-dark"
              >
                Daftarkan peserta
                <span className="text-lg leading-none">→</span>
              </button>

              <button
                type="button"
                onClick={() => openScanner('new')}
                className="mt-3 flex w-full items-center justify-center gap-2 rounded-2xl border-2 border-brand bg-white px-6 py-3.5 text-base font-black text-brand shadow-[0_14px_32px_-20px_rgba(0,0,0,0.45)] transition hover:bg-brand hover:text-white"
              >
                <ScanQrIcon className="h-5 w-5" />
                Scan QR voucher
              </button>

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
                          className={`relative flex flex-col justify-between overflow-hidden rounded-2xl border border-black/[0.08] bg-white p-4 shadow-[0_10px_24px_-22px_rgba(17,17,17,0.5)] ${
                            isUsed ? 'opacity-80' : ''
                          }`}
                        >
                          {isUsed ? (
                            <div className="pointer-events-none absolute inset-0 z-10 flex items-center justify-center rounded-2xl bg-ink/40">
                              <span className="rounded-full bg-white/95 px-3 py-1 text-[10px] font-black uppercase tracking-[0.12em] text-ink shadow-sm">
                                Sudah terpakai
                              </span>
                            </div>
                          ) : null}
                          <div className={isUsed ? 'grayscale' : ''}>
                            <p className="font-mono text-base font-black tracking-[0.12em] text-ink">{voucher.code}</p>
                            <span className={`mt-1 inline-block rounded-full px-2.5 py-0.5 text-[10px] font-black uppercase ${statusBadgeClass(voucher.status)}`}>
                              {voucher.status}
                            </span>
                            <div className="mt-3 flex justify-center">
                              <VoucherQr code={voucher.code} className="h-28 w-28 rounded-lg bg-white p-1" />
                            </div>
                            <p className="mt-1 text-center text-[9px] font-bold uppercase tracking-[0.12em] text-ink/35">Scan kode</p>
                            {voucherMeta(voucher).length > 0 ? (
                              <p className="mt-2 text-[11px] font-semibold leading-4 text-ink/55">{voucherMeta(voucher).join(' · ')}</p>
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

            {isRegistrationOpen ? (
              <div
                className="fixed inset-0 z-[70] flex items-start justify-center overflow-y-auto bg-black/60 p-4 pt-[calc(var(--app-safe-top)+1rem)] pb-[calc(var(--app-safe-bottom)+1rem)] sm:items-center sm:p-8"
                role="dialog"
                aria-modal="true"
                aria-label="Daftarkan peserta"
              >
                <div className="my-auto w-full max-w-3xl rounded-3xl bg-cream p-5 shadow-2xl sm:p-8">
                  <form
                    onSubmit={handleSubmit}
                    className="rounded-3xl border border-black/[0.08] bg-white p-5 sm:p-7"
                  >
                    <div className="flex flex-wrap items-center justify-between gap-3">
                      <h2 className="text-xl font-black tracking-[-0.03em]">Daftarkan peserta</h2>
                      <div className="flex flex-wrap gap-2">
                        <button
                          type="button"
                          onClick={() => openScanner('new')}
                          className="inline-flex items-center gap-1.5 rounded-full border-2 border-brand bg-white px-4 py-2 text-xs font-black text-brand transition hover:bg-brand hover:text-white"
                        >
                          <ScanQrIcon className="h-4 w-4" />
                          Scan beruntun
                        </button>
                        <button
                          type="button"
                          onClick={addRow}
                          className="rounded-full bg-brand px-4 py-2 text-xs font-black text-white transition hover:bg-brand-dark"
                        >
                          Tambah baris
                        </button>
                        <button
                          type="button"
                          onClick={() => setIsRegistrationOpen(false)}
                          className="rounded-full border border-black/10 px-4 py-2 text-xs font-black text-ink/70 transition hover:bg-black/[0.04]"
                        >
                          Tutup
                        </button>
                      </div>
                    </div>

              {catalogError ? <p className="mt-4 rounded-2xl bg-[#fef2f2] p-4 text-sm font-bold text-[#b91c1c]">{catalogError}</p> : null}

              <div className="mt-5 space-y-5">
                {rows.map((row, index) => {
                  const errors = rowErrors[row.id] ?? {}
                  const result = results[row.id]

                  return (
                    <div key={row.id} className="rounded-3xl border border-black/[0.08] bg-white p-4 sm:p-5">
                      <div className="flex items-center justify-between gap-3">
                        <p className="text-xs font-black uppercase tracking-[0.14em] text-ink/50">Peserta {index + 1}</p>
                        {rows.length > 1 ? (
                          <button
                            type="button"
                            onClick={() => removeRow(row.id)}
                            className="rounded-full px-3 py-1 text-xs font-bold text-[#b91c1c] transition hover:bg-[#fef2f2]"
                          >
                            Hapus
                          </button>
                        ) : null}
                      </div>

                      <div className="mt-3 grid gap-3 sm:grid-cols-2">
                        <div className="flex flex-col gap-1 sm:col-span-2">
                          <label className="flex flex-col gap-1">
                            <span className={labelClass}>Kode Voucher</span>
                            <div className="flex gap-2">
                              <input
                                value={row.voucher_code}
                                maxLength={VOUCHER_CODE_LENGTH}
                                placeholder="Contoh: AB2C3D"
                                onChange={(event) => updateRow(row.id, 'voucher_code', event.target.value)}
                                className={`${inputClass} min-w-0 flex-1 font-mono uppercase tracking-[0.2em]`}
                              />
                              <button
                                type="button"
                                onClick={() => openScanner(row.id)}
                                className="mt-1.5 inline-flex shrink-0 items-center justify-center gap-1.5 rounded-2xl bg-brand px-4 text-xs font-black text-white transition hover:bg-brand-dark"
                              >
                                <ScanQrIcon className="h-4 w-4" />
                                Scan QR
                              </button>
                            </div>
                          </label>
                          <span className="text-[11px] font-semibold text-ink/45">
                            Scan QR voucher atau ketik kode {VOUCHER_CODE_LENGTH} karakter.
                          </span>
                          {errors.voucher_code ? <span className={errorClass}>{errors.voucher_code}</span> : null}
                        </div>

                        <label className="flex flex-col gap-1">
                          <span className={labelClass}>Nama Peserta</span>
                          <input
                            value={row.name}
                            placeholder="Sesuai kartu identitas"
                            onChange={(event) => updateRow(row.id, 'name', event.target.value)}
                            className={inputClass}
                          />
                          {errors.name ? <span className={errorClass}>{errors.name}</span> : null}
                        </label>

                        <label className="flex flex-col gap-1">
                          <span className={labelClass}>Nomor WhatsApp</span>
                          <input
                            type="tel"
                            inputMode="tel"
                            value={row.phone_number}
                            placeholder="081234567890"
                            onChange={(event) => updateRow(row.id, 'phone_number', event.target.value)}
                            className={inputClass}
                          />
                          {errors.phone_number ? <span className={errorClass}>{errors.phone_number}</span> : null}
                        </label>

                        <label className="flex flex-col gap-1">
                          <span className={labelClass}>Kecamatan</span>
                          <select
                            value={row.district_id}
                            onChange={(event) => updateRow(row.id, 'district_id', event.target.value)}
                            className={inputClass}
                          >
                            <option value="">Pilih kecamatan</option>
                            {districts.map((district) => (
                              <option key={district.id} value={district.id}>
                                {district.name}
                              </option>
                            ))}
                          </select>
                          {errors.district_id ? <span className={errorClass}>{errors.district_id}</span> : null}
                        </label>

                        <label className="flex flex-col gap-1">
                          <span className={labelClass}>Kategori Pendaftaran</span>
                          <select
                            value={row.edition}
                            onChange={(event) => updateRow(row.id, 'edition', event.target.value)}
                            className={inputClass}
                          >
                            {editions.length === 0 ? <option value="reguler">Reguler</option> : null}
                            {editions.map((edition) => (
                              <option key={edition.slug} value={edition.slug}>
                                {edition.name}
                              </option>
                            ))}
                          </select>
                          {errors.edition ? <span className={errorClass}>{errors.edition}</span> : null}
                        </label>

                        <label className="flex flex-col gap-1">
                          <span className={labelClass}>Jenjang</span>
                          <select
                            value={row.education_level}
                            onChange={(event) => updateRow(row.id, 'education_level', event.target.value)}
                            className={inputClass}
                          >
                            {educationLevels.map((level) => (
                              <option key={level} value={level}>
                                {level}
                              </option>
                            ))}
                          </select>
                        </label>

                        <label className="flex flex-col gap-1">
                          <span className={labelClass}>Asal Peserta</span>
                          <select
                            value={row.institution_type}
                            onChange={(event) => updateRow(row.id, 'institution_type', event.target.value)}
                            className={inputClass}
                          >
                            {institutionChoices.map((choice) => (
                              <option key={choice.value} value={choice.value}>
                                {choice.label}
                              </option>
                            ))}
                          </select>
                        </label>

                        {row.institution_type === 'SEKOLAH' ? (
                          <label className="flex flex-col gap-1 sm:col-span-2">
                            <span className={labelClass}>Nama Sekolah</span>
                            <input
                              value={row.school_name}
                              placeholder="Nama sekolah peserta"
                              onChange={(event) => updateRow(row.id, 'school_name', event.target.value)}
                              className={inputClass}
                            />
                            {errors.school_name ? <span className={errorClass}>{errors.school_name}</span> : null}
                          </label>
                        ) : (
                          <>
                            <label className="flex flex-col gap-1">
                              <span className={labelClass}>NIK</span>
                              <input
                                inputMode="numeric"
                                value={row.nik}
                                maxLength={16}
                                placeholder="16 digit sesuai KTP"
                                onChange={(event) => updateRow(row.id, 'nik', event.target.value)}
                                className={inputClass}
                              />
                              {errors.nik ? <span className={errorClass}>{errors.nik}</span> : null}
                            </label>

                            <label className="flex flex-col gap-1 sm:col-span-2">
                              <span className={labelClass}>Alamat Lengkap</span>
                              <textarea
                                value={row.address}
                                rows={2}
                                maxLength={500}
                                placeholder="Jalan, RT/RW, kelurahan, kecamatan, kota, kode pos"
                                onChange={(event) => updateRow(row.id, 'address', event.target.value)}
                                className={inputClass}
                              />
                              {errors.address ? <span className={errorClass}>{errors.address}</span> : null}
                            </label>
                          </>
                        )}
                      </div>

                      {result ? (
                        <p
                          className={`mt-3 rounded-2xl p-3 text-xs font-bold ${
                            result.success ? 'bg-[#ecfdf5] text-[#047857]' : 'bg-[#fef2f2] text-[#b91c1c]'
                          }`}
                        >
                          {result.success
                            ? `Berhasil. Kode pendaftaran: ${result.registration_code ?? '-'}`
                            : `Gagal: ${result.error ?? 'Tidak diketahui'}`}
                        </p>
                      ) : null}
                    </div>
                  )
                })}
              </div>

              {submitMessage ? (
                <p className="mt-5 rounded-2xl bg-white p-4 text-sm font-bold leading-6 text-ink/70">{submitMessage}</p>
              ) : null}

              {successCount > 0 ? (
                <p className="mt-3 text-xs font-bold text-[#047857]">{successCount} peserta sudah berhasil.</p>
              ) : null}

              <div className="mt-6 flex flex-col gap-3 sm:flex-row">
                <button
                  type="submit"
                  disabled={isSubmitting}
                  className="flex-1 rounded-full bg-brand px-6 py-3.5 font-black text-white transition hover:bg-brand-dark disabled:cursor-not-allowed disabled:opacity-50"
                >
                  {isSubmitting ? 'Mendaftarkan...' : 'Kirim pendaftaran'}
                </button>

                {hasFailedResults ? (
                  <button
                    type="button"
                    onClick={() => void retryFailed()}
                    disabled={isSubmitting}
                    className="rounded-full border border-brand px-6 py-3.5 font-black text-brand transition hover:bg-brand hover:text-white disabled:cursor-not-allowed disabled:opacity-50"
                  >
                    Ulangi yang gagal
                  </button>
                ) : null}
                  </div>
                </form>
                </div>
              </div>
            ) : null}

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

            {scanTarget ? (
              <VoucherScannerModal
                continuous={scanTarget === 'new'}
                isDuplicate={(code) =>
                  rows.some(
                    (row) => row.voucher_code === code && (scanTarget === 'new' || row.id !== scanTarget),
                  )
                }
                onScan={handleScan}
                onClose={() => setScanTarget(null)}
              />
            ) : null}
          </div>
        )}
      </main>

      <MobileAppNavigation />
    </div>
  )
}
