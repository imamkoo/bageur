import { normalizeCommunityResponse } from './community-view.mjs'
import { readMitraToken } from './mitraSession.mjs'
import { registrationQrUrl } from './registrationTicket.mjs'

const apiBaseUrl = (import.meta.env.VITE_API_URL ?? 'http://127.0.0.1:8000/api').replace(/\/$/, '')
const lastRegistrationKey = 'bageur:last-registration'
const localRegistrationsKey = 'bageur:peserta-registrations'

const GENERIC_REQUEST_ERROR = 'Permintaan belum dapat diproses. Silakan coba lagi.'
const SERVER_ERROR = 'Layanan sedang mengalami kendala. Silakan coba beberapa saat lagi.'
const NETWORK_ERROR = 'Tidak dapat terhubung ke layanan. Periksa koneksi internet Anda, lalu coba lagi.'
const TECHNICAL_MESSAGE_PATTERN =
  /\b(?:backend|laravel|sqlstate|sql|database|query|exception|stack|trace|debug|route|endpoint|json|http|api|server|payload|request|response|timeout|unavailable|internal|invalid|unauthenticated|unauthorized|forbidden|error|failed|failure|batch|admin)\b/i
const MAX_USER_MESSAGE_LENGTH = 240

/**
 * Error respons API yang membawa status HTTP, sehingga pemanggil dapat
 * membedakan "tidak ditemukan" (404) dari gangguan server atau jaringan.
 */
export class ApiError extends Error {
  readonly status: number

  constructor(message: string, status: number, options?: ErrorOptions) {
    super(message, options)
    this.name = 'ApiError'
    this.status = status
  }
}

export type EducationLevel = 'SD' | 'SMP' | 'SMA' | 'UMUM'
export type InstitutionType = 'SEKOLAH' | 'MASJID' | 'KOMUNITAS' | 'UNIVERSITAS' | 'UMUM'

export type PaymentUiStatus =
  | 'pending'
  | 'success'
  | 'failed'
  | 'canceled'
  | 'payment_exception_needs_review'

/**
 * Bentuk respons GET /api/registrations/status (statusLookup): district & batch
 * disajikan sebagai string siap-tampil oleh RegistrationStatusResource di backend.
 * Pendaftaran komunitas dapat belum memiliki kode/halaman sampai alokasi selesai,
 * sehingga identitas pembayaran memakai `payment_reference`.
 */
export type RegistrationStatus = {
  id: number
  registration_code: string | null
  payment_reference?: string | null
  payment_expires_at?: string | null
  allocation_state?: string | null
  community_name?: string | null
  name: string
  school_name: string
  edition: string
  education_level: string
  institution_type: string
  page_number: number | null
  status: PaymentUiStatus
  total_payment: number
  district?: string
  batch?: string
  created_at?: string
  updated_at?: string
}

export type ApiDistrict = {
  id: number
  name: string
  slug: string
  code?: string | null
  photo?: string | null
  batches_count?: number
}

export type ApiBatch = {
  id: number
  district_id: number | null
  name: string
  slug: string
  batch_number: string | number
  education_level: string
  institution_type?: string | null
  max_capacity: number
  is_full: boolean
  district?: ApiDistrict | null
  registrations_count?: number
}

export type ApiUniversity = {
  id: number
  name: string
  type: string
  city: string
  province: string | null
}

export type ApiOption = {
  label: string
  value: string
}

export type ApiMosque = {
  id: number
  name: string
  address: string | null
  village: string | null
  district_name: string | null
  city: string | null
  province: string | null
  latitude: string | number | null
  longitude: string | number | null
  dmi_code: string | null
  source: string
  is_verified: boolean
}

export type ApiPriceCategory = {
  slug: string
  name: string
  amount: number
  requires_pin?: boolean
  description?: string | null
  benefits?: string[] | null
  invitation?: {
    kicker?: string | null
    title?: string | null
    description?: string | null
    notes?: string[] | null
  } | null
}

