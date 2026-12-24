import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

const [navbar, mobileNav, mitraPage, checkoutPage, orderPage] = await Promise.all([
  read('src/components/AppNavbar.tsx'),
  read('src/components/MobileAppNavigation.tsx'),
  read('src/pages/MitraPage.tsx'),
  read('src/pages/MitraCheckoutPage.tsx'),
  read('src/pages/MitraOrderPage.tsx'),
])

test('mitra page is discoverable in the public navbar', () => {
  assert.match(navbar, /to: '\/mitra', label: 'Mitra'/)
})

test('mobile APK bottom navigation includes a Mitra entry', () => {
  assert.match(mobileNav, /to="\/mitra"/)
  assert.match(mobileNav, /<span>Mitra<\/span>/)
})

test('mitra order page shows a payment countdown and expired state', () => {
  assert.match(orderPage, /usePaymentCountdown\(order\?\.expires_at, order\?\.created_at\)/)
  assert.match(orderPage, /isExpired/)
  assert.match(orderPage, /sisa \{countdown\.label\}/)
})

test('mitra pages render the mobile APK bottom navigation', () => {
  for (const source of [mitraPage, checkoutPage, orderPage]) {
    assert.match(source, /import \{ MobileAppNavigation \} from '\.\.\/components\/MobileAppNavigation'/)
    assert.match(source, /<MobileAppNavigation\s*\/>/)
  }
})
