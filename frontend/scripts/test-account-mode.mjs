import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import * as accountMode from '../src/lib/accountMode.mjs'
import {
  ACCOUNT_MODES,
  accountModeDescription,
  accountModeFromPath,
  accountModeLabel,
  accountModeTarget,
} from '../src/lib/accountMode.mjs'

test('account mode follows the /mitra route prefix', () => {
  assert.equal(accountModeFromPath('/mitra'), 'mitra')
  assert.equal(accountModeFromPath('/mitra/akun'), 'mitra')
  assert.equal(accountModeFromPath('/mitra/checkout'), 'mitra')
  assert.equal(accountModeFromPath('/mitra-lain'), 'peserta')
  assert.equal(accountModeFromPath('/akun'), 'peserta')
  assert.equal(accountModeFromPath('/'), 'peserta')
  assert.equal(accountModeFromPath(undefined), 'peserta')
})

test('each account mode has a target, label, and description', () => {
  assert.deepEqual(ACCOUNT_MODES, ['peserta', 'mitra'])
  assert.equal(accountModeTarget('peserta'), '/akun')
  assert.equal(accountModeTarget('mitra'), '/mitra')
  assert.equal(accountModeLabel('peserta'), 'Mode Peserta')
  assert.equal(accountModeLabel('mitra'), 'Mode Mitra')
  assert.match(accountModeDescription('peserta'), /peserta/i)
  assert.match(accountModeDescription('mitra'), /Mitra/)
})

test('mode switch exposes both modes accessibly in dark and light variants', async () => {
  const [source, accountPage] = await Promise.all([
    readFile(new URL('../src/components/AccountModeSwitch.tsx', import.meta.url), 'utf8'),
    readFile(new URL('../src/pages/ParticipantAccountPage.tsx', import.meta.url), 'utf8'),
  ])

  assert.match(source, /role="group"/)
  assert.match(source, /aria-label="Mode akun"/)
  assert.match(source, /aria-pressed=\{selected\}/)
  assert.match(source, /short: 'Peserta'/)
  assert.match(source, /short: 'Mitra'/)
  assert.match(source, /saveAudience\(item\.value\)/)
  assert.match(source, /navigate\(accountModeTarget\(item\.value\)\)/)
  assert.match(source, /variant === 'dark'/)
  // Di desktop, navbar sudah punya switcher; banner /akun hanya menampilkannya di layar sempit.
  assert.match(accountPage, /AccountModeSwitch variant="light" className="ml-auto lg:hidden"/)
})

test('account mode index orders modes for the sliding thumb', () => {
  assert.equal(typeof accountMode.accountModeIndex, 'function')
  assert.equal(accountMode.accountModeIndex('peserta'), 0)
  assert.equal(accountMode.accountModeIndex('mitra'), 1)
  assert.equal(accountMode.accountModeIndex('lainnya'), 0)
})

test('mode switch renders an equal-width sliding thumb with keyboard and reduced-motion support', async () => {
  const source = await readFile(
    new URL('../src/components/AccountModeSwitch.tsx', import.meta.url),
    'utf8',
  )

  assert.match(source, /grid-cols-2/, 'dua segmen harus sama lebar')
  assert.match(source, /aria-hidden="true"/, 'thumb hiasan harus tersembunyi dari pembaca layar')
  assert.match(source, /translateX\(/, 'thumb harus meluncur, bukan berganti warna')
  assert.match(source, /motion-reduce:transition-none/, 'luncuran harus mati saat reduced motion')
  assert.match(source, /ArrowRight/, 'panah kanan memindah segmen')
  assert.match(source, /ArrowLeft/, 'panah kiri memindah segmen')
})