export type RegistrationPayload = {
  district_id: number
  education_level: EducationLevel
  institution_type: InstitutionType
  edition: string
  /** PIN kategori terbatas (mis. Mushaf Uji Coba). */
  edition_pin?: string
  name: string
  phone_number: string
  /** Wajib untuk non-komunitas; komunitas memakai identitas komunitas. */
  school_name?: string
  /** Catalog mosque selected for institution_type = MASJID. */
  mosque_id?: number
  /** Campus selected for institution_type = UNIVERSITAS. */
  university_id?: number
  /** true when the participant chose "Lainnya" / typed a name not from the catalog */
  exclude_from_school_suggestions?: boolean
  email?: string
  /** Required when institution_type is not SEKOLAH (regardless of edition). */
  nik?: string
  /** Required when institution_type is not SEKOLAH (regardless of edition). */
  address?: string
  /** Community enrollment identity for institution_type = KOMUNITAS. */
  community_id?: number
  period_id?: number
  /** Kode voucher pembayaran tunai dari Mitra (6 karakter). */
  voucher_code?: string
}

/**
 * Bentuk respons POST /api/register (RegistrationResource): district & batch
 * adalah object (relasi penuh), bukan string. Lihat backend RegistrationResource.
 */
export type Registration = {
  id: number
  registration_code: string | null
  payment_reference?: string | null
  payment_order_id?: string | null
  allocation_state?: string | null
  community_name?: string | null
  name: string
  phone_number: string
  email?: string | null
  nik?: string | null
  address?: string | null
  school_name: string
  edition: string
  education_level: string
  institution_type: string
  mosque_id?: number | null
  page_number: number | null
  status: PaymentUiStatus
  total_payment: number
  district?: ApiDistrict | null
  batch?: ApiBatch | null
  financial: {
    base_price: number
    total_payment: number
  }
  payment_expires_at?: string | null
  created_at?: string
  updated_at?: string
}

export type MidtransSnapTokenData = {
  snap_token: string
  client_key: string
  order_id: string
  is_production: boolean
}

export type RegistrationCampaignStatus = {
  is_open: boolean
  message?: string
}

export type ApiCommunity = {
  id: number
  name: string
  base_district: {
    id: number
    name: string
  }
  success_count: number
  full_mushafs: number
  remainder: number
  edition?: string
  period_id: number | null
  period_state: string
}

export type ApiCommunityPeriod = {
  id: number
  name: string
  status: string
}

