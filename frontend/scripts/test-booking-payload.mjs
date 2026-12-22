import assert from 'node:assert/strict'
import test from 'node:test'
import { buildBookingPayload, validateBookingValues } from '../src/lib/booking-payload.mjs'

test('community registrants require a selected community and period', () => {
  for (const edition of ['reguler', 'vip']) {
    const errors = validateBookingValues({
      edition,
      institution_type: 'KOMUNITAS',
      community_id: null,
      period_id: null,
      period_status: 'open',
    })

    assert.equal(errors.community_id, 'Silakan pilih komunitas yang terdaftar.', `${edition} should require a community`)
  }
})

test('community registrants require an explicitly open period', () => {
  const unknown = validateBookingValues({
    edition: 'reguler',
    institution_type: 'KOMUNITAS',
    community_id: 12,
    period_id: 7,
    period_status: null,
  })
  const closing = validateBookingValues({
    edition: 'vip',
    institution_type: 'KOMUNITAS',
    community_id: 12,
    period_id: 7,
    period_status: 'closing',
  })

  assert.equal(unknown.community_id, 'Pendaftaran komunitas saat ini tidak dapat menerima peserta baru.')
  assert.equal(closing.community_id, 'Pendaftaran komunitas saat ini tidak dapat menerima peserta baru.')
})

test('community registrants with an open period pass community validation', () => {
  const errors = validateBookingValues({
    edition: 'reguler',
    institution_type: 'KOMUNITAS',
    community_id: 12,
    period_id: 7,
    period_status: 'open',
  })

  assert.equal(errors.community_id, undefined)
})

test('public registration accepts Reguler, VIP, and Uji Coba editions', () => {
  assert.equal(validateBookingValues({ edition: 'kampung' }).edition, 'Kategori pendaftaran tidak tersedia untuk pendaftaran baru.')
  assert.equal(validateBookingValues({ edition: 'reguler' }).edition, undefined)
  assert.equal(validateBookingValues({ edition: 'vip' }).edition, undefined)
  assert.equal(validateBookingValues({ edition: 'uji_coba' }).edition, undefined)
})

test('constructs a community booking payload with community_id and period_id', () => {
  const payload = buildBookingPayload({
    name: 'Ahmad Community',
    phone_number: '081234567890',
    edition: 'reguler',
    institution_type: 'KOMUNITAS',
    district_id: '3171010',
    education_level: 'UMUM',
    nik: '3171010101010001',
    address: 'Jl. Merdeka No. 1, Bandung',
    email: 'ahmad@example.com',
    community_id: 42,
    period_id: 7,
  })

  assert.deepEqual(payload, {
    name: 'Ahmad Community',
    phone_number: '081234567890',
    edition: 'reguler',
    institution_type: 'KOMUNITAS',
    district_id: 3171010,
    education_level: 'UMUM',
    nik: '3171010101010001',
    address: 'Jl. Merdeka No. 1, Bandung',
    email: 'ahmad@example.com',
    community_id: 42,
    period_id: 7,
  })
})

test('omits community fields for non-community bookings', () => {
  const payload = buildBookingPayload({
    name: 'Budi Santoso',
    phone_number: '081234567891',
    edition: 'reguler',
    institution_type: 'SEKOLAH',
    school_name: 'SMA 1 Bandung',
    district_id: '3171010',
    education_level: 'SMA',
    community_id: 42,
    period_id: 7,
  })

  assert.equal(payload.community_id, undefined)
  assert.equal(payload.period_id, undefined)
  assert.equal(payload.school_name, 'SMA 1 Bandung')
})

test('includes the trial pin in the booking payload', () => {
  const payload = buildBookingPayload({
    name: 'Uji Coba',
    phone_number: '081234567891',
    edition: 'uji_coba',
    edition_pin: 'PIN123',
    institution_type: 'UMUM',
    district_id: '3171010',
    education_level: 'UMUM',
    school_name: 'Lembaga Uji',
  })

  assert.equal(payload.edition_pin, 'PIN123')
})

test('omits the trial pin when it is empty', () => {
  const payload = buildBookingPayload({
    edition: 'reguler',
    edition_pin: '',
  })

  assert.equal(payload.edition_pin, undefined)
})

test('voucher code is forwarded only when filled', () => {
  const base = {
    name: 'Peserta',
    phone_number: '6281234567890',
    edition: 'reguler',
    institution_type: 'SEKOLAH',
    district_id: 1,
    education_level: 'SMA',
    school_name: 'SMAN 1',
  }

  assert.equal('voucher_code' in buildBookingPayload(base), false)
  assert.equal(buildBookingPayload({ ...base, voucher_code: '' }).voucher_code, undefined)
  assert.equal(buildBookingPayload({ ...base, voucher_code: 'A3F9K2' }).voucher_code, 'A3F9K2')
})

test('constructs a university booking payload with university_id', () => {
  const payload = buildBookingPayload({
    name: 'Mahasiswa',
    phone_number: '081234567890',
    edition: 'reguler',
    institution_type: 'UNIVERSITAS',
    district_id: '3273010',
    education_level: 'UMUM',
    school_name: 'Universitas Padjadjaran',
    university_id: '12',
    nik: '3273010101010001',
    address: 'Jl. Kampus No. 1',
  })

  assert.equal(payload.institution_type, 'UNIVERSITAS')
  assert.equal(payload.university_id, 12)
  assert.equal(payload.school_name, 'Universitas Padjadjaran')
})
