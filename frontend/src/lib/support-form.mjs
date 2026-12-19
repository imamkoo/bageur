export const SUPPORT_CATEGORY_OPTIONS = [
  { value: 'registration', label: 'Pendaftaran & kode booking' },
  { value: 'payment', label: 'Pembayaran' },
  { value: 'data', label: 'Data pribadi & permintaan hak data' },
  { value: 'other', label: 'Lainnya' },
]

const NAME_MAX = 100
const EMAIL_MAX = 255
const REGISTRATION_CODE_MAX = 60
const MESSAGE_MAX = 2000
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

export function initialSupportFormValues() {
  return {
    name: '',
    email: '',
    category: '',
    registration_code: '',
    message: '',
  }
}

export function validateSupportForm(values = {}) {
  const errors = {}
  const name = (values.name ?? '').trim()
  const email = (values.email ?? '').trim()
  const category = (values.category ?? '').trim()
  const registrationCode = (values.registration_code ?? '').trim()
  const message = (values.message ?? '').trim()

  if (!name) {
    errors.name = 'Nama pelapor wajib diisi.'
  } else if (name.length > NAME_MAX) {
    errors.name = `Nama pelapor maksimal ${NAME_MAX} karakter.`
  }

  if (!email) {
    errors.email = 'Email wajib diisi.'
  } else if (email.length > EMAIL_MAX) {
    errors.email = `Email maksimal ${EMAIL_MAX} karakter.`
  } else if (!EMAIL_PATTERN.test(email)) {
    errors.email = 'Format email belum benar.'
  }

  if (!category) {
    errors.category = 'Pilih kategori masalah.'
  } else if (!SUPPORT_CATEGORY_OPTIONS.some((option) => option.value === category)) {
    errors.category = 'Kategori masalah tidak dikenali.'
  }

  if (registrationCode.length > REGISTRATION_CODE_MAX) {
    errors.registration_code = `Kode pendaftaran maksimal ${REGISTRATION_CODE_MAX} karakter.`
  }

  if (!message) {
    errors.message = 'Pesan wajib diisi.'
  } else if (message.length > MESSAGE_MAX) {
    errors.message = `Pesan maksimal ${MESSAGE_MAX} karakter.`
  }

  return errors
}

export function buildSupportPayload(values) {
  const payload = {
    name: (values.name ?? '').trim(),
    email: (values.email ?? '').trim(),
    category: (values.category ?? '').trim(),
    message: (values.message ?? '').trim(),
  }
  const registrationCode = (values.registration_code ?? '').trim()

  if (registrationCode) {
    payload.registration_code = registrationCode
  }

  return payload
}
