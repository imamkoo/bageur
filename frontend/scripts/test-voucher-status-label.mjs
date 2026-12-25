import assert from 'node:assert/strict'
import test from 'node:test'
import { voucherStatusLabel } from '../src/lib/voucher.mjs'

test('status terbit dan tersedia sama-sama berlabel Tersedia', () => {
  assert.equal(voucherStatusLabel('tersedia'), 'Tersedia')
  assert.equal(voucherStatusLabel('terbit'), 'Tersedia')
})

test('status lain tetap berlabel sendiri', () => {
  assert.equal(voucherStatusLabel('terpakai'), 'Terpakai')
  assert.equal(voucherStatusLabel('batal'), 'Batal')
})

test('status tak dikenal tidak disembunyikan', () => {
  assert.equal(voucherStatusLabel('kadaluarsa'), 'kadaluarsa')
  assert.equal(voucherStatusLabel(''), '-')
  assert.equal(voucherStatusLabel(null), '-')
})
