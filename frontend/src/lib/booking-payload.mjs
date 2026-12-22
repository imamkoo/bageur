const PUBLIC_EDITIONS = ['reguler', 'vip', 'uji_coba']

export function validateBookingValues(values = {}) {
  const errors = {}

  if (values.edition !== undefined && values.edition !== null && !PUBLIC_EDITIONS.includes(values.edition)) {
    errors.edition = 'Kategori pendaftaran tidak tersedia untuk pendaftaran baru.'
  }

  if (values.institution_type === 'KOMUNITAS') {
    if (!values.community_id || !values.period_id) {
      errors.community_id = 'Silakan pilih komunitas yang terdaftar.'
    } else if (values.period_status !== 'open') {
      errors.community_id = 'Pendaftaran komunitas saat ini tidak dapat menerima peserta baru.'
    }
  }

  return errors
}

export function buildBookingPayload(input = {}) {
  const isCommunity = input.institution_type === 'KOMUNITAS'

  const payload = {
    name: input.name,
    phone_number: input.phone_number,
    edition: input.edition,
    institution_type: input.institution_type,
    district_id: Number(input.district_id),
    education_level: input.education_level,
  }

  if (input.edition_pin) {
    payload.edition_pin = input.edition_pin
  }

  if (input.voucher_code) {
    payload.voucher_code = input.voucher_code
  }

  if (input.email) {
    payload.email = input.email
  }

  if (input.nik) {
    payload.nik = input.nik
  }

  if (input.address) {
    payload.address = input.address
  }

  if (isCommunity) {
    if (input.community_id !== undefined && input.community_id !== null && input.community_id !== '') {
      payload.community_id = Number(input.community_id)
    }
    if (input.period_id !== undefined && input.period_id !== null && input.period_id !== '') {
      payload.period_id = Number(input.period_id)
    }
  } else {
    if (input.school_name) {
      payload.school_name = input.school_name
    }
    if (input.mosque_id !== undefined && input.mosque_id !== null && input.mosque_id !== '') {
      payload.mosque_id = Number(input.mosque_id)
    }
    if (input.university_id !== undefined && input.university_id !== null && input.university_id !== '') {
      payload.university_id = Number(input.university_id)
    }
    if (input.exclude_from_school_suggestions !== undefined) {
      payload.exclude_from_school_suggestions = Boolean(input.exclude_from_school_suggestions)
    }
  }

  return payload
}
