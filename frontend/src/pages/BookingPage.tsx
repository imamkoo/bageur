import { useEffect, useMemo, useState } from 'react'
import type { FormEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { AppNavbar } from '../components/AppNavbar'
import { CommunitySelector } from '../components/CommunitySelector'
import { SearchableSchoolSelect } from '../components/SearchableSchoolSelect'
import { useHut500Data } from '../hooks/useHut500Data'
import {
  createRegistration,
  fetchMosques,
  fetchSchoolNameMatches,
  getRegistrationCampaignStatus,
  getSchoolOptions,
  getUniversities,
  saveLastRegistration,
  verifyPriceCategoryPin,
  verifyVoucher,
  type ApiCommunity,
  type ApiCommunityPeriod,
  type ApiMosque,
  type ApiOption,
  type ApiUniversity,
  type InstitutionType,
  type RegistrationCampaignStatus,
  type SchoolNameMatch,
} from '../lib/api'
import { campaignGateState } from '../lib/campaign-gate.mjs'
import { EDUCATION_LEVEL_OPTIONS } from '../lib/educationLevel.mjs'
import { editionDescriptions, getEditionBenefits, isPublicEdition, toEdition, type VipInvitation } from '../lib/editions'
import { isValidIndonesianPhone, normalizeIndonesianPhone } from '../lib/phone'
import { formatRupiah, getBasePrice } from '../lib/payment'
import { normalizeVoucherCode, VOUCHER_CODE_LENGTH } from '../lib/voucher.mjs'

type EducationLevel = 'SD' | 'SMP' | 'SMA' | 'UMUM'

type FormValues = {
  name: string
  phone_number: string
  school_name: string
  mosque_id: string
  university_id: string
  custom_school_name: string
  email: string
  district_id: string
  education_level: EducationLevel
  institution_type: InstitutionType
  edition: string
  nik: string
  address: string
  community_id: string
  period_id: string
  period_status: string
  voucher_code: string
}

type FormErrorKey = keyof FormValues | 'address_confirmation'
type FormErrors = Partial<Record<FormErrorKey, string>>
type SchoolMatchState = {
  query: string
  districtId: string
  educationLevel: EducationLevel
  matches: SchoolNameMatch[]
}

const initialValues: FormValues = {
  name: '',
  phone_number: '',
  school_name: '',
  mosque_id: '',
  university_id: '',
  custom_school_name: '',
  email: '',
  district_id: '',
  education_level: 'SMA',
  institution_type: 'SEKOLAH',
  edition: 'reguler',
  nik: '',
  address: '',
  community_id: '',
  period_id: '',
  period_status: '',
  voucher_code: '',
}

const institutionChoices: { value: InstitutionType; label: string }[] = [
  { value: 'SEKOLAH', label: 'Sekolah' },
  { value: 'MASJID', label: 'Masjid' },
  { value: 'KOMUNITAS', label: 'Komunitas' },
  { value: 'UNIVERSITAS', label: 'Universitas' },
  { value: 'UMUM', label: 'Umum / Lembaga' },
]

function institutionNameLabel(institutionType: InstitutionType): string {
  switch (institutionType) {
    case 'MASJID':
      return 'Nama Masjid'
    case 'KOMUNITAS':
      return 'Nama Komunitas'
    case 'UNIVERSITAS':
      return 'Nama Universitas / Kampus'
    case 'UMUM':
      return 'Nama Lembaga / Instansi'
    case 'SEKOLAH':
      return 'Nama Sekolah'
    default:
      return 'Instansi / Perguruan Tinggi'
  }
}

function institutionNamePlaceholder(institutionType: InstitutionType): string {
  switch (institutionType) {
    case 'MASJID':
      return 'Contoh: Masjid Al-Azhar Kebayoran'
    case 'KOMUNITAS':
      return 'Contoh: Komunitas Literasi Bandung'
    case 'UMUM':
      return 'Contoh: Yayasan / perusahaan / instansi'
    default:
      return 'Cari sekolah Anda'
  }
}

function institutionPersonalDocsLabel(institutionType: InstitutionType): string {
  switch (institutionType) {
    case 'MASJID':
      return 'masjid'
    case 'KOMUNITAS':
      return 'komunitas'
    case 'UNIVERSITAS':
      return 'mahasiswa perguruan tinggi'
    case 'UMUM':
      return 'lembaga atau instansi'
    default:
      return 'sekolah'
  }
}

function requiresPersonalDocs(values: Pick<FormValues, 'institution_type'>) {
  // NIK & alamat wajib bagi peserta non-sekolah (masjid, komunitas, umum),
  // karena verifikasi tidak bisa melalui institusi sekolah formal.
  return values.institution_type !== 'SEKOLAH'
}

// Harus sinkron dengan aturan backend (RegistrationController):
//   - Reguler (default): Sekolah, Masjid, Komunitas, Umum
//   - VIP: Masjid, Komunitas, Umum (Sekolah TIDAK diizinkan)
//   - Kampung: tidak dipublikasikan untuk pendaftaran baru (hanya data historis)
function allowedInstitutionTypes(edition: string): InstitutionType[] {
  if (edition === 'vip') {
    return ['MASJID', 'KOMUNITAS', 'UMUM']
  }
  return ['SEKOLAH', 'MASJID', 'KOMUNITAS', 'UNIVERSITAS', 'UMUM']
}

// Saat edisi berubah, pastikan institusi yang dipilih masih diizinkan. Kalau
// tidak, pindah ke opsi valid yang paling umum untuk edisi itu.
function sanitizeInstitutionForEdition(
  institution: InstitutionType,
  edition: string,
): InstitutionType {
  const allowed = allowedInstitutionTypes(edition)
  if (allowed.includes(institution)) {
    return institution
  }
  // Reguler: kembali ke Sekolah (jalur paling umum). VIP: kembali ke Umum
  // (kategori netral non-sekolah, karena Sekolah tidak diizinkan di VIP).
  return edition === 'vip' ? 'UMUM' : 'SEKOLAH'
}

const fallbackEditionChoices = [
  {
    value: 'reguler',
    title: 'Reguler',
    requiresPin: false,
    description: editionDescriptions.reguler,
  },
  {
    value: 'vip',
    title: 'VIP',
    requiresPin: false,
    description: editionDescriptions.vip,
  },
  {
    value: 'uji_coba',
    title: 'Mushaf Uji Coba',
    requiresPin: true,
    description: editionDescriptions.uji_coba,
  },
]

const customSchoolValue = '__custom_school__'

export function BookingPage() {
  const navigate = useNavigate()
  const { districts, isLoading, isCategoriesLoading, error, priceCategories, priceBySlug, contentBySlug } = useHut500Data()
  const [values, setValues] = useState<FormValues>(initialValues)
  const [errors, setErrors] = useState<FormErrors>({})
  const [hasSubmitted, setHasSubmitted] = useState(false)
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [submitMessage, setSubmitMessage] = useState('')
  const [hasConfirmedAddressReview, setHasConfirmedAddressReview] = useState(false)
  const [hasChosenEdition, setHasChosenEdition] = useState(false)
  const [isEditionModalOpen, setIsEditionModalOpen] = useState(true)
  const [pinEdition, setPinEdition] = useState<string | null>(null)
  const [pinValue, setPinValue] = useState('')
  const [pinError, setPinError] = useState('')
  const [showPin, setShowPin] = useState(false)
  const [isVerifyingPin, setIsVerifyingPin] = useState(false)
  const [unlockedEditions, setUnlockedEditions] = useState<Record<string, string>>({})
  const [voucherCheck, setVoucherCheck] = useState<{ status: 'idle' | 'checking' | 'valid' | 'invalid'; message: string }>({ status: 'idle', message: '' })
  const [schoolOptions, setSchoolOptions] = useState<ApiOption[]>([])
  const [isLoadingSchools, setIsLoadingSchools] = useState(false)
  const [schoolLoadError, setSchoolLoadError] = useState('')
  const [mosqueOptions, setMosqueOptions] = useState<ApiMosque[]>([])
  const [selectedMosque, setSelectedMosque] = useState<ApiMosque | null>(null)
  const [mosqueSearchQuery, setMosqueSearchQuery] = useState('')
  const [isLoadingMosques, setIsLoadingMosques] = useState(false)
  const [mosqueLoadError, setMosqueLoadError] = useState('')
  const [universityOptions, setUniversityOptions] = useState<ApiUniversity[]>([])
  const [selectedUniversity, setSelectedUniversity] = useState<ApiUniversity | null>(null)
  const [universitySearchQuery, setUniversitySearchQuery] = useState('')
  const [isLoadingUniversities, setIsLoadingUniversities] = useState(false)
  const [universityLoadError, setUniversityLoadError] = useState('')
  const [customSchoolMatchState, setCustomSchoolMatchState] = useState<SchoolMatchState>({
    query: '',
    districtId: '',
    educationLevel: initialValues.education_level,
    matches: [],
  })
  const [didYouMeanDismissed, setDidYouMeanDismissed] = useState(false)
  const [campaignStatus, setCampaignStatus] = useState<RegistrationCampaignStatus | null>(null)
  const [isCampaignLoading, setIsCampaignLoading] = useState(true)
  const [campaignError, setCampaignError] = useState<string | null>(null)

  // Status kampanye selalu gagal-tertutup: tanpa jawaban `is_open: true` yang
  // eksplisit dari API, pendaftaran tidak boleh dilanjutkan.
  useEffect(() => {
    const controller = new AbortController()

    getRegistrationCampaignStatus(controller.signal)
      .then((status) => {
        if (controller.signal.aborted) {
          return
        }

        setCampaignStatus(status)
        setCampaignError(null)
      })
      .catch((error) => {
        if (controller.signal.aborted || (error instanceof DOMException && error.name === 'AbortError')) {
          return
        }

        setCampaignStatus(null)
        setCampaignError(error instanceof Error ? error.message : 'Status pendaftaran tidak dapat diverifikasi.')
      })
      .finally(() => {
        if (!controller.signal.aborted) {
          setIsCampaignLoading(false)
        }
      })

    return () => controller.abort()
  }, [])

  const campaignGate = campaignGateState({
    status: campaignStatus,
    isLoading: isCampaignLoading,
    error: campaignError,
  })

  // PERBAIKAN: Mencegah Glitch dengan menggabungkan deskripsi
  const editionChoices = useMemo(() => {
    const publicCategories = priceCategories.filter((category) => isPublicEdition(category.slug))

    if (publicCategories.length > 0) {
      return publicCategories.map((c) => {
        const description = contentBySlug[toEdition(c.slug)].description
        return {
          value: c.slug,
          title: c.name,
          requiresPin: Boolean(c.requires_pin),
          description: description
            ? `${description} Tarif pendaftaran: ${formatRupiah(c.amount)}.`
            : `Tarif pendaftaran ${formatRupiah(c.amount)}.`,
        }
      })
    }
    return fallbackEditionChoices
  }, [priceCategories, contentBySlug])

  const basePrice =
    priceBySlug[values.edition] ??
    getBasePrice(toEdition(values.edition))
  const selectedEdition = editionChoices.find((option) => option.value === values.edition) ?? editionChoices[0]
  
  const schoolSelectOptions = useMemo(
    () => [
      ...schoolOptions,
      {
        label: 'Lainnya / belum ada di daftar',
        value: customSchoolValue,
      },
    ],
    [schoolOptions],
  )

  const mosqueSelectOptions = useMemo(() => {
    const list =
      selectedMosque && !mosqueOptions.some((mosque) => mosque.id === selectedMosque.id)
        ? [selectedMosque, ...mosqueOptions]
        : mosqueOptions

    return [
      ...list.map((mosque) => ({
        label: `${mosque.name}${mosque.district_name ? ` — ${mosque.district_name}` : mosque.city ? ` — ${mosque.city}` : ''}`,
        value: String(mosque.id),
      })),
      {
        label: 'Lainnya / belum ada di daftar',
        value: customSchoolValue,
      },
    ]
  }, [mosqueOptions, selectedMosque])

  const mosqueFieldResetKey = `${values.institution_type}-${values.district_id}`
  const mosqueSelectValue =
    values.mosque_id || (values.school_name === customSchoolValue ? customSchoolValue : '')
  const schoolFieldResetKey = `${values.district_id}-${values.education_level}-${schoolOptions.length}-${isLoadingSchools ? '1' : '0'}`
  const canChooseSchool = values.education_level === 'UMUM' || Boolean(values.district_id)
  const schoolCatalogHint = schoolEmptyCatalogHint(values, isLoadingSchools, schoolLoadError, schoolOptions.length)
  const needsPersonalDocs = requiresPersonalDocs(values)
  const trimmedAddress = values.address.trim()
  const activeSchoolMatchQuery =
    values.school_name === customSchoolValue && !didYouMeanDismissed
      ? values.custom_school_name.trim()
      : ''
  const shouldFetchSchoolMatches = activeSchoolMatchQuery.length >= 3
  const visibleCustomSchoolMatches =
    shouldFetchSchoolMatches &&
    customSchoolMatchState.query === activeSchoolMatchQuery &&
    customSchoolMatchState.districtId === values.district_id &&
    customSchoolMatchState.educationLevel === values.education_level
      ? customSchoolMatchState.matches
      : []

  useEffect(() => {
    let isMounted = true

    async function loadSchoolOptions() {
      setSchoolLoadError('')
      setSchoolOptions([])

      if (values.institution_type !== 'SEKOLAH' || !values.district_id) {
        return
      }

      setIsLoadingSchools(true)

      try {
        const options = await getSchoolOptions(values.district_id, values.education_level)

        if (!isMounted) {
          return
        }

        setSchoolOptions(options)
      } catch (error) {
        if (!isMounted) {
          return
        }

        setSchoolLoadError(error instanceof Error ? error.message : 'Pilihan institusi tidak dapat dimuat saat ini.')
      } finally {
        if (isMounted) {
          setIsLoadingSchools(false)
        }
      }
    }

    void loadSchoolOptions()

    return () => {
      isMounted = false
    }
  }, [values.district_id, values.education_level, values.institution_type])

  useEffect(() => {
    let isMounted = true
    const controller = new AbortController()

    if (values.institution_type !== 'MASJID' || !values.district_id) {
      return () => controller.abort()
    }

    const query = mosqueSearchQuery.trim()
    const timer = window.setTimeout(() => {
      setMosqueLoadError('')
      setIsLoadingMosques(true)

      void fetchMosques({
        query: query.length >= 2 ? query : undefined,
        districtId: values.district_id,
        limit: 500,
        signal: controller.signal,
      })
        .then((options) => {
          if (isMounted) {
            setMosqueOptions(options)
          }
        })
        .catch((error) => {
          if (error instanceof DOMException && error.name === 'AbortError') {
            return
          }

          if (isMounted) {
            setMosqueOptions([])
            setMosqueLoadError(
              error instanceof Error ? error.message : 'Data masjid tidak dapat dimuat saat ini.',
            )
          }
        })
        .finally(() => {
          if (isMounted) {
            setIsLoadingMosques(false)
          }
        })
    }, 300)

    return () => {
      isMounted = false
      window.clearTimeout(timer)
      controller.abort()
    }
  }, [mosqueSearchQuery, values.district_id, values.institution_type])

  // Katalog kampus diambil saat peserta memilih jenis UNIVERSITAS, lalu
  // dicari ulang (server-side) ketika peserta mengetik. Datanya real-time
  // dari tabel universities yang dikelola admin.
  useEffect(() => {
    let isMounted = true

    if (values.institution_type !== 'UNIVERSITAS') {
      return
    }

    const controller = new AbortController()
    const timer = window.setTimeout(() => {
      setUniversityLoadError('')
      setIsLoadingUniversities(true)

      getUniversities({ search: universitySearchQuery, limit: 50, signal: controller.signal })
        .then((options) => {
          if (isMounted) {
            setUniversityOptions(options)
          }
        })
        .catch((error) => {
          if (error instanceof DOMException && error.name === 'AbortError') {
            return
          }

          if (isMounted) {
            setUniversityOptions([])
            setUniversityLoadError(
              error instanceof Error ? error.message : 'Data universitas tidak dapat dimuat saat ini.',
            )
          }
        })
        .finally(() => {
          if (isMounted) {
            setIsLoadingUniversities(false)
          }
        })
    }, 300)

    return () => {
      isMounted = false
      window.clearTimeout(timer)
      controller.abort()
    }
  }, [values.institution_type, universitySearchQuery])

  const universitySelectOptions = useMemo(() => {
    // Kampus yang sudah dipilih harus tetap tampil walau hasil pencarian berubah.
    const options =
      selectedUniversity &&
      values.university_id === String(selectedUniversity.id) &&
      !universityOptions.some((university) => university.id === selectedUniversity.id)
        ? [selectedUniversity, ...universityOptions]
        : universityOptions

    return options.map((university) => ({ label: university.name, value: String(university.id) }))
  }, [selectedUniversity, universityOptions, values.university_id])

  // Fuzzy did-you-mean: hanya aktif saat user memilih "Lainnya" dan mengetik
  // nama bebas. Endpoint backend sudah menormalisasi & threshold di server side.
  useEffect(() => {
    if (!shouldFetchSchoolMatches) {
      return
    }

    const query = activeSchoolMatchQuery
    const controller = new AbortController()
    const timer = window.setTimeout(() => {
      void fetchSchoolNameMatches({
        query,
        educationLevel: values.education_level,
        districtId: values.district_id || undefined,
        signal: controller.signal,
      })
        .then((matches) => {
          setCustomSchoolMatchState({
            query,
            districtId: values.district_id,
            educationLevel: values.education_level,
            matches,
          })
        })
        .catch((err) => {
          if (err instanceof DOMException && err.name === 'AbortError') {
            return
          }
          setCustomSchoolMatchState({
            query,
            districtId: values.district_id,
            educationLevel: values.education_level,
            matches: [],
          })
        })
    }, 350)

    return () => {
      window.clearTimeout(timer)
      controller.abort()
    }
  }, [
    activeSchoolMatchQuery,
    values.district_id,
    values.education_level,
    shouldFetchSchoolMatches,
  ])

  function handleEditionClick(edition: string) {
    const requiresPin = priceCategories.find((category) => category.slug === edition)?.requires_pin

    if (requiresPin && !unlockedEditions[edition]) {
      setPinEdition(edition)
      setPinValue('')
      setPinError('')
      setShowPin(false)
      return
    }

    chooseEdition(edition)
  }

  async function submitEditionPin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()

    if (!pinEdition) {
      return
    }

    const pin = pinValue.trim()
    if (!pin) {
      setPinError('Masukkan PIN terlebih dahulu.')
      return
    }

    setIsVerifyingPin(true)
    setPinError('')

    try {
      await verifyPriceCategoryPin(pinEdition, pin)
      setUnlockedEditions((current) => ({ ...current, [pinEdition]: pin }))
      const edition = pinEdition
      setPinEdition(null)
      chooseEdition(edition)
    } catch (error) {
      setPinError(error instanceof Error ? error.message : 'PIN belum dapat diverifikasi. Silakan coba lagi.')
    } finally {
      setIsVerifyingPin(false)
    }
  }

  function chooseEdition(edition: string) {
    const nextValues = { ...values, edition }

    // Bila edisi baru tidak mengizinkan institusi yang sedang dipilih (mis.
    // Sekolah di VIP), paksa pindah ke opsi valid — jangan tunggu submit gagal.
    nextValues.institution_type = sanitizeInstitutionForEdition(nextValues.institution_type, edition)
    if (nextValues.institution_type === 'SEKOLAH') {
      nextValues.education_level = 'SMA'
    } else if (nextValues.institution_type !== 'KOMUNITAS') {
      nextValues.education_level = 'UMUM'
      nextValues.community_id = ''
      nextValues.period_id = ''
      nextValues.period_status = ''
    }
    // Field institusi harus dikosongkan ulang karena jenis berubah.
    nextValues.school_name = ''
    nextValues.mosque_id = ''
    nextValues.university_id = ''
    nextValues.custom_school_name = ''

    if (!requiresPersonalDocs(nextValues)) {
      nextValues.nik = ''
      nextValues.address = ''
    }

    setSelectedMosque(null)
    setMosqueSearchQuery('')
    setMosqueOptions([])
    setMosqueLoadError('')
    setIsLoadingMosques(false)
    setSelectedUniversity(null)
    setUniversitySearchQuery('')
    setDidYouMeanDismissed(false)

    setHasConfirmedAddressReview(false)
    setValues(nextValues)
    setHasChosenEdition(true)
    setIsEditionModalOpen(false)

    if (hasSubmitted) {
      setErrors(buildFormErrors(nextValues, priceBySlug, false))
    }
  }

  function updateValue(name: keyof FormValues, value: string) {
    const normalizedValue = name === 'voucher_code' ? normalizeVoucherCode(value) : value
    const nextValues = { ...values, [name]: normalizedValue } as FormValues
    let nextAddressConfirmation = hasConfirmedAddressReview

    if (name === 'voucher_code') {
      setVoucherCheck({ status: 'idle', message: '' })
    }

    if (name === 'institution_type') {
      const nextInstitutionType = value as InstitutionType
      nextValues.education_level = nextInstitutionType === 'SEKOLAH' ? 'SMA' : 'UMUM'

      if (nextInstitutionType !== 'KOMUNITAS') {
        nextValues.community_id = ''
        nextValues.period_id = ''
        nextValues.period_status = ''
      }
    }

    if (name === 'district_id' || name === 'education_level' || name === 'institution_type') {
      nextValues.school_name = ''
      nextValues.mosque_id = ''
      nextValues.university_id = ''
      nextValues.custom_school_name = ''
      setDidYouMeanDismissed(false)
    }

    if (name === 'district_id' || name === 'institution_type') {
      setSelectedMosque(null)
      setMosqueSearchQuery('')
      setMosqueOptions([])
      setMosqueLoadError('')
      setIsLoadingMosques(false)
      setSelectedUniversity(null)
      setUniversitySearchQuery('')
    }

    if (name === 'school_name' && value !== customSchoolValue) {
      setDidYouMeanDismissed(false)
    }

    if (name === 'custom_school_name') {
      setDidYouMeanDismissed(false)
    }

    if (name === 'nik') {
      nextValues.nik = value.replace(/\D/g, '').slice(0, 16)
    }

    if (name === 'address') {
      nextAddressConfirmation = false
    }

    if ((name === 'education_level' || name === 'institution_type') && !requiresPersonalDocs(nextValues)) {
      nextValues.nik = ''
      nextValues.address = ''
      nextAddressConfirmation = false
    }

    setHasConfirmedAddressReview(nextAddressConfirmation)
    setValues(nextValues)

    if (hasSubmitted) {
      setErrors(buildFormErrors(nextValues, priceBySlug, nextAddressConfirmation))
    }
  }

  function updateUniversitySelection(next: string) {
    const campus = universityOptions.find((university) => String(university.id) === next) ?? null
    const nextValues: FormValues = {
      ...values,
      university_id: next,
      school_name: campus?.name ?? '',
    }

    setSelectedUniversity(campus)
    setValues(nextValues)

    if (hasSubmitted) {
      setErrors(buildFormErrors(nextValues, priceBySlug, hasConfirmedAddressReview))
    }
  }

  function updateMosqueSelection(next: string) {
    const requestedMosque =
      mosqueOptions.find((mosque) => String(mosque.id) === next) ??
      (selectedMosque && String(selectedMosque.id) === next ? selectedMosque : null)
    const isCustom = next === customSchoolValue
    const nextValues: FormValues = {
      ...values,
      mosque_id: isCustom ? '' : requestedMosque ? String(requestedMosque.id) : '',
      school_name: isCustom ? customSchoolValue : requestedMosque?.name ?? '',
      custom_school_name: isCustom ? values.custom_school_name : '',
    }

    setSelectedMosque(requestedMosque)
    setDidYouMeanDismissed(false)
    setValues(nextValues)

    if (hasSubmitted) {
      setErrors(buildFormErrors(nextValues, priceBySlug, hasConfirmedAddressReview))
    }
  }

  function updateAddressReviewConfirmation(checked: boolean) {
    setHasConfirmedAddressReview(checked)

    if (hasSubmitted) {
      setErrors(buildFormErrors(values, priceBySlug, checked))
    }
  }

  function adoptSchoolSuggestion(value: string) {
    setValues((current) => ({
      ...current,
      school_name: value,
      custom_school_name: '',
    }))
    setCustomSchoolMatchState({
      query: '',
      districtId: '',
      educationLevel: values.education_level,
      matches: [],
    })
    setDidYouMeanDismissed(false)

    if (hasSubmitted) {
      setErrors(
        validate(
          { ...values, school_name: value, custom_school_name: '' },
          priceBySlug,
        ),
      )
    }
  }

  async function checkVoucher() {
    const code = normalizeVoucherCode(values.voucher_code)

    if (!code) {
      setVoucherCheck({ status: 'invalid', message: 'Masukkan kode voucher terlebih dahulu.' })
      return
    }

    setVoucherCheck({ status: 'checking', message: '' })

    try {
      await verifyVoucher(code, values.edition)
      setVoucherCheck({ status: 'valid', message: 'Voucher valid dan siap dipakai saat konfirmasi pendaftaran.' })
    } catch (error) {
      setVoucherCheck({
        status: 'invalid',
        message: error instanceof Error ? error.message : 'Voucher tidak dapat diperiksa. Coba lagi.',
      })
    }
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setHasSubmitted(true)
    setSubmitMessage('')

    if (!campaignGate.canRegister) {
      setSubmitMessage(campaignGate.notice ?? 'Pendaftaran sedang ditutup.')
      return
    }

    if (!hasChosenEdition) {
      setIsEditionModalOpen(true)
      setSubmitMessage('Pilih kategori pendaftaran terlebih dahulu.')
      return
    }

    const nextErrors = buildFormErrors(values, priceBySlug, hasConfirmedAddressReview)
    setErrors(nextErrors)

    if (Object.keys(nextErrors).length > 0) {
      return
    }

    setIsSubmitting(true)

    try {
      const includePersonalDocs = requiresPersonalDocs(values)

      const response = await createRegistration({
        district_id: Number(values.district_id),
        education_level: values.education_level,
        institution_type: values.institution_type,
        mosque_id:
          values.institution_type === 'MASJID' && values.mosque_id
            ? Number(values.mosque_id)
            : undefined,
        university_id:
          values.institution_type === 'UNIVERSITAS' && values.university_id
            ? Number(values.university_id)
            : undefined,
        edition: values.edition,
        edition_pin: unlockedEditions[values.edition] || undefined,
        name: values.name.trim(),
        phone_number: normalizeIndonesianPhone(values.phone_number),
        ...(values.institution_type === 'KOMUNITAS'
          ? {}
          : { school_name: resolveSchoolName(values) }),
        exclude_from_school_suggestions:
          values.institution_type === 'SEKOLAH' && values.school_name === customSchoolValue,
        email: values.email.trim() || undefined,
        nik: includePersonalDocs ? values.nik.trim() : undefined,
        address: includePersonalDocs ? values.address.trim() : undefined,
        community_id:
          values.institution_type === 'KOMUNITAS' && values.community_id
            ? Number(values.community_id)
            : undefined,
        period_id:
          values.institution_type === 'KOMUNITAS' && values.period_id
            ? Number(values.period_id)
            : undefined,
        voucher_code: values.voucher_code || undefined,
      })

      saveLastRegistration(response.data)
      navigate('/booking/finished', { state: response.data })
    } catch (error) {
      setSubmitMessage(error instanceof Error ? error.message : 'Pendaftaran belum dapat diproses. Silakan coba lagi.')
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <>
      <AppNavbar />
      <main className="min-h-[calc(100vh-73px)] bg-[#fdfaf5] px-5 py-6">
        <section className="mx-auto w-full max-w-[920px]">
          <header className="relative overflow-hidden rounded-[32px] bg-primary p-5 text-white shadow-[0_30px_80px_-52px_rgba(0,0,0,0.8)] sm:p-7 lg:p-8">
            <div
              aria-hidden="true"
              className="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-[radial-gradient(circle,rgba(234,179,8,0.24),transparent_68%)] blur-2xl"
            />
            <img
              src="/assets/images/logos/logo-bageur.png"
              alt=""
              width={512}
              height={512}
              loading="lazy"
              decoding="async"
              draggable={false}
              className="seal-watermark seal-watermark-engraved pointer-events-none absolute -bottom-20 -right-16 h-56 w-56 rounded-full object-cover opacity-[0.16]"
            />
            <div className="relative z-10 flex items-center justify-between text-[10px] font-black uppercase tracking-[0.18em] text-white/75">
              <p>Area Pendaftaran</p>
              <p>BAGEUR</p>
            </div>
            <div className="relative z-10 mt-10 max-w-[700px]">
              <p className="mb-4 w-fit rounded-full bg-white/10 px-4 py-2 text-sm font-black text-white">Langkah 1 dari 2</p>
              <h1 className="text-[40px] font-black leading-[0.94] tracking-[-0.06em] sm:text-[62px]">
                Tentukan Langkah Anda.
              </h1>
              <p className="mt-5 max-w-[640px] text-base font-medium leading-7 text-white/75">
                Pilih Reguler untuk pendaftar umum, atau VIP dengan perlengkapan tambahan.
              </p>
            </div>
          </header>

          {error ? (
            <p className="mt-6 rounded-2xl bg-[#fff7ed] px-5 py-4 text-sm font-bold text-[#92400e]">
              Data pendaftaran belum dapat dimuat. {error}
            </p>
          ) : null}

          {!campaignGate.canRegister ? (
            <p
              role="status"
              className="mt-6 rounded-2xl border border-[#f59e0b]/20 bg-[#fff7ed] px-5 py-4 text-sm font-bold leading-6 text-[#92400e]"
            >
              {campaignGate.notice ?? 'Pendaftaran telah ditutup. Silakan kembali saat pendaftaran dibuka.'}
            </p>
          ) : null}

          {hasChosenEdition ? (
            <form onSubmit={handleSubmit} noValidate className="mt-5 rounded-[32px] border border-black/10 bg-white p-5 shadow-[0_24px_90px_rgba(0,0,0,0.06)] sm:p-7">
              {selectedEdition.value === 'vip' ? (
                <VipInvitationPanel
                  price={formatRupiah(basePrice)}
                  invitation={contentBySlug.vip.invitation}
                  onChangeEdition={() => setIsEditionModalOpen(true)}
                />
              ) : (
                <div className="grid gap-4 rounded-[26px] bg-[#c2410c] p-5 text-white sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
                  <div>
                    <p className="text-sm font-black uppercase tracking-[0.16em] text-white/75">Jalur Pilihan</p>
                    <h2 className="mt-2 text-[28px] font-black leading-[0.95] tracking-[-0.05em]">{selectedEdition.title}</h2>
                    <p className="mt-3 text-sm font-semibold leading-6 text-white/75">{selectedEdition.description}</p>
                    <EditionBenefitList edition={selectedEdition.value} benefits={contentBySlug[toEdition(selectedEdition.value)].benefits} className="mt-4 text-white/80" markerClassName="bg-white/70" />
                  </div>
                  <div className="flex flex-col gap-3 sm:items-end">
                    <p className="text-[28px] font-black tracking-[-0.05em]">{formatRupiah(basePrice)}</p>
                    <button type="button" onClick={() => setIsEditionModalOpen(true)} className="rounded-full bg-white px-5 py-3 text-sm font-black text-[#92400e] transition hover:bg-[#fff7ed]">
                      Ubah Kategori
                    </button>
                  </div>
                </div>
              )}

              <div className="mt-7">
                <p className="text-sm font-black uppercase tracking-[0.16em] text-[#92400e]">Data Profil</p>
                <h3 className="mt-3 text-[30px] font-black leading-[36px] tracking-[-0.05em] text-[#292524] sm:text-[40px] sm:leading-[46px]">
                  Lengkapi identitas peserta.
                </h3>
              </div>

              <div className="mt-8 grid grid-cols-1 gap-4">
                <Field label="Nama Lengkap" name="name" value={values.name} error={errors.name} placeholder="Sesuai kartu identitas" onChange={updateValue} />
                <Field label="Nomor WhatsApp" name="phone_number" value={values.phone_number} error={errors.phone_number} placeholder="Contoh: 081234567890" type="tel" onChange={updateValue} />
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <Select label="Kecamatan Aktif" name="district_id" value={values.district_id} error={errors.district_id} placeholder={isLoading ? 'Memuat data...' : 'Pilih area pendaftaran'} options={districts.map((district) => ({ label: district.name, value: String(district.id) }))} onChange={updateValue} />
                  <Select label="Asal Peserta" name="institution_type" value={values.institution_type} error={errors.institution_type} options={institutionChoices.filter((choice) => allowedInstitutionTypes(values.edition).includes(choice.value)).map((choice) => ({ label: choice.label, value: choice.value }))} onChange={updateValue} />
                </div>
                {values.institution_type === 'SEKOLAH' ? (
                  <>
                    <Select label="Jenjang Pendidikan" name="education_level" value={values.education_level} error={errors.education_level} placeholder="Pilih jenjang pendidikan" options={EDUCATION_LEVEL_OPTIONS} onChange={updateValue} />
                    <SearchableSchoolSelect
                      key={schoolFieldResetKey}
                      label="Nama Sekolah"
                      options={canChooseSchool ? schoolSelectOptions : []}
                      value={values.school_name}
                      placeholder={schoolSelectPlaceholder(values, isLoadingSchools, schoolLoadError)}
                      error={errors.school_name}
                      disabled={!canChooseSchool || isLoadingSchools}
                      customOptionValue={customSchoolValue}
                      onChange={(next) => updateValue('school_name', next)}
                    />
                    {schoolLoadError ? <p className="rounded-2xl bg-[#fff7ed] p-4 text-sm font-bold leading-6 text-[#92400e]">{schoolLoadError}</p> : null}
                    {schoolCatalogHint ? <p className="rounded-2xl bg-[#fdfaf5] p-4 text-sm font-semibold leading-6 text-[#292524]/70">{schoolCatalogHint}</p> : null}
                    {values.school_name === customSchoolValue ? (
                      <div className="flex flex-col gap-3">
                        <Field label="Nama Instansi Spesifik" name="custom_school_name" value={values.custom_school_name} error={errors.custom_school_name} placeholder="Tuliskan nama instansi atau sekolah Anda" onChange={updateValue} />
                        {visibleCustomSchoolMatches.length > 0 && !didYouMeanDismissed ? (
                          <div className="rounded-[20px] border border-[#f59e0b]/25 bg-[#fff7ed]/70 p-4">
                            <div className="flex items-start justify-between gap-3">
                              <div>
                                <p className="text-xs font-black uppercase tracking-[0.18em] text-[#92400e]">Saran Penulisan</p>
                                <p className="mt-1 text-sm font-semibold leading-6 text-[#292524]">
                                  Apakah maksud Anda salah satu sekolah berikut? Pilih agar peserta dari sekolah yang sama otomatis tergabung dalam satu gelombang.
                                </p>
                              </div>
                              <button
                                type="button"
                                onClick={() => setDidYouMeanDismissed(true)}
                                className="shrink-0 rounded-full border border-black/10 px-3 py-2 text-[11px] font-black uppercase tracking-[0.14em] text-[#292524]/70 transition hover:border-[#f59e0b] hover:text-[#92400e]"
                              >
                                Nama Saya Benar
                              </button>
                            </div>
                            <div className="mt-4 flex flex-wrap gap-2">
                              {visibleCustomSchoolMatches.map((match) => (
                                <button
                                  key={`${match.value}-${match.score ?? ''}`}
                                  type="button"
                                  onClick={() => adoptSchoolSuggestion(match.value)}
                                  className="rounded-full border border-[#f59e0b]/40 bg-white px-4 py-2 text-sm font-bold text-[#92400e] transition hover:bg-[#c2410c] hover:text-white"
                                >
                                  {match.label}
                                </button>
                              ))}
                            </div>
                          </div>
                        ) : null}
                      </div>
                    ) : null}
                  </>
                ) : values.institution_type === 'MASJID' ? (
                  <>
                    <SearchableSchoolSelect
                      key={mosqueFieldResetKey}
                      label="Nama Masjid"
                      options={mosqueSelectOptions}
                      value={mosqueSelectValue}
                      placeholder={
                        !values.district_id
                          ? 'Pilih kecamatan aktif dahulu'
                          : isLoadingMosques
                            ? 'Memuat data masjid...'
                            : 'Cari nama masjid'
                      }
                      error={errors.school_name}
                      disabled={!values.district_id}
                      customOptionValue={customSchoolValue}
                      entityLabel="masjid"
                      helperText="Ketik nama masjid untuk mencari katalog masjid. Pilih 'Lainnya' jika masjid belum terdaftar."
                      searchPlaceholder="Cari nama masjid…"
                      emptyText="Belum ada masjid yang cocok di katalog masjid. Pilih 'Lainnya' lalu ketik nama masjid Anda."
                      remote
                      onSearch={setMosqueSearchQuery}
                      onChange={updateMosqueSelection}
                    />
                    {mosqueLoadError ? (
                      <p className="rounded-2xl bg-[#fff7ed] p-4 text-sm font-bold leading-6 text-[#92400e]">
                        {mosqueLoadError}
                      </p>
                    ) : null}
                    {values.school_name === customSchoolValue ? (
                      <Field
                        label="Nama Masjid"
                        name="custom_school_name"
                        value={values.custom_school_name}
                        error={errors.custom_school_name}
                        placeholder="Tuliskan nama masjid Anda"
                        onChange={updateValue}
                      />
                    ) : null}
                  </>
                ) : values.institution_type === 'KOMUNITAS' ? (
                  <CommunitySelector
                    edition={values.edition}
                    selectedCommunityId={values.community_id ? Number(values.community_id) : null}
                    districtId={values.district_id}
                    districtName={
                      districts.find((district) => String(district.id) === values.district_id)?.name ?? null
                    }
                    error={errors.community_id}
                    disabled={isSubmitting}
                    onSelect={(community: ApiCommunity | null, period: ApiCommunityPeriod | null) => {
                      setValues((current) => ({
                        ...current,
                        community_id: community ? String(community.id) : '',
                        period_id: period ? String(period.id) : '',
                        period_status: period?.status ?? '',
                      }))
                    }}
                  />
                ) : values.institution_type === 'UNIVERSITAS' ? (
                  <>
                    <SearchableSchoolSelect
                      label="Universitas / Kampus"
                      options={universitySelectOptions}
                      value={values.university_id}
                      placeholder={
                        isLoadingUniversities
                          ? 'Memuat data universitas...'
                          : universityOptions.length === 0
                            ? 'Belum ada data universitas'
                            : 'Cari nama kampus'
                      }
                      error={errors.university_id || errors.school_name}
                      customOptionValue="__none__"
                      entityLabel="kampus"
                      helperText="Ketik nama kampus untuk mencari katalog PDDikti. Kampus di kota Anda tampil lebih dulu."
                      searchPlaceholder="Cari nama kampus…"
                      emptyText="Kampus tidak ditemukan. Hubungi admin untuk menambahkan kampus Anda."
                      remote
                      onSearch={setUniversitySearchQuery}
                      onChange={updateUniversitySelection}
                    />
                    {universityLoadError ? (
                      <p className="rounded-2xl bg-[#fff7ed] p-4 text-sm font-bold leading-6 text-[#92400e]">{universityLoadError}</p>
                    ) : null}
                  </>
                ) : (
                  <Field
                    label={institutionNameLabel(values.institution_type)}
                    name="school_name"
                    value={values.school_name}
                    error={errors.school_name}
                    placeholder={institutionNamePlaceholder(values.institution_type)}
                    onChange={updateValue}
                  />
                )}
                <Field label="Alamat Email" note="Email dipakai untuk mengirim tiket & QR pendaftaran." name="email" value={values.email} error={errors.email} placeholder="email@anda.com" type="email" inputMode="email" required onChange={updateValue} />

                {needsPersonalDocs ? (
                  <div className="mt-2 rounded-[26px] border border-[#f59e0b]/30 bg-[#fff7ed]/60 p-5">
                    <div className="flex items-start justify-between gap-3">
                      <div>
                        <p className="text-xs font-black uppercase tracking-[0.16em] text-[#92400e]">Data Identitas Pribadi</p>
                        <h4 className="mt-2 text-[22px] font-black leading-tight tracking-[-0.04em] text-[#292524] sm:text-[26px]">
                          Verifikasi identitas peserta non-sekolah.
                        </h4>
                        <p className="mt-2 text-sm font-semibold leading-6 text-[#292524]/70">
                          Data ini diperlukan karena Anda mendaftar sebagai {institutionPersonalDocsLabel(values.institution_type)}, sehingga verifikasi tidak melalui institusi sekolah formal.
                        </p>
                      </div>
                    </div>

                    <div className="mt-5 grid grid-cols-1 gap-4">
                      <Field
                        label="NIK (Nomor Induk Kependudukan)"
                        name="nik"
                        value={values.nik}
                        error={errors.nik}
                        placeholder="16 digit sesuai KTP"
                        type="text"
                        inputMode="numeric"
                        maxLength={16}
                        onChange={updateValue}
                      />
                      <Textarea
                        label="Alamat Lengkap"
                        name="address"
                        value={values.address}
                        error={errors.address}
                        placeholder="Jalan, RT/RW, kelurahan, kecamatan, kota, kode pos"
                        rows={3}
                        maxLength={500}
                        onChange={updateValue}
                      />
                    </div>

                    <div className="mt-5 rounded-[22px] border border-[#f59e0b]/20 bg-white p-4 shadow-[inset_0_1px_0_rgba(255,255,255,0.7)]">
                      <p className="text-xs font-black uppercase tracking-[0.16em] text-[#92400e]">Periksa Alamat Pengiriman</p>
                      <p className="mt-2 text-sm font-semibold leading-6 text-[#292524]/70">
                        Alamat ini akan dipakai untuk pengiriman. Periksa kembali nama jalan, RT/RW, kelurahan, kecamatan, kota, dan kode pos sebelum melanjutkan.
                      </p>

                      <div className="mt-4 rounded-[18px] bg-[#ffffff] p-4">
                        <p className="text-[11px] font-black uppercase tracking-[0.14em] text-[#292524]/70">Alamat yang akan disimpan</p>
                        <p className={`mt-2 text-sm font-semibold leading-6 ${trimmedAddress ? 'text-[#292524]' : 'text-[#292524]/70'}`}>
                          {trimmedAddress || 'Alamat lengkap Anda akan muncul di sini setelah diisi.'}
                        </p>
                      </div>

                      <ul className="mt-4 grid gap-2 text-sm font-semibold leading-6 text-[#292524]/72">
                        <li>Nama penerima dan detail lokasi harus cukup jelas untuk kurir.</li>
                        <li>Gunakan alamat yang benar-benar aktif untuk menerima pengiriman.</li>
                        <li>Jika ada kesalahan penulisan setelah formulir dikirim, segera hubungi layanan bantuan dengan kode pendaftaran.</li>
                      </ul>

                      <label className="mt-4 flex items-start gap-3 rounded-[18px] border border-black/8 bg-[#fff7ed] p-4 text-sm font-bold leading-6 text-[#292524]">
                        <input
                          type="checkbox"
                          checked={hasConfirmedAddressReview}
                          onChange={(event) => updateAddressReviewConfirmation(event.target.checked)}
                          className="mt-1 h-5 w-5 rounded border border-black/20 accent-[#f59e0b]"
                        />
                        <span>Saya sudah memeriksa alamat pengiriman dan memastikan data yang saya tulis lengkap serta benar.</span>
                      </label>
                      {errors.address_confirmation ? <p className="mt-3 text-sm font-bold text-[#92400e]">{errors.address_confirmation}</p> : null}
                    </div>
                  </div>
                ) : null}
              </div>

              <div className="mt-6 rounded-[26px] border border-[#c2410c]/20 bg-[#fff7ed]/60 p-5">
                <p className="text-xs font-black uppercase tracking-[0.16em] text-[#92400e]">Voucher Pembayaran Tunai</p>
                <p className="mt-2 text-sm font-semibold leading-6 text-[#292524]/70">
                  Punya voucher dari Mitra? Masukkan kode 6 karakternya di sini. Voucher hanya bisa dipakai satu kali.
                </p>
                <div className="mt-4 grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
                  <Field
                    label="Kode Voucher (Opsional)"
                    name="voucher_code"
                    value={values.voucher_code}
                    error={errors.voucher_code}
                    placeholder="Contoh: AB2C3D"
                    maxLength={VOUCHER_CODE_LENGTH}
                    onChange={updateValue}
                  />
                  <button
                    type="button"
                    onClick={checkVoucher}
                    disabled={voucherCheck.status === 'checking' || !values.voucher_code}
                    className="rounded-full border border-[#c2410c] px-6 py-4 font-black text-[#c2410c] transition hover:bg-[#c2410c] hover:text-white disabled:cursor-not-allowed disabled:opacity-50"
                  >
                    {voucherCheck.status === 'checking' ? 'Memeriksa...' : 'Cek voucher'}
                  </button>
                </div>
                {voucherCheck.message ? (
                  <p
                    className={`mt-3 rounded-2xl p-4 text-sm font-bold leading-6 ${
                      voucherCheck.status === 'valid'
                        ? 'bg-[#ecfdf5] text-[#047857]'
                        : 'bg-[#fef2f2] text-[#b91c1c]'
                    }`}
                  >
                    {voucherCheck.message}
                  </p>
                ) : null}
              </div>

              <button type="submit" disabled={isSubmitting || !campaignGate.canRegister} className="mt-8 flex w-full justify-center rounded-full bg-[#c2410c] px-6 py-4 font-black text-white transition hover:bg-[#9a3412] disabled:cursor-not-allowed disabled:opacity-60">
                {isSubmitting ? 'Memproses pendaftaran...' : 'Konfirmasi Pendaftaran'}
              </button>
              {submitMessage ? <p className="mt-4 rounded-2xl bg-[#fff7ed] p-4 text-sm font-bold leading-6 text-[#92400e]">{submitMessage}</p> : null}
              {Object.keys(errors).length > 0 ? <p className="mt-4 rounded-2xl bg-[#fff7ed] p-4 text-sm font-bold leading-6 text-[#92400e]">Ada isian yang perlu diperiksa. Periksa kembali kolom yang ditandai merah.</p> : null}
            </form>
          ) : (
            <section className="mt-6 rounded-[38px] border border-black/10 bg-white p-6 text-center shadow-[0_24px_90px_rgba(0,0,0,0.06)] sm:p-8">
              <p className="text-sm font-black uppercase tracking-[0.16em] text-[#92400e]">Tahap Awal</p>
              <h2 className="mx-auto mt-3 max-w-[620px] text-[36px] font-black leading-[0.96] tracking-[-0.055em] text-[#292524] sm:text-[54px]">
                Pilih jalur partisipasi untuk melanjutkan.
              </h2>
              <button type="button" onClick={() => setIsEditionModalOpen(true)} className="mt-8 rounded-full bg-[#c2410c] px-7 py-4 font-black text-white transition hover:bg-[#9a3412]">
                Buka Katalog Kategori
              </button>
            </section>
          )}
        </section>
      </main>

      {/* Modal Kategori */}
      {isEditionModalOpen ? (
        <div className="fixed inset-0 z-[80] flex items-start justify-center overflow-y-auto bg-[#c2410c]/70 px-5 pt-[calc(var(--app-safe-top)+2rem)] pb-[calc(var(--app-safe-bottom)+2rem)] backdrop-blur-md lg:items-center">
          <section className="w-full max-w-[1080px] rounded-[32px] bg-white p-5 shadow-[0_30px_120px_rgba(0,0,0,0.28)] sm:p-7">
            <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
              <div>
                <p className="text-sm font-black uppercase tracking-[0.16em] text-[#92400e]">Pilih Kategori</p>
                <h2 className="mt-3 text-[34px] font-black leading-[0.96] tracking-[-0.06em] text-[#292524] sm:text-[50px]">
                  Tentukan Pilihan Anda
                </h2>
                <p className="mt-4 max-w-[560px] text-base font-medium leading-7 text-[#292524]/70">
                  Tentukan pilihan Anda untuk memastikan kuota tersedia.
                </p>
              </div>
              <button type="button" onClick={() => setIsEditionModalOpen(false)} className="rounded-full border border-black/10 px-5 py-3 text-sm font-black text-[#292524] transition hover:border-[#f59e0b] hover:text-[#92400e]">
                Tutup
              </button>
            </div>

            <div className={`mt-8 grid gap-4 md:grid-cols-2 ${editionChoices.length > 2 ? 'lg:grid-cols-3' : ''}`}>
              {isCategoriesLoading ? (
                <div className="col-span-full flex flex-col items-center gap-4 py-10 text-center">
                  <span className="h-10 w-10 rounded-full border-4 border-[#f59e0b]/30 border-t-[#c2410c] motion-safe:animate-spin" aria-hidden="true" />
                  <p className="font-bold text-[#292524]/70">Memuat pilihan kategori...</p>
                </div>
              ) : editionChoices.length === 0 ? (
                <div className="col-span-full py-8 text-center">
                  <p className="font-bold text-[#292524]/70">Pilihan kategori belum dapat dimuat.</p>
                  <p className="mt-2 text-sm font-semibold text-[#292524]/55">Periksa koneksi internet Anda, lalu muat ulang halaman ini.</p>
                  <button
                    type="button"
                    onClick={() => window.location.reload()}
                    className="mt-5 rounded-full bg-[#c2410c] px-6 py-3 text-sm font-black text-white transition hover:bg-[#9a3412]"
                  >
                    Muat ulang
                  </button>
                </div>
              ) : (
                editionChoices.map((option) => {
                  const isSelected = values.edition === option.value
                  const isVip = option.value === 'vip'
                  const isLocked = option.requiresPin && !unlockedEditions[option.value]

                  return (
                    <button
                      key={option.value}
                      type="button"
                      onClick={() => handleEditionClick(option.value)}
                      aria-pressed={isSelected}
                      className={`group flex flex-col rounded-[26px] border p-5 text-left transition hover:-translate-y-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#f59e0b] focus-visible:ring-offset-2 motion-reduce:transition-none motion-reduce:hover:translate-y-0 ${
                        isSelected
                          ? isVip
                            ? 'border-[#b45309] bg-[#fffbeb]'
                            : 'border-[#f59e0b] bg-[#fff7ed]'
                          : isVip
                            ? 'border-[#fcd34d] bg-[#fffbf5] hover:border-[#b45309]'
                            : 'border-black/10 bg-white hover:border-[#f59e0b]'
                      }`}
                    >
                      <div className="flex items-start justify-between gap-4">
                        <div>
                          <p className={isVip ? 'font-serif text-[12px] font-medium uppercase tracking-[0.3em] text-[#92400e]' : 'text-sm font-black uppercase tracking-[0.16em] text-[#92400e]'}>
                            {option.title}
                            {isLocked ? <span className="ml-2 rounded-full bg-[#292524] px-2 py-0.5 text-[10px] font-black tracking-[0.08em] text-white">PIN</span> : null}
                          </p>
                          <p className={isVip ? 'mt-4 font-serif text-[36px] font-medium tracking-[-0.02em] text-[#1c1917]' : 'mt-4 text-[34px] font-black tracking-[-0.06em] text-[#292524]'}>
                            {formatRupiah(priceBySlug[option.value] ?? getBasePrice(toEdition(option.value)))}
                          </p>
                        </div>
                        <span className={`flex h-11 w-11 items-center justify-center rounded-full text-lg font-black transition ${
                          isVip
                            ? isSelected
                              ? 'bg-[#b45309] text-white'
                              : 'bg-[#1c1917] text-white group-hover:bg-[#b45309]'
                            : isSelected
                              ? 'bg-[#c2410c] text-white'
                              : 'bg-[#c2410c] text-white group-hover:bg-[#c2410c]'
                        }`}>
                          {isLocked ? '🔒' : '→'}
                        </span>
                      </div>
                      <p className="mt-5 text-sm font-semibold leading-6 text-[#292524]/70">{option.description}</p>
                      <EditionBenefitList edition={option.value} benefits={contentBySlug[toEdition(option.value)].benefits} className="mt-5 border-t border-black/10 pt-4 text-[#292524]/75" />
                    </button>
                  )
                })
              )}
            </div>
          </section>
        </div>
      ) : null}

      {/* Modal PIN kategori terbatas */}
      {pinEdition ? (
        <div
          className="fixed inset-0 z-[90] flex items-center justify-center overflow-y-auto bg-[#1c1917]/70 px-5 pt-[calc(var(--app-safe-top)+2rem)] pb-[calc(var(--app-safe-bottom)+2rem)] backdrop-blur-md"
          role="dialog"
          aria-modal="true"
          aria-labelledby="pin-modal-title"
        >
          <form
            onSubmit={submitEditionPin}
            className="w-full max-w-[460px] rounded-[32px] bg-white p-6 shadow-[0_30px_120px_rgba(0,0,0,0.28)] sm:p-8"
          >
            <p className="text-sm font-black uppercase tracking-[0.16em] text-[#92400e]">Kategori Terbatas</p>
            <h2 id="pin-modal-title" className="mt-3 text-[30px] font-black leading-[1] tracking-[-0.05em] text-[#292524]">
              Masukkan PIN Uji Coba
            </h2>
            <p className="mt-3 text-sm font-semibold leading-6 text-[#292524]/70">
              Kategori {priceCategories.find((category) => category.slug === pinEdition)?.name ?? 'ini'} hanya untuk peserta uji coba. PIN diberikan oleh panitia.
            </p>
            <label className="mt-6 flex flex-col gap-2 font-bold text-[#292524]">
              PIN
              <div className="relative">
                <input
                  autoFocus
                  type={showPin ? 'text' : 'password'}
                  inputMode="numeric"
                  pattern="[0-9]*"
                  value={pinValue}
                  onChange={(event) => setPinValue(event.target.value)}
                  maxLength={64}
                  autoComplete="one-time-code"
                  aria-invalid={Boolean(pinError)}
                  className="w-full rounded-full border border-black/15 py-4 pl-5 pr-14 font-semibold tracking-[0.2em] outline-none transition focus:border-[#c2410c] focus:ring-4 focus:ring-[#f59e0b]/10 aria-[invalid=true]:border-[#dc2626]"
                />
                <button
                  type="button"
                  onClick={() => setShowPin((current) => !current)}
                  aria-label={showPin ? 'Sembunyikan PIN' : 'Tampilkan PIN'}
                  aria-pressed={showPin}
                  className="absolute right-2 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full text-[#292524]/55 transition hover:bg-black/5 hover:text-[#292524] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#f59e0b]"
                >
                  {showPin ? (
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" className="h-5 w-5">
                      <path d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
                    </svg>
                  ) : (
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" className="h-5 w-5">
                      <path d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                      <circle cx="12" cy="12" r="3" />
                    </svg>
                  )}
                </button>
              </div>
            </label>
            {pinError ? <p className="mt-3 text-sm font-bold text-[#b91c1c]">{pinError}</p> : null}
            <div className="mt-6 flex flex-col gap-3 sm:flex-row">
              <button
                type="submit"
                disabled={isVerifyingPin}
                className="rounded-full bg-[#c2410c] px-6 py-4 font-black text-white transition hover:bg-[#9a3412] disabled:cursor-not-allowed disabled:opacity-60"
              >
                {isVerifyingPin ? 'Memeriksa PIN...' : 'Buka Kategori'}
              </button>
              <button
                type="button"
                onClick={() => {
                  setPinEdition(null)
                  setPinError('')
                }}
                className="rounded-full border border-black/10 px-6 py-4 font-black text-[#292524] transition hover:border-[#f59e0b] hover:text-[#92400e]"
              >
                Batal
              </button>
            </div>
          </form>
        </div>
      ) : null}
    </>
  )
}

function EditionBenefitList({
  edition,
  benefits: providedBenefits,
  className = '',
  markerClassName = 'bg-[#f59e0b]',
}: {
  edition: string
  benefits?: string[]
  className?: string
  markerClassName?: string
}) {
  const benefits = providedBenefits ?? getEditionBenefits(edition)
  if (benefits.length === 0) return null

  return (
    <div className={className}>
      <p className="text-xs font-black uppercase tracking-[0.14em] opacity-70">Yang Anda dapatkan</p>
      <ul className="mt-3 space-y-2 text-sm font-semibold leading-6">
        {benefits.map((benefit) => (
          <li key={benefit} className="flex gap-3">
            <span aria-hidden="true" className={`mt-[9px] h-1.5 w-1.5 shrink-0 rounded-full ${markerClassName}`} />
            <span>{benefit}</span>
          </li>
        ))}
      </ul>
    </div>
  )
}

function VipInvitationPanel({
  price,
  invitation,
  onChangeEdition,
}: {
  price: string
  invitation: VipInvitation
  onChangeEdition: () => void
}) {
  return (
    <div
      data-testid="vip-invitation-panel"
      className="relative overflow-hidden rounded-[26px] border border-[#d97706]/50 bg-[#fffbeb] p-6 text-[#1c1917] shadow-[0_20px_70px_-46px_rgba(112,86,26,0.6)] sm:p-7"
    >
      <div aria-hidden="true" className="pointer-events-none absolute inset-x-6 top-4 border-t border-[#d97706]/25" />
      <div className="flex flex-wrap items-start justify-between gap-6 sm:flex-nowrap">
        <div className="max-w-[520px]">
          <p className="font-serif text-[11px] font-medium uppercase tracking-[0.34em] text-[#92400e]">{invitation.kicker}</p>
          <h2 className="mt-4 font-serif text-[38px] font-medium leading-[0.95] tracking-[-0.02em] sm:text-[48px]">{invitation.title}</h2>
          <p className="mt-4 text-sm font-semibold leading-6 text-[#44403c]">{invitation.description}</p>
        </div>
        <div className="flex w-full flex-col gap-3 sm:w-auto sm:items-end">
          <p className="font-serif text-[30px] font-medium tracking-[-0.02em]">{price}</p>
          <button
            type="button"
            onClick={onChangeEdition}
            className="rounded-full border border-[#92400e]/45 bg-transparent px-5 py-3 text-xs font-black uppercase tracking-[0.16em] text-[#78350f] transition hover:border-[#92400e] hover:bg-[#fef3c7]"
          >
            Ubah Kategori
          </button>
        </div>
      </div>
      <div className="mt-6 grid gap-3 border-t border-[#d97706]/30 pt-5 text-xs font-bold uppercase tracking-[0.12em] text-[#78350f] sm:grid-cols-3">
        {invitation.notes.map((note) => (
          <p key={note} className="flex items-start gap-2">
            <span aria-hidden="true" className="mt-[6px] h-1 w-1 shrink-0 rounded-full bg-[#b45309]" />
            <span>{note}</span>
          </p>
        ))}
      </div>
    </div>
  )
}

// ... [Fungsi Helper di Bawah Tidak Berubah]

function schoolSelectPlaceholder(values: FormValues, isLoadingSchools: boolean, loadError: string) {
  if (isLoadingSchools) {
    return 'Memuat daftar instansi...'
  }

  if (values.education_level !== 'UMUM' && !values.district_id) {
    return 'Tentukan kecamatan aktif dahulu'
  }

  if (loadError) {
    return 'Data belum dapat dimuat — silakan coba lagi'
  }

  return values.education_level === 'UMUM' ? 'Pilih universitas atau perusahaan' : 'Cari sekolah Anda'
}

function schoolEmptyCatalogHint(values: FormValues, isLoadingSchools: boolean, loadError: string, optionCount: number): string {
  if (loadError || isLoadingSchools || !values.education_level) {
    return ''
  }

  if (values.education_level === 'UMUM') {
    return optionCount > 0 ? '' : 'Daftar perguruan tinggi belum tersedia. Silakan pilih "Lainnya" lalu ketik nama instansi Anda.'
  }

  if (!values.district_id) {
    return ''
  }

  return optionCount > 0 ? '' : 'Daftar institusi belum tersedia untuk wilayah ini. Pilih "Lainnya" lalu ketik nama instansi Anda.'
}

function resolveSchoolName(values: FormValues) {
  return values.school_name === customSchoolValue ? values.custom_school_name.trim() : values.school_name.trim()
}

function buildFormErrors(
  values: FormValues,
  priceBySlug: Record<string, number>,
  hasConfirmedAddressReview: boolean,
): FormErrors {
  const nextErrors = validate(values, priceBySlug)

  if (requiresPersonalDocs(values) && !hasConfirmedAddressReview) {
    nextErrors.address_confirmation = 'Centang konfirmasi setelah memeriksa alamat pengiriman.'
  }

  return nextErrors
}

function validate(values: FormValues, priceBySlug: Record<string, number>): FormErrors {
  const nextErrors: FormErrors = {}

  if (!values.name.trim()) {
    nextErrors.name = 'Nama lengkap wajib diisi.'
  }

  if (!values.phone_number.trim()) {
    nextErrors.phone_number = 'Kontak WhatsApp diperlukan.'
  } else if (!isValidIndonesianPhone(values.phone_number)) {
    nextErrors.phone_number = 'Nomor WhatsApp tidak valid. Contoh: 081234567890 atau 6281234567890.'
  }

  if (values.institution_type !== 'KOMUNITAS' && !values.school_name.trim()) {
    nextErrors.school_name = 'Nama institusi wajib diisi.'
  } else if (
    values.institution_type !== 'KOMUNITAS' &&
    values.school_name === customSchoolValue &&
    !values.custom_school_name.trim()
  ) {
    nextErrors.custom_school_name = 'Tuliskan nama instansi dengan jelas.'
  }

  if (values.institution_type === 'UNIVERSITAS' && !values.university_id) {
    nextErrors.university_id = 'Pilih universitas/kampus Anda.'
  }

  if (!values.email.trim()) {
    nextErrors.email = 'Email wajib diisi. Email dipakai untuk mengirim tiket & QR pendaftaran.'
  } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email.trim())) {
    nextErrors.email = 'Format alamat email belum sesuai.'
  }

  if (!values.district_id) {
    nextErrors.district_id = 'Kecamatan belum dipilih.'
  }

  if (!['SD', 'SMP', 'SMA', 'UMUM'].includes(values.education_level)) {
    nextErrors.education_level = 'Jenjang pendidikan belum dipilih.'
  }

  if (!['SEKOLAH', 'MASJID', 'KOMUNITAS', 'UNIVERSITAS', 'UMUM'].includes(values.institution_type)) {
    nextErrors.institution_type = 'Jenis institusi belum dipilih.'
  }

  // Konsisten dengan aturan backend: edisi VIP tidak menerima Sekolah.
  if (!allowedInstitutionTypes(values.edition).includes(values.institution_type)) {
    nextErrors.institution_type =
      values.edition === 'vip'
        ? 'Paket VIP tidak menerima Sekolah. Pilih Masjid, Komunitas, atau Umum.'
        : 'Jenis institusi tidak sesuai dengan kategori terpilih.'
  }

  if (!values.edition) {
    nextErrors.edition = 'Kategori pendaftaran belum dipilih.'
  } else if (!isPublicEdition(values.edition)) {
    nextErrors.edition = 'Kategori pendaftaran tidak tersedia untuk pendaftaran baru.'
  } else if (priceBySlug[values.edition] === undefined) {
    nextErrors.edition = 'Kategori pendaftaran tidak tersedia. Silakan muat ulang halaman.'
  }

  if (values.institution_type === 'KOMUNITAS') {
    if (!values.community_id || !values.period_id) {
      nextErrors.community_id = 'Silakan pilih komunitas yang terdaftar.'
    } else if (values.period_status !== 'open') {
      nextErrors.community_id = 'Pendaftaran komunitas saat ini tidak dapat menerima peserta baru.'
    }
  }

  if (requiresPersonalDocs(values)) {
    const trimmedNik = values.nik.trim()
    if (!trimmedNik) {
      nextErrors.nik = 'NIK wajib diisi untuk peserta non-sekolah.'
    } else if (!/^\d{16}$/.test(trimmedNik)) {
      nextErrors.nik = 'NIK harus 16 digit angka sesuai KTP.'
    }

    const trimmedAddress = values.address.trim()
    if (!trimmedAddress) {
      nextErrors.address = 'Alamat lengkap wajib diisi.'
    } else if (trimmedAddress.length > 500) {
      nextErrors.address = 'Alamat maksimal 500 karakter.'
    }
  }

  return nextErrors
}

