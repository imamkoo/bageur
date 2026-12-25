import assert from 'node:assert/strict'
import test from 'node:test'
import { compareVersions, isNewerVersion } from '../src/lib/app-version.mjs'

test('versi yang sama bernilai nol', () => {
  assert.equal(compareVersions('1.2.1', '1.2.1'), 0)
})

test('kenaikan patch, minor, dan major semuanya lebih baru', () => {
  assert.equal(isNewerVersion('1.2.2', '1.2.1'), true)
  assert.equal(isNewerVersion('1.3.0', '1.2.9'), true)
  assert.equal(isNewerVersion('2.0.0', '1.9.9'), true)
})

test('versi lebih lama atau sama tidak memicu update', () => {
  assert.equal(isNewerVersion('1.2.1', '1.2.1'), false)
  assert.equal(isNewerVersion('1.2.0', '1.2.1'), false)
})

test('perbandingan numerik, bukan leksikal (1.10.0 > 1.9.0)', () => {
  assert.equal(isNewerVersion('1.10.0', '1.9.0'), true)
})

test('versi tidak valid tidak pernah memicu update', () => {
  assert.equal(isNewerVersion('latest', '1.2.1'), false)
  assert.equal(isNewerVersion('1.2.2', ''), false)
  assert.equal(isNewerVersion('', ''), false)
})

test('suffix setelah nomor patch diabaikan', () => {
  assert.equal(isNewerVersion('1.2.2-beta', '1.2.1'), true)
  assert.equal(compareVersions('1.2.1+3', '1.2.1'), 0)
})

test('update APK hanya ditawarkan untuk instalasi di luar Play Store', async () => {
  const { isDirectInstall } = await import('../src/lib/app-update.mjs')

  assert.equal(isDirectInstall('com.android.vending'), false)
  assert.equal(isDirectInstall('com.google.android.packageinstaller'), true)
  assert.equal(isDirectInstall('com.android.chrome'), true)
  assert.equal(isDirectInstall(null), true)
  assert.equal(isDirectInstall(undefined), true)
  assert.equal(isDirectInstall(''), true)
})