export type ApiCommunityResponse = {
  data: ApiCommunity[]
  meta: {
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
  period: ApiCommunityPeriod | null
}

type ApiSuccess<T> = {
  success: true
  message: string
  data: T
}

type ApiFailure = {
  success: false
  message: string
  errors?: Record<string, string[]>
  /** Hanya untuk diagnostik lokal; tidak pernah ditampilkan di produksi. */
  error?: string
}

function getHeaders(hasBody = false) {
  const token = readMitraToken()

  return {
    Accept: 'application/json',
    ...(hasBody ? { 'Content-Type': 'application/json' } : {}),
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
  }
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return Boolean(value) && typeof value === 'object'
}

function isApiSuccess<T>(value: unknown): value is ApiSuccess<T> {
  return isRecord(value) && value.success === true && 'data' in value
}

function isApiFailure(value: unknown): value is ApiFailure {
  return isRecord(value) && value.success === false && typeof value.message === 'string'
}

function safeUserMessage(message: string, fallback: string) {
  const trimmed = message.trim()

  if (!trimmed || trimmed.length > MAX_USER_MESSAGE_LENGTH || TECHNICAL_MESSAGE_PATTERN.test(trimmed)) {
    return fallback
  }

  return trimmed
}

function fallbackForStatus(status: number) {
  if (status === 401 || status === 403) {
    return 'Akses ke data ini belum tersedia. Muat ulang halaman lalu coba lagi.'
  }

  if (status === 404) {
    return 'Data yang diminta tidak ditemukan.'
  }

  if (status === 409) {
    return 'Data sudah berubah. Muat ulang halaman lalu coba lagi.'
  }

  if (status === 422) {
    return 'Ada isian yang perlu diperiksa.'
  }

  if (status === 429) {
    return 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.'
  }

  if (status >= 500) {
    return SERVER_ERROR
  }

  return GENERIC_REQUEST_ERROR
}

function getErrorMessage(payload: unknown, fallback: string) {
  if (isApiFailure(payload)) {
    const validationMessage = payload.errors ? Object.values(payload.errors).flat().join(' ').trim() : ''

    if (validationMessage) {
      return safeUserMessage(validationMessage, fallback)
    }

    const message = safeUserMessage(payload.message, fallback)

    if (import.meta.env.DEV && payload.error) {
      return `${message} (debug: ${payload.error})`
    }

    return message
  }

  if (isRecord(payload) && typeof payload.message === 'string') {
    return safeUserMessage(payload.message, fallback)
  }

  return fallback
}

async function apiRequest<T>(path: string, options: RequestInit = {}, unwrap = true): Promise<ApiSuccess<T>> {
  let response: Response

  try {
    response = await fetch(`${apiBaseUrl}${path}`, {
      ...options,
      headers: {
        ...getHeaders(Boolean(options.body)),
        ...options.headers,
      },
    })
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') {
      throw error
    }

    // Service worker (PWA) bisa men-serve katalog GET dari cache; namun POST
    // sensitif (register, midtrans) selalu NetworkOnly dan akan jatuh ke sini saat offline.
    if (typeof navigator !== 'undefined' && navigator.onLine === false) {
      throw new Error('Tidak ada koneksi internet. Sambungkan perangkat Anda lalu coba lagi.', { cause: error })
    }
    throw new Error(NETWORK_ERROR, { cause: error })
  }

  let payload: unknown

  try {
    payload = await response.json()
  } catch {
    if (import.meta.env.DEV) {
      console.warn('[api] Respons bukan JSON:', response.status)
    }
    throw new ApiError(SERVER_ERROR, response.status)
  }

  if (!response.ok) {
    throw new ApiError(getErrorMessage(payload, fallbackForStatus(response.status)), response.status)
  }

  if (isApiFailure(payload)) {
    throw new ApiError(getErrorMessage(payload, GENERIC_REQUEST_ERROR), response.status)
  }

  if (isRecord(payload) && payload.success === false) {
    throw new ApiError(GENERIC_REQUEST_ERROR, response.status)
  }

  if (isApiSuccess<T>(payload)) {
    return {
      ...payload,
      data: (unwrap ? unwrapResource(payload.data) : payload.data) as T,
    }
  }

  return {
    success: true,
    message: '',
    data: (unwrap ? unwrapResource(payload) : payload) as T,
  }
}

function unwrapResource(data: unknown): unknown {
  if (isRecord(data) && 'data' in data) {
    return unwrapResource(data.data)
  }

  return data
}

