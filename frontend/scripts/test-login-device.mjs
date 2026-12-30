import assert from 'node:assert/strict'
import test from 'node:test'
import { shouldShowLoginQr } from '../src/lib/loginDevice.mjs'

test('shows a login QR on desktop and native tablets only', () => {
  assert.equal(shouldShowLoginQr({ isNative: false, platform: 'web', screenWidth: 1440, pointerCoarse: false }), true)
  assert.equal(shouldShowLoginQr({ isNative: false, platform: 'web', screenWidth: 390, pointerCoarse: true }), false)
  assert.equal(shouldShowLoginQr({ isNative: true, platform: 'android', screenWidth: 360, pointerCoarse: true }), false)
  assert.equal(shouldShowLoginQr({ isNative: true, platform: 'android', screenWidth: 800, pointerCoarse: true }), true)
  assert.equal(shouldShowLoginQr({ isNative: true, platform: 'ios', screenWidth: 1024, pointerCoarse: true }), true)
})
