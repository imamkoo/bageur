import assert from 'node:assert/strict'
import test from 'node:test'
import { campaignGateState } from '../src/lib/campaign-gate.mjs'

test('campaign gate opens only when the API explicitly reports is_open true', () => {
  assert.deepEqual(campaignGateState({ status: { is_open: true, message: 'Pendaftaran sedang dibuka.' } }), {
    canRegister: true,
    notice: 'Pendaftaran sedang dibuka.',
  })
})

test('campaign gate shows the API close message when the campaign is closed', () => {
  const state = campaignGateState({
    status: { is_open: false, message: 'Pendaftaran telah ditutup. Silakan kembali saat pendaftaran dibuka.' },
  })

  assert.equal(state.canRegister, false)
  assert.match(state.notice, /Pendaftaran telah ditutup/)
})

test('campaign gate stays closed while the status request is loading', () => {
  const state = campaignGateState({ status: null, isLoading: true })

  assert.equal(state.canRegister, false)
  assert.notEqual(state.notice, null)
})

test('campaign gate fails closed when the status request errors even with stale open data', () => {
  const state = campaignGateState({
    status: { is_open: true, message: 'Pendaftaran sedang dibuka.' },
    error: 'jaringan bermasalah',
  })

  assert.equal(state.canRegister, false)
  assert.match(state.notice, /tidak dapat diverifikasi/)
})

test('campaign gate fails closed when no status has been received', () => {
  assert.equal(campaignGateState().canRegister, false)
  assert.equal(campaignGateState({ status: {} }).canRegister, false)
  assert.equal(campaignGateState({ status: { is_open: 'true' } }).canRegister, false)
})
