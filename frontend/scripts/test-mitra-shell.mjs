import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import { MITRA_TABS, isMitraRoute, mitraActiveTab, shouldResumeMitra } from '../src/lib/mitraShell.mjs'

test('mitra tabs are Beranda, Daftar, Peserta, Beli, Akun with exact routes', () => {
  assert.deepEqual(
    MITRA_TABS.map((tab) => tab.to),
    ['/mitra', '/mitra/daftar', '/mitra/peserta', '/mitra/checkout', '/mitra/akun'],
  )
  assert.deepEqual(
    MITRA_TABS.map((tab) => tab.label),
    ['Beranda', 'Daftar', 'Peserta saya', 'Beli', 'Akun'],
  )
})

test('active tab resolves nested mitra paths', () => {
  assert.equal(mitraActiveTab('/mitra'), '/mitra')
  assert.equal(mitraActiveTab('/mitra/daftar'), '/mitra/daftar')
  assert.equal(mitraActiveTab('/mitra/peserta'), '/mitra/peserta')
  assert.equal(mitraActiveTab('/mitra/checkout'), '/mitra/checkout')
  assert.equal(mitraActiveTab('/mitra/pesanan/ABC123'), '/mitra/checkout')
  assert.equal(mitraActiveTab('/mitra/akun'), '/mitra/akun')
  assert.equal(mitraActiveTab('/booking'), null)
})

test('isMitraRoute only matches /mitra and its children', () => {
  assert.equal(isMitraRoute('/mitra'), true)
  assert.equal(isMitraRoute('/mitra/akun'), true)
  assert.equal(isMitraRoute('/mitra-lain'), false)
  assert.equal(isMitraRoute('/'), false)
})

test('shouldResumeMitra only resumes from app root', () => {
  assert.equal(shouldResumeMitra({ audience: 'mitra', isApp: true, pathname: '/', search: '' }), true)
  assert.equal(shouldResumeMitra({ audience: 'mitra', isApp: false, pathname: '/', search: '' }), false)
  assert.equal(shouldResumeMitra({ audience: 'mitra', isApp: true, pathname: '/', search: '?x=1' }), false)
  assert.equal(shouldResumeMitra({ audience: 'mitra', isApp: true, pathname: '/mitra/akun', search: '' }), false)
  assert.equal(shouldResumeMitra({ audience: 'peserta', isApp: true, pathname: '/', search: '' }), false)
})

test('mitra shell uses a distinct dark header and gold-accented nav', async () => {
  const [shell, nav] = await Promise.all([
    readFile(new URL('../src/components/MitraShell.tsx', import.meta.url), 'utf8'),
    readFile(new URL('../src/components/MitraBottomNav.tsx', import.meta.url), 'utf8'),
  ])
  assert.match(shell, /bg-ink/)
  assert.match(shell, /accountModeLabel\('mitra'\)/)
  assert.match(shell, /<Outlet/)
  assert.match(nav, /aria-label="Navigasi Mitra"/)
  assert.match(nav, /MITRA_TABS/)
  assert.match(nav, /aria-current/)
  assert.match(nav, /text-gold/)
})

test('dark mitra shell is limited to compact viewports; wide screens keep the navbar', async () => {
  const shell = await readFile(new URL('../src/components/MitraShell.tsx', import.meta.url), 'utf8')

  assert.match(shell, /max-width: 1023px/, 'shell gelap hanya untuk layar sempit')
  assert.match(shell, /isApp && isCompact/, 'desktop PWA standalone tetap memakai AppNavbar')
})

test('logout returns to the role picker instead of staying in the shell', async () => {
  const akun = await readFile(new URL('../src/pages/MitraAkunPage.tsx', import.meta.url), 'utf8')

  assert.match(akun, /window\.location\.assign\('\/'\)/, 'logout me-reset app ke pemilih peran')
})
