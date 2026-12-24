import assert from 'node:assert/strict'
import test from 'node:test'
import { applyRowChange } from '../src/lib/mitraRow.mjs'

test('voucher_code is normalized to uppercase unambiguous alphabet', () => {
  const row = { id: 'r1', voucher_code: '', nik: '' }
  const next = applyRowChange(row, 'voucher_code', 'ab2c-3d')
  assert.equal(next.voucher_code, 'AB2C3D')
})

test('nik keeps only 16 digits', () => {
  const row = { id: 'r1', voucher_code: '', nik: '' }
  const next = applyRowChange(row, 'nik', '0812 3456 7890 1234 99')
  assert.equal(next.nik, '0812345678901234')
})

test('other fields are stored as typed without mutating the source row', () => {
  const row = { id: 'r1', voucher_code: '', nik: '', name: '' }
  const next = applyRowChange(row, 'name', 'Ahmad')
  assert.equal(next.name, 'Ahmad')
  assert.equal(row.name, '')
})
