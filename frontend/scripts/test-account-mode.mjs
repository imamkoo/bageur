import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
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
