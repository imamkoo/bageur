import assert from 'node:assert/strict'
import test from 'node:test'
import { computeVoucherOrder } from '../src/lib/voucherOrder.mjs'

const types = [
  { slug: 'reguler', name: 'Reguler', price: 35000 },
  { slug: 'vip', name: 'VIP', price: 50000 },
]
const settings = { min_voucher_qty: 5, cashback_per_voucher: 2500, min_cashback_qty: 5 }

test('computes a mixed order with per-type cashback and total', () => {
  const result = computeVoucherOrder(types, { reguler: '5', vip: '5' }, settings)

  assert.equal(result.error, null)
  assert.equal(result.quantity, 10)
  assert.equal(result.total, 5 * 32500 + 5 * 47500)
  assert.deepEqual(result.items.map((item) => item.price_category_slug), ['reguler', 'vip'])
})

test('rejects a type below the minimum', () => {
  const result = computeVoucherOrder(types, { reguler: '5', vip: '2' }, settings)

  assert.match(result.error ?? '', /Minimal 5 voucher untuk jenis VIP/)
})

test('rejects an empty selection', () => {
  assert.match(computeVoucherOrder(types, { reguler: '0', vip: '0' }, settings).error ?? '', /minimal satu jenis/)
})

test('rejects more than 10000 vouchers', () => {
  assert.match(computeVoucherOrder(types, { reguler: '10000', vip: '5' }, settings).error ?? '', /10.000/)
})

test('gives no cashback below the cashback minimum', () => {
  const result = computeVoucherOrder(types, { reguler: '5' }, { ...settings, min_cashback_qty: 6 })

  assert.equal(result.total, 5 * 35000)
})

test('never lets cashback exceed the type price', () => {
  const result = computeVoucherOrder([{ slug: 'gratis', name: 'Gratis', price: 1000 }], { gratis: '5' }, settings)

  assert.equal(result.items[0].cashback_per_voucher, 999)
  assert.equal(result.total, 5)
})
