import assert from 'node:assert/strict'
import test from 'node:test'
import { normalizeCommunityResponse } from '../src/lib/community-view.mjs'

test('keeps the raw paginator shape from /api/communities (data, meta, period)', () => {
  const payload = {
    data: [{ id: 1, name: 'Komunitas A', base_district: { id: 1, name: 'Sumedang Utara' } }],
    meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
    period: { id: 1, name: 'GEMMA449', status: 'open' },
  }

  assert.deepEqual(normalizeCommunityResponse(payload), payload)
})

test('keeps the period so the open badge and registration state are not lost', () => {
  const { period, data } = normalizeCommunityResponse({
    data: [],
    meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 },
    period: { id: 1, name: 'GEMMA449', status: 'open' },
  })

  assert.equal(period?.status, 'open')
  assert.equal(period?.name, 'GEMMA449')
  assert.deepEqual(data, [])
})

test('handles an envelope-wrapped payload {success, data: paginator}', () => {
  const { data, period, meta } = normalizeCommunityResponse({
    success: true,
    message: '',
    data: {
      data: [{ id: 7, name: 'Komunitas B' }],
      meta: { current_page: 2, last_page: 3, per_page: 25, total: 61 },
      period: { id: 1, name: 'GEMMA449', status: 'open' },
    },
  })

  assert.equal(data.length, 1)
  assert.equal(period?.status, 'open')
  assert.equal(meta?.total, 61)
})

test('never crashes when the payload or .data is missing (regression: `.find` on undefined)', () => {
  for (const payload of [undefined, null, {}, { data: undefined }, { data: null }, 'nope', 42]) {
    const { data, meta, period } = normalizeCommunityResponse(payload)
    assert.deepEqual(data, [])
    assert.equal(meta, null)
    assert.equal(period, null)
  }
})

test('drops non-array items so renderers can safely call data.find and data.map', () => {
  const { data } = normalizeCommunityResponse({ data: 'WILL-CRASH', meta: null, period: null })
  assert.deepEqual(data, [])
})
