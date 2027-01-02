import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { MitraLoginForm } from '../components/MitraLoginForm'
import { VoucherScannerModal } from '../components/VoucherScannerModal'
import { ScanQrIcon } from '../components/icons'
import { useMitraSession } from '../hooks/MitraSessionContext'
import {
  bulkRegisterMitra,
  getDistricts,
  getPriceCategories,
  type ApiDistrict,
  type ApiPriceCategory,
  type BulkRegistrationItem,
  type EducationLevel,
  type InstitutionType,
} from '../lib/api'
import { shouldClearMitraToken } from '../lib/mitraSession.mjs'
import { educationLevelLabel } from '../lib/educationLevel.mjs'
import { isValidIndonesianPhone, normalizeIndonesianPhone } from '../lib/phone'
import { applyRowChange } from '../lib/mitraRow.mjs'
import { normalizeVoucherCode, VOUCHER_CODE_LENGTH } from '../lib/voucher.mjs'

const inputClass =
  'mt-1.5 w-full rounded-2xl border border-black/[0.1] bg-white px-4 py-3 text-sm font-medium text-ink shadow-[0_10px_24px_-22px_rgba(17,17,17,0.5)] transition placeholder:text-ink/35 focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/15'
const labelClass = 'text-xs font-black uppercase tracking-[0.14em] text-ink/60'
const errorClass = 'mt-1.5 text-xs font-semibold text-[#b91c1c]'

const educationLevels: EducationLevel[] = ['SD', 'SMP', 'SMA', 'UMUM']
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
  email: string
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
    email: '',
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

  if (!row.email.trim()) {
    errors.email = 'Email wajib diisi untuk mengirim tiket & QR pendaftaran.'
  } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(row.email.trim())) {
    errors.email = 'Format email tidak valid.'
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
    email: row.email.trim(),
    edition: row.edition,
    district_id: Number(row.district_id),
    education_level: row.education_level,
    institution_type: row.institution_type,
    ...(row.institution_type === 'SEKOLAH'
      ? { school_name: row.school_name.trim() }
      : { nik: row.nik.trim(), address: row.address.trim() }),
  }
}

