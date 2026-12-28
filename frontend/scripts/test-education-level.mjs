import assert from 'node:assert/strict'
import test from 'node:test'
import { EDUCATION_LEVEL_OPTIONS, educationLevelLabel } from '../src/lib/educationLevel.mjs'

test('jenjang options show the school equivalent', () => {
  assert.deepEqual(EDUCATION_LEVEL_OPTIONS, [
    { value: 'SD', label: 'SD-MI' },
    { value: 'SMP', label: 'SMP-MTs' },
    { value: 'SMA', label: 'SMA-MA' },
  ])
})

test('jenjang label keeps umum, unknown, and empty values readable', () => {
  assert.equal(educationLevelLabel('SD'), 'SD-MI')
  assert.equal(educationLevelLabel('smp'), 'SMP-MTs')
  assert.equal(educationLevelLabel('UMUM'), 'UMUM')
  assert.equal(educationLevelLabel('Lain'), 'Lain')
  assert.equal(educationLevelLabel(null), '-')
})
