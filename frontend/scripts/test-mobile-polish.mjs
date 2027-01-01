import assert from 'node:assert/strict'
import { readFile, readdir } from 'node:fs/promises'
import { join } from 'node:path'
import test from 'node:test'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

const [appNavbar, homeAside, homeHero, homePage, districtPage, styles] = await Promise.all([
  read('src/components/AppNavbar.tsx'),
  read('src/components/HomeAside.tsx'),
  read('src/components/HomeHero.tsx'),
  read('src/pages/HomePage.tsx'),
  read('src/pages/DistrictDetailsPage.tsx'),
  read('android/app/src/main/res/values/styles.xml'),
])

test('overlay dan snap Midtrans patuh safe-area APK', async () => {
  const [styles, scanner, printModal, nav] = await Promise.all([
    read('src/index.css'),
    read('src/components/VoucherScannerModal.tsx'),
    read('src/components/VoucherPrintModal.tsx'),
    read('src/components/MobileAppNavigation.tsx'),
  ])

  assert.match(styles, /#snap-midtrans\s*\{[^}]*top:\s*var\(--app-safe-top\)/)
  assert.match(styles, /#snap-midtrans\s*\{[^}]*height:\s*calc\(100% - var\(--app-safe-top\) - var\(--app-safe-bottom\)\)/)
  assert.match(scanner, /pt-\[calc\(var\(--app-safe-top\)\+1rem\)\]/)
  assert.match(printModal, /pt-\[calc\(var\(--app-safe-top\)\+1rem\)\]/)
  assert.match(nav, /padding|pb-\[calc|pt-\[calc/)
})

test('cetak voucher memuat 20 voucher per lembar A4 dengan QR tetap terbaca', async () => {
  const printModal = await read('src/components/VoucherPrintModal.tsx')

  assert.match(printModal, /VOUCHERS_PER_A4 = 20/)
  // A4 landscape: 5 kolom x 4 baris = 20 voucher, muat utuh 1 lembar.
  assert.match(printModal, /size: A4 landscape/)
  assert.match(printModal, /grid-template-columns: repeat\(5, 1fr\)/)
  assert.match(printModal, /grid-template-rows: repeat\(4, 1fr\)/)
  assert.match(printModal, /height: 193mm !important/)
  assert.match(printModal, /\.vp-qr \{ width: 22mm !important; height: 22mm !important; \}/)
  assert.match(printModal, /break-after: page/)
  // Wrapper dialog yang fixed/scroll tidak boleh mengklip sheet ke-2 dst saat print.
  assert.match(printModal, /\.vp-dialog \{[^}]*position: static !important/)
  assert.match(printModal, /\.vp-dialog \{[^}]*overflow: visible !important/)
  // Klik area gelap di luar lembar menutup popup.
  assert.match(printModal, /onClick=\{onClose\}/)
  assert.match(printModal, /vp-no-print absolute inset-0/)
})

test('requested campaign copy appears on home', () => {
  assert.match(homeAside, /Satu Jejak Huruf Al&nbsp;Quran, Satu Doa\./)
  assert.match(homeHero, /Satu Anak · Satu Halaman/)
})

test('native home and district pages render a four-action mobile navigation', () => {
  const nav = read('src/components/MobileAppNavigation.tsx')
  return nav.then((source) => {
    assert.match(homePage, /<MobileAppNavigation\s*\/>/)
    assert.match(districtPage, /<MobileAppNavigation\s*\/>/)
    assert.match(source, /Capacitor\.isNativePlatform\(\)/)
    assert.match(source, /Beranda/)
    assert.match(source, /Cek Kode/)
    assert.match(source, /Akun/)
    assert.match(source, /Bantuan/)
    assert.doesNotMatch(source, /Kecamatan/)
    assert.match(source, /role="dialog"/)
    assert.match(source, /\/booking\/details\?code=/)
    assert.match(source, /aria-haspopup="dialog"/)
    assert.match(source, /aria-expanded=\{isLookupOpen\}/)
    assert.match(source, /onClick=\{handleBackdropClick\}/)
    assert.match(source, /querySelectorAll<HTMLElement>/)
    assert.match(source, /document\.body\.style\.overflow = 'hidden'/)
    assert.match(source, /history\.pushState\(\{ modal: 'code-lookup' \}/)
    assert.match(source, /window\.addEventListener\('popstate', handlePopState\)/)
    assert.match(source, /window\.history\.back\(\)/)
    assert.match(source, /navigate\(.*\{ replace: true \}\)/)
    assert.doesNotMatch(source, /Capacitor\.Plugins/)
    assert.match(source, /document\.body\.style\.overflow = previousOverflow/)
    assert.match(appNavbar, /Capacitor\.isNativePlatform\(\)/)
    assert.equal((districtPage.match(/pb-28 lg:pb-8/g) ?? []).length, 3)
  })
})

test('navbar mobile browser memakai menu hamburger', () => {
  assert.match(appNavbar, /aria-controls="mobile-nav-menu"/)
  assert.match(appNavbar, /aria-expanded=\{isMenuOpen\}/)
  assert.match(appNavbar, /aria-label=\{isMenuOpen \? 'Tutup menu' : 'Buka menu'\}/)
  assert.match(appNavbar, /id="mobile-nav-menu"/)
  assert.match(appNavbar, /lg:hidden/)
  assert.match(appNavbar, /onClick=\{\(\) => setIsMenuOpen\(false\)\}/)
  assert.match(appNavbar, /navLinks\.map/)
})

test('native splash uses one consistent design across API levels (segel, tanpa lockup terpisah)', async () => {
  assert.match(styles, /windowSplashScreenBackground.*@color\/splash_background/)
  assert.match(styles, /windowSplashScreenAnimatedIcon.*@drawable\/splash_icon/)
  assert.match(styles, /postSplashScreenTheme/)
  assert.match(styles, /android:windowBackground.*@drawable\/splash/)
  // Latar kartu ikon dibuat krem agar menyatu (tanpa kartu putih berbasis OEM).
  assert.match(styles, /windowSplashScreenIconBackgroundColor.*@color\/splash_background/)

  const resourceRoot = new URL('android/app/src/main/res/', root)
  const folders = await readdir(resourceRoot)
  const splashFolders = folders.filter((folder) => folder.startsWith('drawable') && folder !== 'drawable-v24' && folder !== 'drawable-nodpi')
  assert.ok(splashFolders.length >= 10)

  for (const folder of splashFolders) {
    const image = await readFile(join(resourceRoot.pathname, folder, 'splash.png'))
    assert.equal(image.toString('hex', 1, 4), '504e47', `${folder} splash is a PNG`)
    assert.ok(image.length > 4000, `${folder} splash contains the centered seal`)
    const metadata = await (await import('sharp')).default(image).metadata()
    assert.ok(metadata.width >= 320 && metadata.height >= 320, `${folder} splash dimensions are valid`)
  }

  // Tidak ada branding image terpisah: setelah dihapus, Android ≤11 dan 12+
  // sama-sama hanya menampilkan segel (konsisten antar perangkat/versi).
  await assert.rejects(
    readFile(join(resourceRoot.pathname, 'drawable-nodpi', 'splash_branding.png')),
    /ENOENT/,
    'splash_branding.png dihapus (Android 13+ mengabaikannya; bikin tampilan beda)',
  )
  await assert.rejects(
    readFile(join(resourceRoot.pathname, 'values-v31', 'styles.xml')),
    /ENOENT/,
    'values-v31/styles.xml tidak perlu ada (konsisten via values/styles.xml saja)',
  )

  const iconData = await readFile(join(resourceRoot.pathname, 'drawable', 'splash_icon.png'))
  const iconMeta = await (await import('sharp')).default(iconData).metadata()
  assert.equal(iconMeta.width, 288)
  assert.equal(iconMeta.height, 288)
})
