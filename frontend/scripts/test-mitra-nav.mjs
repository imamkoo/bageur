import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import { accountModeFromPath, accountModeTarget } from '../src/lib/accountMode.mjs'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

const [navbar, mobileNav, mitraPage, daftarPage, akunPage, checkoutPage, orderPage, shell, homePage] = await Promise.all([
  read('src/components/AppNavbar.tsx'),
  read('src/components/MobileAppNavigation.tsx'),
  read('src/pages/MitraPage.tsx'),
  read('src/pages/MitraDaftarPage.tsx'),
  read('src/pages/MitraAkunPage.tsx'),
  read('src/pages/MitraCheckoutPage.tsx'),
  read('src/pages/MitraOrderPage.tsx'),
  read('src/components/MitraShell.tsx'),
  read('src/pages/HomePage.tsx'),
])

test('mitra page is discoverable from the navbar mode switch', () => {
  assert.match(navbar, /AccountModeSwitch/)
  assert.equal(accountModeTarget('mitra'), '/mitra')
  assert.equal(accountModeTarget('peserta'), '/akun')
  assert.equal(accountModeFromPath('/mitra/akun'), 'mitra')
  assert.equal(accountModeFromPath('/akun'), 'peserta')
})

test('mode switch is not duplicated in navbar and page banner', () => {
  // Banner hanya menampilkan switcher di layar sempit; desktop memakai navbar.
  assert.match(shell, /AccountModeSwitch variant="light" className="ml-auto lg:hidden"/)
  // Menu hamburger tidak mengulang switcher di halaman yang sudah punya banner.
  assert.match(navbar, /hasPageModeSwitch/)
  assert.match(navbar, /\{!hasPageModeSwitch && \(/)
})

test('checkout hides the login link when a mitra session is active', () => {
  assert.match(checkoutPage, /\{!isAuthenticatedMitra && \(/)
  assert.match(checkoutPage, /Sudah punya akun\? Masuk/)
})

test('mitra is not a tab in the peserta bottom navigation', () => {
  assert.doesNotMatch(mobileNav, /to="\/mitra"/)
  assert.doesNotMatch(mobileNav, /<span>Mitra<\/span>/)
  assert.match(mobileNav, /grid-cols-4/)
})

test('home page offers a Mode Mitra entry for mobile', () => {
  assert.match(homePage, /Mode Mitra/)
  assert.match(homePage, /saveAudience\('mitra'\)/)
  assert.match(homePage, /navigate\('\/mitra'\)/)
})

test('mitra page on web offers Akun and Keluar without the app bottom nav', () => {
  assert.match(mitraPage, /to="\/mitra\/akun"/)
  assert.match(mitraPage, />\s*Keluar\s*</)
  assert.match(mitraPage, /handleLogout/)
  assert.match(mitraPage, /logout\(\)/)
})

test('mitra order page shows a payment countdown and expired state', () => {
  assert.match(orderPage, /usePaymentCountdown\(order\?\.expires_at, order\?\.created_at\)/)
  assert.match(orderPage, /isExpired/)
  assert.match(orderPage, /sisa \{countdown\.label\}/)
})

test('mitra shell pages do not render the peserta mobile navigation', () => {
  for (const source of [mitraPage, daftarPage, akunPage, checkoutPage, orderPage]) {
    assert.doesNotMatch(source, /MobileAppNavigation/)
  }
  assert.match(shell, /MitraBottomNav/)
  assert.doesNotMatch(shell, /MobileAppNavigation/)
})