type FieldProps = {
  label: string
  name: keyof FormValues
  value: string
  placeholder: string
  error?: string
  type?: string
  inputMode?: 'text' | 'numeric' | 'tel' | 'email' | 'url' | 'search' | 'decimal' | 'none'
  maxLength?: number
  required?: boolean
  note?: string
  onChange: (name: keyof FormValues, value: string) => void
}

function Field({ label, name, value, placeholder, error, type = 'text', inputMode, maxLength, required, note, onChange }: FieldProps) {
  return (
    <label className="flex min-w-0 flex-col gap-2 font-bold text-[#292524]">
      {label}
      {note ? <span className="-mt-1 text-xs font-semibold text-[#292524]/70">{note}</span> : null}
      <input
        name={name}
        type={type}
        value={value}
        placeholder={placeholder}
        aria-invalid={Boolean(error)}
        inputMode={inputMode}
        maxLength={maxLength}
        required={required}
        onChange={(event) => onChange(name, event.target.value)}
        className="w-full min-w-0 rounded-full border border-black/15 px-5 py-4 font-semibold outline-none transition focus:border-[#c2410c] focus:ring-4 focus:ring-[#f59e0b]/10 aria-[invalid=true]:border-[#dc2626]"
      />
      {error ? <span className="text-sm font-bold text-[#b91c1c]">{error}</span> : null}
    </label>
  )
}