export function MitraDaftarPage() {
  const location = useLocation()
  const { identity, isRestoringSession, markSessionExpired } = useMitraSession()
  const prefillCode = (location.state as { prefillCode?: string } | null)?.prefillCode ?? ''

  const [districts, setDistricts] = useState<ApiDistrict[]>([])
  const [editions, setEditions] = useState<ApiPriceCategory[]>([])
  const [catalogError, setCatalogError] = useState('')

  const [rows, setRows] = useState<ParticipantRow[]>(() => [
    { ...newRow('reguler', ''), voucher_code: normalizeVoucherCode(prefillCode) },
  ])
  const [rowErrors, setRowErrors] = useState<Record<string, RowErrors>>({})
  const [results, setResults] = useState<Record<string, RowResult>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [submitMessage, setSubmitMessage] = useState('')
  const [scanTarget, setScanTarget] = useState<'new' | string | null>(null)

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

  if (isRestoringSession) {
    return (
      <div className="mt-4 rounded-3xl border border-black/[0.06] bg-white p-10 text-center shadow-[0_30px_60px_-50px_rgba(17,17,17,0.5)]">
        <p className="text-sm font-bold text-ink/60">Memeriksa sesi Mitra...</p>
      </div>
    )
  }

  if (!identity) {
    return <MitraLoginForm />
  }

  function updateRow(id: string, field: keyof ParticipantRow, value: string) {
    setRows((current) =>
      current.map((row) => (row.id === id ? applyRowChange(row, field, value) : row)),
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

    setScanTarget(null)

    if (!target) {
      return
    }

    if (target === 'new') {
      // Form sudah terbuka: isi baris terakhir yang masih kosong, atau
      // tambah baris baru di bawah (urutan scan = urutan peserta).
      setRows((current) => {
        const last = current[current.length - 1]

        if (last && last.voucher_code.length === 0) {
          return current.map((row) => (row.id === last.id ? { ...row, voucher_code: code } : row))
        }

        return [...current, { ...newRow(editions[0]?.slug ?? 'reguler', ''), voucher_code: code }]
      })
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
        markSessionExpired()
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

  return (
    <div className="space-y-5">
      <Link
        to="/mitra"
        className="inline-block text-xs font-black uppercase tracking-[0.14em] text-brand underline"
      >
        ← Kembali ke Beranda
      </Link>

      <form onSubmit={handleSubmit} className="rounded-3xl border border-black/[0.08] bg-white p-5 sm:p-7">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h1 className="text-xl font-black tracking-[-0.03em]">Daftarkan peserta</h1>
          <div className="grid w-full grid-cols-2 gap-2 sm:w-auto">
            <button
              type="button"
              onClick={() => openScanner('new')}
              className="inline-flex items-center justify-center gap-1.5 whitespace-nowrap rounded-full border-2 border-brand bg-white px-2.5 py-2 text-[11px] font-black text-brand transition hover:bg-brand hover:text-white sm:px-3 sm:text-xs"
            >
              <ScanQrIcon className="h-3.5 w-3.5 shrink-0 sm:h-4 sm:w-4" />
              Scan voucher
            </button>
            <button
              type="button"
              onClick={addRow}
              className="whitespace-nowrap rounded-full bg-brand px-2.5 py-2 text-[11px] font-black text-white transition hover:bg-brand-dark sm:px-3 sm:text-xs"
            >
              Tambah peserta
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
                      Scan QR pada voucher, atau ketik 6 karakter kode.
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
                    <span className={labelClass}>Email Peserta</span>
                    <input
                      type="email"
                      inputMode="email"
                      autoComplete="email"
                      value={row.email}
                      placeholder="peserta@email.com"
                      onChange={(event) => updateRow(row.id, 'email', event.target.value)}
                      className={inputClass}
                    />
                    <span className="text-[11px] font-semibold text-ink/45">
                      Tiket pendaftaran (kode + QR) dikirim ke email ini.
                    </span>
                    {errors.email ? <span className={errorClass}>{errors.email}</span> : null}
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
                          {educationLevelLabel(level)}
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
                  result.success ? (
                    <div className="mt-3 rounded-2xl bg-[#ecfdf5] p-3 text-xs font-bold text-[#047857]">
                      <p>
                        Berhasil. Kode pendaftaran: {result.registration_code ?? '-'}. Tiket &amp; QR dikirim ke email
                        peserta.
                      </p>
                      {result.registration_code ? (
                        <a
                          href={`https://wa.me/${normalizeIndonesianPhone(row.phone_number)}?text=${encodeURIComponent(
                            `Halo ${row.name}, pendaftaran Anda berhasil.\nKode pendaftaran: ${result.registration_code}\nCek status: ${window.location.origin}/booking/details?code=${encodeURIComponent(result.registration_code)}`,
                          )}`}
                          target="_blank"
                          rel="noreferrer"
                          className="mt-2 inline-flex rounded-full bg-brand px-3.5 py-1.5 text-[11px] font-black text-white transition hover:bg-brand-dark"
                        >
                          Kirim ke WhatsApp
                        </a>
                      ) : null}
                    </div>
                  ) : (
                    <p className="mt-3 rounded-2xl bg-[#fef2f2] p-3 text-xs font-bold text-[#b91c1c]">
                      Gagal: {result.error ?? 'Tidak diketahui'}
                    </p>
                  )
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

      {scanTarget ? (
        <VoucherScannerModal
          continuous={scanTarget === 'new'}
          isDuplicate={(code) =>
            rows.some((row) => row.voucher_code === code && (scanTarget === 'new' || row.id !== scanTarget))
          }
          onScan={handleScan}
          onClose={() => setScanTarget(null)}
        />
      ) : null}
    </div>
  )
}
