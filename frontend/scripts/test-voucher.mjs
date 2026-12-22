import assert from 'node:assert/strict'
import test from 'node:test'
import { normalizeVoucherCode } from '../src/lib/voucher.mjs'

test('voucher code is uppercased and stripped of separators', () => {
  assert.equal(normalizeVoucherCode(' ab-cd1e '), 'ABCDE')
})

test('voucher code keeps only the unambiguous alphabet', () => {
  assert.equal(normalizeVoucherCode('a3f9k2'), 'A3F9K2')
  assert.equal(normalizeVoucherCode('ILO01'), '')
})

test('voucher code is capped at six characters', () => {
  assert.equal(normalizeVoucherCode('1234567890').length, 6)
  assert.equal(normalizeVoucherCode('A3F9K2XYZ'), 'A3F9K2')
})

test('empty input stays empty', () => {
  assert.equal(normalizeVoucherCode(''), '')
  assert.equal(normalizeVoucherCode(undefined), '')
})
