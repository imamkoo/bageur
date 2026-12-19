const DEFAULT_ALLOCATION_GROUP_SIZE = 603

// /api/communities mengembalikan paginator mentah ({data, meta, period}) tanpa
// envelope `success`. apiRequest sengaja tidak meng-unwrap respons ini, jadi
// normalizer ini menjaga bentuknya tetap utuh dan tidak pernah menghasilkan
// `data: undefined` (penyebab crash `.find` pada CommunitySelector).
export function normalizeCommunityResponse(payload) {
  const root = payload && typeof payload === 'object' && !Array.isArray(payload) ? payload : {}
  const source =
    root.data && typeof root.data === 'object' && !Array.isArray(root.data) ? root.data : root

  const data = Array.isArray(source.data) ? source.data : []
  const meta = source.meta && typeof source.meta === 'object' && !Array.isArray(source.meta) ? source.meta : null
  const period =
    source.period && typeof source.period === 'object' && !Array.isArray(source.period) ? source.period : null

  return { data, meta, period }
}

export function communityProgress(successCount = 0, groupSize = DEFAULT_ALLOCATION_GROUP_SIZE) {
  const safeGroup = Number.isFinite(groupSize) && groupSize > 0 ? Math.floor(groupSize) : DEFAULT_ALLOCATION_GROUP_SIZE
  const safeCount = Number.isFinite(successCount) ? Math.max(0, Math.floor(successCount)) : 0

  return {
    fullMushafs: Math.floor(safeCount / safeGroup),
    remainder: safeCount % safeGroup,
  }
}

export function communitySelectorState({ period = null, isLoading = false } = {}) {
  const isPeriodOpen = period?.status === 'open'

  let notice = null
  if (!period && !isLoading) {
    notice = 'Belum ada periode komunitas aktif. Hubungi admin untuk membuka periode pendaftaran.'
  } else if (period && !isPeriodOpen) {
    notice = `Pendaftaran komunitas untuk periode ${period.name} sedang ditutup / dalam proses pembagian mushaf.`
  }

  return { isPeriodOpen, notice }
}

export function getPaymentIdentity(registration = {}) {
  const code =
    typeof registration?.registration_code === 'string' && registration.registration_code.trim() !== ''
      ? registration.registration_code.trim()
      : null

  if (code) {
    return code
  }

  const reference =
    typeof registration?.payment_reference === 'string' && registration.payment_reference.trim() !== ''
      ? registration.payment_reference.trim()
      : null

  return reference
}

export function bookingDisplay(registration = {}) {
  const status = registration?.status
  const allocationState = registration?.allocation_state
  const paymentReference = getPaymentIdentity(registration)
  const code =
    typeof registration?.registration_code === 'string' && registration.registration_code.trim() !== ''
      ? registration.registration_code
      : null
  const page = typeof registration?.page_number === 'number' ? registration.page_number : null

  const isPending = status === 'pending'
  const isCanceledOrFailed = status === 'canceled' || status === 'failed' || allocationState === 'canceled'
  const isPaymentReview = status === 'payment_exception_needs_review' || allocationState === 'payment_review'
  const isAwaitingAllocation = allocationState === 'awaiting_allocation'

  const canPay = isPending && !isCanceledOrFailed && !isPaymentReview

  let allocationLabel = null
  if (isPaymentReview) {
    allocationLabel = 'Menunggu tinjauan pembayaran'
  } else if (isAwaitingAllocation) {
    allocationLabel = 'Menunggu pembagian mushaf'
  } else if (allocationState === 'awaiting_payment') {
    allocationLabel = 'Menunggu pembayaran'
  }

  return {
    canPay,
    paymentReference,
    code,
    page,
    allocationLabel,
    ...(typeof registration?.community_name === 'string' ? { communityName: registration.community_name } : {}),
  }
}