export async function createRegistration(payload: RegistrationPayload): Promise<ApiSuccess<Registration>> {
  return apiRequest<Registration>('/register', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export async function createMidtransSnapToken(registrationCode: string): Promise<ApiSuccess<MidtransSnapTokenData>> {
  const normalized = registrationCode.replace(/\s+/g, '').toUpperCase()

  return apiRequest<MidtransSnapTokenData>('/midtrans/snap-token', {
    method: 'POST',
    body: JSON.stringify({ registration_code: normalized }),
  })
}

export type SupportComplaintPayload = {
  name: string
  email: string
  category: string
  registration_code?: string
  message: string
}

export type SupportComplaintReceipt = {
  id: number
  category: string
  message: string
  created_at: string | null
}

export async function createSupportComplaint(
  payload: SupportComplaintPayload,
): Promise<ApiSuccess<SupportComplaintReceipt>> {
  return apiRequest<SupportComplaintReceipt>('/support-complaints', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export async function getRegistrationStatus(lookup: string): Promise<ApiSuccess<RegistrationStatus[]>> {  const normalizedLookup = lookup.replace(/\s+/g, '').toUpperCase()
  const params = new URLSearchParams({ lookup: normalizedLookup })

  const response = await apiRequest<RegistrationStatus[] | RegistrationStatus>(
    `/registrations/status?${params.toString()}`,
  )

  const items = Array.isArray(response.data) ? response.data : [response.data]

  return {
    ...response,
    data: items,
  }
}

export async function getDistricts(): Promise<ApiDistrict[]> {
  const response = await apiRequest<ApiDistrict[]>('/districts')

  return response.data
}

export async function getBatches(): Promise<ApiBatch[]> {
  const response = await apiRequest<ApiBatch[]>('/batches')

  return response.data
}

export async function getUniversities(
  params: {
    search?: string
    near?: string
    limit?: number
    signal?: AbortSignal
  } = {},
): Promise<ApiUniversity[]> {
  const search = new URLSearchParams()
  const query = params.search?.trim() ?? ''

  if (query !== '') {
    search.set('search', query)
  }

  if (params.near?.trim()) {
    search.set('near', params.near.trim())
  }

  if (params.limit) {
    search.set('limit', String(params.limit))
  }

  const suffix = search.toString()
  const response = await apiRequest<ApiUniversity[]>(`/universities${suffix ? `?${suffix}` : ''}`, {
    signal: params.signal,
  })

  return response.data
}

export async function getPriceCategories(): Promise<ApiPriceCategory[]> {
  const response = await apiRequest<ApiPriceCategory[]>('/price-categories')

  return response.data
}

export async function verifyPriceCategoryPin(slug: string, pin: string): Promise<void> {
  await apiRequest<null>(`/price-categories/${encodeURIComponent(slug)}/verify-pin`, {
    method: 'POST',
    body: JSON.stringify({ pin }),
  })
}

export type VoucherVerification = {
  code: string
  status: string
  expired_at?: string | null
  price_category_slug?: string | null
  price_category_name?: string | null
}

export async function verifyVoucher(code: string, edition?: string): Promise<VoucherVerification> {
  const response = await apiRequest<VoucherVerification>('/vouchers/verify', {
    method: 'POST',
    body: JSON.stringify(edition ? { code, edition } : { code }),
  })

  return response.data
}

export type MitraIdentity = {
  name?: string | null
  phone_number?: string | null
}

export type MitraSession = MitraIdentity & { token: string }

export async function mitraLogin(phone: string, pin: string): Promise<MitraSession> {
  const response = await apiRequest<MitraSession>('/mitra/login', {
    method: 'POST',
    body: JSON.stringify({ phone, pin }),
  })

  return response.data
}

export async function getMitraMe(): Promise<MitraIdentity> {
  const response = await apiRequest<MitraIdentity>('/mitra/me')

  return response.data
}

export async function mitraLogout(): Promise<void> {
  await apiRequest<null>('/mitra/logout', { method: 'POST' })
}

export type WhatsAppLoginResult = {
  token: string
  name: string
  phone_number: string
  is_mitra: boolean
}

export async function requestWhatsAppOtp(phone: string): Promise<void> {
  await apiRequest<null>('/auth/whatsapp/request-otp', {
    method: 'POST',
    body: JSON.stringify({ phone }),
  })
}

export async function verifyWhatsAppOtp(phone: string, code: string): Promise<WhatsAppLoginResult> {
  const response = await apiRequest<WhatsAppLoginResult>('/auth/whatsapp/verify-otp', {
    method: 'POST',
    body: JSON.stringify({ phone, code }),
  })

  return response.data
}

export type WhatsAppReverseStart = {
  phone: string
  code: string
  wa_url: string
  token: string
  expires_in: number
  cooldown_seconds: number
  qr_data_url?: string | null
}

export async function startWhatsAppReverseLogin(phone: string): Promise<WhatsAppReverseStart> {
  const response = await apiRequest<WhatsAppReverseStart>('/auth/whatsapp/reverse/start', {
    method: 'POST',
    body: JSON.stringify({ phone }),
  })

  return response.data
}

export type WhatsAppReverseStatus =
  | { status: 'pending' }
  | { status: 'expired' }
  | ({ status: 'confirmed' } & WhatsAppLoginResult)

export async function getWhatsAppReverseLoginStatus(token: string): Promise<WhatsAppReverseStatus> {
  const response = await apiRequest<WhatsAppReverseStatus>(
    `/auth/whatsapp/reverse/status?token=${encodeURIComponent(token)}`,
  )

  return response.data
}

export async function logoutWhatsAppSession(): Promise<void> {
  await apiRequest<null>('/auth/logout', { method: 'POST' })
}

export async function resendRegistrationProofEmail(registrationId: number): Promise<void> {
  await apiRequest(`/registrations/${registrationId}/resend-proof-email`, { method: 'POST' })
}

export type AuthMe = {
  name: string
  phone_number: string
  is_mitra: boolean
  should_refresh?: boolean
}

export async function getAuthMe(): Promise<AuthMe> {
  const response = await apiRequest<AuthMe>('/auth/me')

  return response.data
}

export async function refreshAuthToken(): Promise<{ token: string; expires_at: string }> {
  const response = await apiRequest<{ token: string; expires_at: string }>('/auth/refresh', {
    method: 'POST',
  })

  return response.data
}

export type WhatsAppLoginStatus = {
  configured: boolean
}

export async function getWhatsAppLoginStatus(): Promise<WhatsAppLoginStatus> {
  const response = await apiRequest<WhatsAppLoginStatus>('/auth/whatsapp/status')

  return response.data
}

export type ParticipantRegistration = {
  id: number
  registration_code: string | null
  name: string
  education_level: string
  edition: string
  batch?: string | null
  district?: string | null
  payment_status: PaymentUiStatus
  total_payment: number
  page_number: number | null
  created_at?: string | null
  schedule?: string | null
  location?: string | null
  qr_image?: string | null
}

export async function getParticipantRegistrations(): Promise<ParticipantRegistration[]> {
  const response = await apiRequest<ParticipantRegistration[]>('/participant/registrations')

  return response.data
}

export function getRegistrationQrUrl(code: string): string {
  return registrationQrUrl(apiBaseUrl, code)
}

export type MitraVoucher = {
  code: string
  status: string
  amount?: number | null
  price_category_slug?: string | null
  price_category_name?: string | null
  expired_at?: string | null
  used_at?: string | null
  payment?: number | null
}

export async function getMyVouchers(): Promise<MitraVoucher[]> {
  const response = await apiRequest<MitraVoucher[]>('/mitra/my-vouchers', { method: 'POST' })

  return response.data
}

export type MitraParticipant = {
  id: number
  registration_code?: string | null
  name: string
  edition?: string | null
  education_level?: string | null
  payment_status?: string | null
  registration_date?: string | null
  voucher_code?: string | null
  voucher_type?: string | null
}

export async function getMitraParticipants(): Promise<MitraParticipant[]> {
  const response = await apiRequest<MitraParticipant[]>('/mitra/participants')

  return response.data
}

export async function resendMitraProofEmail(registrationId: number): Promise<void> {
  await apiRequest(`/mitra/participants/${registrationId}/resend-proof-email`, { method: 'POST' })
}

export type VoucherOrderStatus = 'menunggu' | 'lunas' | 'gagal' | 'kedaluwarsa'

export type VoucherOrderItem = {
  price_category_slug: string
  name: string | null
  quantity: number
  unit_price: number
  cashback_per_voucher: number
  subtotal: number
}

export type VoucherOrder = {
  order_code: string
  status: VoucherOrderStatus
  quantity: number
  total_amount: number
  items: VoucherOrderItem[]
  paid_at?: string | null
  expires_at?: string | null
  created_at?: string | null
  created_user?: boolean
  vouchers?: {
    code: string
    status: string
    price_category_slug?: string | null
    price_category_name?: string | null
    expired_at?: string | null
    used_at?: string | null
    payment?: number | null
  }[]
}

export type VoucherType = {
  slug: string
  name: string
  price: number
  code_prefix: string
}

export type MitraSettings = {
  min_voucher_qty: number
  cashback_per_voucher: number
  min_cashback_qty: number
  voucher_types: VoucherType[]
}

export async function getMitraSettings(): Promise<MitraSettings> {
  const response = await apiRequest<MitraSettings>('/mitra/settings')

  return response.data
}

export type SupportInformationItem = {
  title: string
  body: string
  /** Path file di disk public (diisi dari admin); maya di API. */
  image?: string | null
  /** URL siap pakai untuk gambar yang di-upload dari admin. */
  image_url?: string | null
}

export type SupportTutorialVideo = {
  title: string
  /** Tautan YouTube; kosong bila video di-upload sebagai file. */
  url?: string | null
  /** Path file video di disk public (diisi dari admin); maya di API. */
  video?: string | null
  /** URL siap pakai untuk file video yang di-upload dari admin. */
  video_url?: string | null
}

export type SupportWritingTechnique = {
  title: string
  body: string
  /** Path file gambar di disk public (diisi dari admin); maya di API. */
  image?: string | null
  /** URL siap pakai untuk gambar yang di-upload dari admin. */
  image_url?: string | null
  /** Tautan YouTube; kosong bila video di-upload sebagai file. */
  url?: string | null
  /** Path file video di disk public (diisi dari admin); maya di API. */
  video?: string | null
  /** URL siap pakai untuk file video yang di-upload dari admin. */
  video_url?: string | null
}

export type SupportStage = {
  title: string
  /** Path file video di disk public (diisi dari admin); maya di API. */
  video_browser?: string | null
  /** Path file video versi HP di disk public; maya di API. */
  video_hp?: string | null
  /** URL siap pakai untuk video versi Browser. */
  video_browser_url?: string | null
  /** URL siap pakai untuk video versi HP. */
  video_hp_url?: string | null
}

export type SupportInformation = {
  writing_guide: SupportInformationItem[]
  writing_technique: SupportWritingTechnique
  registration_stage: SupportStage
  mitra_join_stage: SupportStage
  /** Hanya ada saat request membawa sesi Mitra yang valid. */
  mitra_voucher_stage?: SupportStage
  tutorial_videos: SupportTutorialVideo[]
}

/** Konten halaman Bantuan & Informasi, dapat diedit dari admin. */
export async function getSupportInformation(signal?: AbortSignal): Promise<SupportInformation> {
  const response = await apiRequest<SupportInformation>('/support-information', { signal })

  return response.data
}

export async function createVoucherOrder(payload: {
  name: string
  phone: string
  pin: string
  items: { price_category_slug: string; quantity: number }[]
}): Promise<VoucherOrder> {
  const response = await apiRequest<VoucherOrder>('/mitra/voucher-orders', {
    method: 'POST',
    body: JSON.stringify(payload),
  })

  return response.data
}

export async function createAuthenticatedVoucherOrder(
  items: { price_category_slug: string; quantity: number }[],
): Promise<VoucherOrder> {
  const response = await apiRequest<VoucherOrder>('/mitra/voucher-orders/authenticated', {
    method: 'POST',
    body: JSON.stringify({ items }),
  })

  return response.data
}

export async function getVoucherOrder(orderCode: string): Promise<VoucherOrder> {
  const response = await apiRequest<VoucherOrder>(`/mitra/voucher-orders/${encodeURIComponent(orderCode)}`)

  return response.data
}

export type VoucherOrderSnapToken = {
  order_code: string
  snap_token: string
  client_key: string
  is_production: boolean
}

export async function createVoucherOrderSnapToken(orderCode: string): Promise<VoucherOrderSnapToken> {
  const response = await apiRequest<VoucherOrderSnapToken>(
    `/mitra/voucher-orders/${encodeURIComponent(orderCode)}/snap-token`,
    { method: 'POST' },
  )

  return response.data
}

export async function syncVoucherOrder(orderCode: string): Promise<VoucherOrder> {
  const response = await apiRequest<VoucherOrder>(
    `/mitra/voucher-orders/${encodeURIComponent(orderCode)}/sync`,
    { method: 'POST' },
  )

  return response.data
}

export type BulkRegistrationItem = {
  voucher_code: string
  name: string
  phone_number: string
  email: string
  edition: string
  district_id: number
  education_level: EducationLevel
  institution_type: InstitutionType
  school_name?: string
  nik?: string
  address?: string
}

export type BulkRegistrationResult = {
  index: number
  success: boolean
  registration_code: string | null
  error: string | null
}

export async function bulkRegisterMitra(payload: {
  idempotency_key: string
  registrations: BulkRegistrationItem[]
}): Promise<BulkRegistrationResult[]> {
  const response = await apiRequest<{ results: BulkRegistrationResult[] }>('/mitra/bulk-register', {
    method: 'POST',
    body: JSON.stringify(payload),
  })

  return response.data.results
}

export async function getRegistrationCampaignStatus(signal?: AbortSignal): Promise<RegistrationCampaignStatus> {
  const response = await apiRequest<RegistrationCampaignStatus>('/registration-campaign/status', { signal })

  return response.data
}

export async function getCommunities(
  params: {
    edition?: string
    search?: string
    page?: number
    signal?: AbortSignal
  } = {},
): Promise<ApiCommunityResponse> {
  const searchParams = new URLSearchParams()

  if (params.edition) {
    searchParams.set('edition', params.edition)
  }

  if (params.search?.trim()) {
    searchParams.set('search', params.search.trim())
  }

  if (params.page && params.page > 1) {
    searchParams.set('page', String(params.page))
  }

  const query = searchParams.toString()
  const path = query ? `/communities?${query}` : '/communities'
  // Paginator mentah: jangan unwrap, atau `meta`/`period` ikut hilang dan
  // `data` menjadi array sehingga `response.data.data` undefined.
  const response = await apiRequest<ApiCommunityResponse>(path, { signal: params.signal }, false)

  // Normalizer bersifat defensif (data/meta/period boleh kosong/undefined supaya
  // tidak crash). Saat API sehat, hasilnya persis ApiCommunityResponse, jadi
  // tipe dikembalikan lewat cast tunggal di sini.
  return normalizeCommunityResponse(response.data) as unknown as ApiCommunityResponse
}

export async function createCommunity(payload: {
  name: string
  base_district_id: number
}): Promise<ApiSuccess<{ id: number; name: string; base_district: { id: number; name: string } }>> {
  return apiRequest('/communities', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export async function syncMidtransRegistrationStatus(registrationCode: string): Promise<PaymentUiStatus> {
  const normalized = registrationCode.replace(/\s+/g, '').toUpperCase()

  const { data } = await apiRequest<{ payment_status: string }>('/midtrans/sync-status', {
    method: 'POST',
    body: JSON.stringify({ registration_code: normalized }),
  })

  if (data.payment_status === 'success' || data.payment_status === 'failed' || data.payment_status === 'pending') {
    return data.payment_status
  }

  return 'pending'
}

export async function getSchoolOptions(districtId: string, educationLevel: EducationLevel): Promise<ApiOption[]> {
  const params = new URLSearchParams({ education_level: educationLevel })

  if (districtId) {
    params.set('district_id', districtId)
  }

  const response = await apiRequest<ApiOption[]>(`/school-options?${params.toString()}`)

  return response.data
}

export async function fetchMosques(params: {
  query?: string
  districtId?: string
  city?: string
  limit?: number
  signal?: AbortSignal
}): Promise<ApiMosque[]> {
  const search = new URLSearchParams()
  const query = params.query?.trim() ?? ''

  if (query.length >= 2) {
    search.set('q', query)
  }

  if (params.districtId) {
    search.set('district_id', params.districtId)
  }

  if (params.city?.trim()) {
    search.set('city', params.city.trim())
  }

  search.set('limit', String(params.limit ?? 10))

  const response = await apiRequest<ApiMosque[]>(`/mosques?${search.toString()}`, {
    signal: params.signal,
  })

  return response.data
}

export type SchoolNameMatch = ApiOption & {
  /** Skor similarity 0..1 (untuk debug, jangan ditampilkan ke user). */
  score?: number
}

export async function fetchSchoolNameMatches(params: {
  query: string
  educationLevel: EducationLevel
  districtId?: string
  signal?: AbortSignal
}): Promise<SchoolNameMatch[]> {
  const trimmed = params.query.trim()
  if (trimmed.length < 2) {
    return []
  }

  const search = new URLSearchParams({
    q: trimmed,
    education_level: params.educationLevel,
  })

  if (params.districtId) {
    search.set('district_id', params.districtId)
  }

  const response = await apiRequest<SchoolNameMatch[]>(`/school-options/match?${search.toString()}`, {
    signal: params.signal,
  })

  return response.data
}

export type LocalParticipantRegistration = {
  id: number
  registration_code: string | null
  payment_reference?: string | null
  name: string
  phone_number: string
  school_name?: string | null
  edition?: string | null
  education_level: string
  institution_type?: string | null
  page_number: number | null
  status: PaymentUiStatus
  total_payment: number
  payment_expires_at?: string | null
  district_name?: string | null
  batch_name?: string | null
  created_at?: string | null
  updated_at?: string | null
}

function relationName(value: unknown): string | null {
  if (typeof value === 'string') {
    return value.trim() === '' ? null : value
  }

  if (value && typeof value === 'object' && 'name' in value) {
    const name = (value as { name?: unknown }).name
    return typeof name === 'string' && name.trim() !== '' ? name : null
  }

  return null
}

function toLocalRegistration(registration: Registration): LocalParticipantRegistration {
  return {
    id: registration.id,
    registration_code: registration.registration_code ?? null,
    payment_reference: registration.payment_reference ?? null,
    name: registration.name,
    phone_number: registration.phone_number,
    school_name: registration.school_name ?? null,
    edition: registration.edition ?? null,
    education_level: registration.education_level,
    institution_type: registration.institution_type ?? null,
    page_number: registration.page_number ?? null,
    status: registration.status,
    total_payment: registration.total_payment,
    payment_expires_at: registration.payment_expires_at ?? null,
    district_name: relationName(registration.district),
    batch_name: relationName(registration.batch),
    created_at: registration.created_at ?? null,
    updated_at: registration.updated_at ?? null,
  }
}

export function saveLocalRegistration(registration: Registration) {
  try {
    const snapshot = toLocalRegistration(registration)
    const existing = getLocalRegistrations()
    const next = [
      snapshot,
      ...existing.filter((item) => {
        if (item.id === snapshot.id) return false
        if (snapshot.registration_code && item.registration_code === snapshot.registration_code) return false
        return true
      }),
    ].slice(0, 20)

    localStorage.setItem(localRegistrationsKey, JSON.stringify(next))
  } catch {
    // Penyimpanan ditolak: data tetap tersedia lewat sessionStorage.
  }
}

export function getLocalRegistrations(): LocalParticipantRegistration[] {
  try {
    const raw = localStorage.getItem(localRegistrationsKey)

    if (!raw) {
      return []
    }

    const parsed: unknown = JSON.parse(raw)

    if (!Array.isArray(parsed)) {
      return []
    }

    return parsed.filter(
      (item): item is LocalParticipantRegistration =>
        Boolean(item) && typeof item === 'object' && typeof (item as { name?: unknown }).name === 'string',
    )
  } catch {
    return []
  }
}

export function saveLastRegistration(registration: Registration) {
  sessionStorage.setItem(lastRegistrationKey, JSON.stringify(registration))
  saveLocalRegistration(registration)
}

export function getLastRegistration(): Registration | null {
  const rawRegistration = sessionStorage.getItem(lastRegistrationKey)

  if (!rawRegistration) {
    return null
  }

  try {
    return JSON.parse(rawRegistration) as Registration
  } catch {
    sessionStorage.removeItem(lastRegistrationKey)
    return null
  }
}

export type ApiAppVersion = {
  latest_version: string
  apk_url: string
  notes: string | null
}

export async function getAppVersion(signal?: AbortSignal): Promise<ApiAppVersion | null> {
  const response = await apiRequest<ApiAppVersion | null>('/app-version', { signal })

  return response.data
}
