import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import {
  decodeVoucherFromFrame,
  extractVoucherCode,
  loadQrScanScript,
  QR_SCAN_SCRIPT_FALLBACK_SRC,
  QR_SCAN_SCRIPT_ID,
  QR_SCAN_SCRIPT_SRC,
} from '../src/lib/qr-scan.mjs'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

function loadUmd(path) {
  const module = { exports: {} }
  new Function('module', 'exports', readFileSync(path, 'utf8'))(module, module.exports)
  return module.exports.default ?? module.exports
}

test('kode voucher hasil scan QR dinormalisasi ke alfabet voucher', () => {
  assert.equal(extractVoucherCode('AB2C3D'), 'AB2C3D')
  assert.equal(extractVoucherCode(' ab2c3d\n'), 'AB2C3D')
  assert.equal(extractVoucherCode('ILO01'), '')
  assert.equal(extractVoucherCode('https://bageur.followtheline.id/v/AB2C3D?x=1'), 'AB2C3D')
  assert.equal(extractVoucherCode('AB2C3DXYZ'), 'AB2C3D')
  assert.equal(extractVoucherCode(undefined), '')
})

const qrCacheDir = process.env.QR_SCAN_CACHE_DIR

test('QR yang dibuat qrcode-generator terbaca kembali oleh jsQR', { skip: !qrCacheDir && 'QR_SCAN_CACHE_DIR tidak diset' }, async () => {
  const cacheDir = qrCacheDir
  assert.ok(cacheDir)

  const qrcode = loadUmd(`${cacheDir}/qrcodegen.js`)
  const jsQR = loadUmd(`${cacheDir}/jsqr.js`)

  for (const code of ['AB2C3D', 'H7K9MP', 'WXYZ23']) {
    const qr = qrcode(0, 'M')
    qr.addData(code)
    qr.make()
    const count = qr.getModuleCount()
    const margin = 4
    const scale = 4
    const width = (count + margin * 2) * scale
    const pixels = new Uint8ClampedArray(width * width * 4).fill(255)

    for (let y = 0; y < count; y += 1) {
      for (let x = 0; x < count; x += 1) {
        if (!qr.isDark(y, x)) {
          continue
        }

        for (let dy = 0; dy < scale; dy += 1) {
          for (let dx = 0; dx < scale; dx += 1) {
            const index = (((y + margin) * scale + dy) * width + (x + margin) * scale + dx) * 4
            pixels[index] = 0
            pixels[index + 1] = 0
            pixels[index + 2] = 0
          }
        }
      }
    }

    const imageData = { data: pixels, width, height: width }
    assert.equal(decodeVoucherFromFrame(jsQR, imageData), code)
  }

  // Frame tanpa QR tidak menghasilkan kode.
  const blank = new Uint8ClampedArray(64 * 64 * 4).fill(255)
  assert.equal(decodeVoucherFromFrame(jsQR, { data: blank, width: 64, height: 64 }), '')
})

test('decode frame menolak QR yang bukan kode voucher lengkap', () => {
  const fakeJsQR = () => ({ data: 'ILO01' })
  const frame = { data: new Uint8ClampedArray(16), width: 2, height: 2 }

  assert.equal(decodeVoucherFromFrame(fakeJsQR, frame), '')
  assert.equal(decodeVoucherFromFrame(() => null, frame), '')
  assert.equal(decodeVoucherFromFrame(() => ({ data: 'ab2c3d' }), frame), 'AB2C3D')
})