type TextareaProps = {
  label: string
  name: keyof FormValues
  value: string
  placeholder: string
  error?: string
  rows?: number
  maxLength?: number
  onChange: (name: keyof FormValues, value: string) => void
}

function Textarea({ label, name, value, placeholder, error, rows = 3, maxLength, onChange }: TextareaProps) {
  return (
    <label className="flex min-w-0 flex-col gap-2 font-bold text-[#292524]">
      {label}
      <textarea
        name={name}
        value={value}
        placeholder={placeholder}
        rows={rows}
        maxLength={maxLength}
        aria-invalid={Boolean(error)}
        onChange={(event) => onChange(name, event.target.value)}
        className="w-full min-w-0 rounded-[24px] border border-black/15 px-5 py-4 font-semibold outline-none transition focus:border-[#c2410c] focus:ring-4 focus:ring-[#f59e0b]/10 aria-[invalid=true]:border-[#dc2626]"
      />
      <span className="self-end text-xs font-semibold text-[#292524]/70">
        {value.length}{maxLength ? ` / ${maxLength}` : ''}
      </span>
      {error ? <span className="text-sm font-bold text-[#b91c1c]">{error}</span> : null}
    </label>
  )
}

type SelectOption = {
  label: string
  value: string
}

type SelectProps = {
  label: string
  name: keyof FormValues
  value: string
  options: SelectOption[]
  error?: string
  placeholder?: string
  onChange: (name: keyof FormValues, value: string) => void
}

function Select({ label, name, value, options, error, placeholder, onChange }: SelectProps) {
  return (
    <label className="flex min-w-0 flex-col gap-2 font-bold text-[#292524]">
      {label}
      <select
        name={name}
        value={value}
        aria-invalid={Boolean(error)}
        onChange={(event) => onChange(name, event.target.value)}
        className="w-full min-w-0 rounded-full border border-black/15 bg-white px-5 py-4 font-semibold outline-none transition focus:border-[#c2410c] focus:ring-4 focus:ring-[#f59e0b]/10 aria-[invalid=true]:border-[#dc2626]"
      >
        {placeholder ? (
          <option value="" disabled>
            {placeholder}
          </option>
        ) : null}
        {options.map((option) => (
          <option key={option.value} value={option.value}>
            {option.label}
          </option>
        ))}
      </select>
      {error ? <span className="text-sm font-bold text-[#b91c1c]">{error}</span> : null}
    </label>
  )
}