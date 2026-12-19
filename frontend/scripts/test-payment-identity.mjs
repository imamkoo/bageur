import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'

const paymentStatusUi = await readFile(new URL('../src/lib/paymentStatusUi.ts', import.meta.url), 'utf8')
const apiTypes = await readFile(new URL('../src/lib/api.ts', import.meta.url), 'utf8')

test('API types expose nullable registration identity and review statuses', () => {
  assert.match(apiTypes, /registration_code: string \| null/)
  assert.match(apiTypes, /page_number: number \| null/)
  assert.match(apiTypes, /payment_reference\?: string \| null/)
  assert.match(apiTypes, /payment_exception_needs_review/)
  assert.match(apiTypes, /RegistrationCampaignStatus/)
  assert.match(apiTypes, /ApiCommunityPeriod/)
})

test('canceled and late settlement statuses have explicit participant copy', () => {
  assert.match(paymentStatusUi, /canceled: \{/)
  assert.match(paymentStatusUi, /payment_exception_needs_review: \{/)
  assert.match(paymentStatusUi, /Daftar Ulang/)
  assert.match(paymentStatusUi, /Perlu tinjauan panitia/)
  assert.match(paymentStatusUi, /tidak aktif otomatis/)
})