test('skrip pemindai QR dimuat sekali dari salinan lokal dengan fallback CDN', async () => {
  const appended = []
  const listeners = {}
  const makeScript = () => ({
    id: '',
    src: '',
    removed: false,
    remove() {
      this.removed = true
    },
    addEventListener: (event, handler) => {
      listeners[event] = handler
    },
  })
  const fakeDoc = {
    getElementById: () => null,
    createElement: makeScript,
    body: {
      appendChild: (script) => {
        appended.push(script)
        queueMicrotask(() => listeners.load())
      },
    },
  }
  const fakeWindow = {}
  const first = loadQrScanScript(fakeWindow, fakeDoc)
  const second = loadQrScanScript(fakeWindow, fakeDoc)

  assert.equal(first, second)
  assert.equal(appended.length, 1)
  assert.equal(appended[0].id, QR_SCAN_SCRIPT_ID)
  assert.equal(appended[0].src, QR_SCAN_SCRIPT_SRC)
  assert.match(QR_SCAN_SCRIPT_SRC, /^\/vendor\//)
  await assert.rejects(first, /Pemindai QR belum siap/)
})

test('skrip pemindai QR jatuh ke CDN bila salinan lokal gagal dimuat', async () => {
  const appended = []
  const fakeWindow = {}
  const fakeDoc = {
    getElementById: () => null,
    createElement: () => {
      const listeners = {}
      return {
        id: '',
        src: '',
        remove() {},
        addEventListener: (event, handler) => {
          listeners[event] = handler
        },
        _listeners: listeners,
      }
    },
    body: {
      appendChild: (script) => {
        appended.push(script)
        queueMicrotask(() => {
          if (script.src === QR_SCAN_SCRIPT_SRC) {
            script._listeners.error()
          } else {
            fakeWindow.jsQR = () => null
            script._listeners.load()
          }
        })
      },
    },
  }

  await loadQrScanScript(fakeWindow, fakeDoc)

  assert.equal(appended.length, 2)
  assert.equal(appended[0].src, QR_SCAN_SCRIPT_SRC)
  assert.equal(appended[1].src, QR_SCAN_SCRIPT_FALLBACK_SRC)
})

test('/mitra menyediakan tombol scan QR untuk mengisi kode voucher', async () => {
  const [page, daftarPage, scanner, manifest, headers, htaccess, vercel, localJsQr] = await Promise.all([
    read('src/pages/MitraPage.tsx'),
    read('src/pages/MitraDaftarPage.tsx'),
    read('src/components/VoucherScannerModal.tsx'),
    read('android/app/src/main/AndroidManifest.xml'),
    read('../backend/app/Http/Middleware/SecurityHeaders.php'),
    read('deploy/cpanel/spa.htaccess'),
    read('vercel.json'),
    readFile(new URL('public/vendor/jsqr.js', root), 'utf8'),
  ])

  // Skrip QR tersedia lokal di APK (tidak hanya bergantung CDN).
  assert.match(localJsQr, /webpackUniversalModuleDefinition/)
  assert.match(scanner, /app-safe-top/)
  assert.match(scanner, /CENTER_CROP_SIZE/)

  // Tombol "Tambah peserta" dan "Scan voucher" sebari di halaman utama.
  assert.match(page, /grid-cols-2 gap-3/)
  assert.match(page, /Tambah peserta/)
  assert.match(page, /Scan voucher/)
  assert.match(page, /<ScanQrIcon/)
  assert.match(page, /<VoucherScannerModal/)
  assert.match(daftarPage, /<ScanQrIcon/)
  assert.match(daftarPage, /openScanner\('new'\)/)
  assert.match(daftarPage, /openScanner\(row\.id\)/)
  assert.match(daftarPage, /<VoucherScannerModal/)
  assert.match(daftarPage, /updateRow\(target, 'voucher_code', code\)/)

  // Scan beruntun mengisi baris kosong terakhir atau menambah baris.
  assert.match(daftarPage, /Scan voucher/)
  assert.match(daftarPage, /Tambah peserta/)
  assert.match(daftarPage, /grid w-full grid-cols-2 gap-2/)
  assert.match(daftarPage, /continuous=\{scanTarget === 'new'\}/)
  assert.match(daftarPage, /isDuplicate=/)
  assert.match(scanner, /continuous/)
  assert.match(scanner, /isDuplicate/)
  assert.match(scanner, /SAME_CODE_COOLDOWN_MS/)

  // Scanner memakai kamera belakang + jsQR dan membersihkan kamera saat ditutup.
  assert.match(scanner, /getUserMedia/)
  assert.match(scanner, /facingMode: \{ ideal: 'environment' \}/)
  assert.match(scanner, /decodeVoucherFromFrame/)
  assert.match(scanner, /track\.stop\(\)/)
  assert.match(scanner, /Izin kamera ditolak/)

  // Izin kamera Android dan Permissions-Policy mengizinkan origin sendiri.
  assert.match(manifest, /android\.permission\.CAMERA/)
  assert.match(headers, /Permissions-Policy', 'camera=\(self\)/)
  assert.match(htaccess, /Permissions-Policy "camera=\(self\)/)
  assert.match(vercel, /"Permissions-Policy", "value": "camera=\(self\)/)
})
