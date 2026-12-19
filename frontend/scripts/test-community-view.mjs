import assert from 'node:assert/strict'
import test from 'node:test'
import {
  bookingDisplay,
  communityProgress,
  communitySelectorState,
  getPaymentIdentity,
} from '../src/lib/community-view.mjs'

test('community progress counts complete mushafs and remainder', () => {
  assert.deepEqual(communityProgress(700), { fullMushafs: 1, remainder: 97 })
})

test('community progress follows a configured allocation group size', () => {
  assert.deepEqual(communityProgress(700, 3), { fullMushafs: 233, remainder: 1 })
  assert.deepEqual(communityProgress(-5, 0), { fullMushafs: 0, remainder: 0 })
})

test('community selector explains that no period is active once loading finishes', () => {
  assert.deepEqual(communitySelectorState({ period: null, isLoading: false }), {
    isPeriodOpen: false,
    notice: 'Belum ada periode komunitas aktif. Hubungi admin untuk membuka periode pendaftaran.',
  })
})

test('community selector stays quiet while the catalog is still loading', () => {
  assert.deepEqual(communitySelectorState({ period: null, isLoading: true }), {
    isPeriodOpen: false,
    notice: null,
  })
})

test('community selector warns when the active period is not open', () => {
  const closing = communitySelectorState({ period: { id: 5, name: 'Ramadan 1447', status: 'closing' } })

  assert.equal(closing.isPeriodOpen, false)
  assert.match(closing.notice, /Ramadan 1447/)
  assert.match(closing.notice, /sedang ditutup/)
})

test('community selector allows registration only for an open period', () => {
  const open = communitySelectorState({ period: { id: 5, name: 'Ramadan 1447', status: 'open' } })

  assert.equal(open.isPeriodOpen, true)
  assert.equal(open.notice, null)
})

test('payment identity prefers registration_code and falls back to payment_reference', () => {
  assert.equal(
    getPaymentIdentity({ registration_code: 'G449-REG-001', payment_reference: 'G449-COM-1234' }),
    'G449-REG-001',
  )
  assert.equal(getPaymentIdentity({ registration_code: null, payment_reference: 'G449-COM-1234' }), 'G449-COM-1234')
  assert.equal(getPaymentIdentity({ registration_code: '   ' }), null)
  assert.equal(getPaymentIdentity({}), null)
})

test('paid registration awaiting allocation cannot be paid again or show a page', () => {
  assert.deepEqual(
    bookingDisplay({
      status: 'success',
      allocation_state: 'awaiting_allocation',
      payment_reference: 'G449-COM-ABC',
      registration_code: null,
      page_number: null,
    }),
    {
      canPay: false,
      paymentReference: 'G449-COM-ABC',
      code: null,
      page: null,
      allocationLabel: 'Menunggu pembagian mushaf',
    },
  )
})

test('pending registration awaiting payment can pay by its payment reference', () => {
  assert.deepEqual(
    bookingDisplay({
      status: 'pending',
      allocation_state: 'awaiting_payment',
      payment_reference: 'G449-COM-ABC',
      registration_code: null,
      page_number: null,
    }),
    {
      canPay: true,
      paymentReference: 'G449-COM-ABC',
      code: null,
      page: null,
      allocationLabel: 'Menunggu pembayaran',
    },
  )
})

test('canceled and late-settlement registrations cannot be paid again', () => {
  assert.equal(bookingDisplay({ status: 'canceled', allocation_state: 'canceled' }).canPay, false)
  assert.equal(
    bookingDisplay({ status: 'payment_exception_needs_review', allocation_state: 'payment_review' }).canPay,
    false,
  )
  assert.equal(
    bookingDisplay({ status: 'payment_exception_needs_review', allocation_state: 'payment_review' }).allocationLabel,
    'Menunggu tinjauan pembayaran',
  )
})

test('legacy registration keeps its final code and allocation display', () => {
  assert.deepEqual(
    bookingDisplay({
      status: 'pending',
      registration_code: '3171030-REGULER-SD-001',
      page_number: 12,
      allocation_state: 'allocated',
    }),
    {
      canPay: true,
      paymentReference: '3171030-REGULER-SD-001',
      code: '3171030-REGULER-SD-001',
      page: 12,
      allocationLabel: null,
    },
  )
})

test('community names remain literal plain text including HTML-like content', () => {
  const name = '<img src=x onerror=alert(1)>'
  assert.equal(bookingDisplay({ community_name: name }).communityName, name)
})
