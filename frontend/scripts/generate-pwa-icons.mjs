// Generator ikon PWA, favicon, apple-touch-icon, dan logo UI dari badge BAGEUR.
// Jalankan: `node scripts/generate-pwa-icons.mjs` (sekali jalan; commit hasilnya).
//
// Catatan: badge memuat wordmark BAGEUR sebagai teks SVG. Hasil render PNG
// di-commit, jadi CI tidak perlu menjalankan generator ini; jalankan ulang di
// mesin yang punya font sans-serif tebal (Helvetica/Arial) bila badge berubah.
import sharp from 'sharp'
import { mkdir, writeFile } from 'node:fs/promises'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const projectRoot = resolve(__dirname, '..')
const badgeSource = resolve(__dirname, 'assets/bageur-badge.svg')
const sealSource = resolve(__dirname, 'assets/bageur-seal.svg')
const iconsDir = resolve(projectRoot, 'public/icons')
const publicDir = resolve(projectRoot, 'public')
const logosDir = resolve(publicDir, 'assets/images/logos')

// Krem BAGEUR: latar ikon menyatu dengan badge, bukan putih dingin.
const background = '#FFF8EF'
const pngOptions = { compressionLevel: 9, palette: true, quality: 92, effort: 10 }

async function badge(size, ratio, { opaque = true, mark = 'badge' } = {}) {
  const source = mark === 'seal' ? sealSource : badgeSource
  const inner = Math.round(size * ratio)
  const rendered = await sharp(source, { density: 300 })
    .resize(inner, inner, { fit: 'contain' })
    .png()
    .toBuffer()

  const base = sharp({
    create: {
      width: size,
      height: size,
      channels: opaque ? 3 : 4,
      background: opaque ? background : { r: 0, g: 0, b: 0, alpha: 0 },
    },
  })

  return base
    .composite([{ input: rendered, gravity: 'center' }])
    .png(pngOptions)
    .toBuffer()
}

async function writeIcon(size, ratio, outputPath, options) {
  await mkdir(dirname(outputPath), { recursive: true })
  await writeFile(outputPath, await badge(size, ratio, options))
  console.log('wrote', outputPath)
}

async function main() {
  await mkdir(iconsDir, { recursive: true })

  // Ikon "any": badge diberi napas 6% agar ring tidak menempel tepi.
  await writeIcon(192, 0.94, resolve(iconsDir, 'icon-192.png'))
  await writeIcon(512, 0.94, resolve(iconsDir, 'icon-512.png'))
  await writeIcon(1024, 0.94, resolve(iconsDir, 'icon-1024.png'))

  // Maskable: aman di dalam safe zone 80% (badge 76%).
  await writeIcon(512, 0.76, resolve(iconsDir, 'maskable-512.png'))

  // iOS tidak mendukung transparansi pada apple-touch-icon.
  await writeIcon(180, 0.9, resolve(publicDir, 'apple-touch-icon.png'))

  // Favicon tab: seal (tanpa wordmark) dengan latar transparan agar bentuk
  // lingkarannya terlihat, bukan kotak krem.
  await writeIcon(32, 1, resolve(publicDir, 'favicon-32.png'), { opaque: false, mark: 'seal' })
  await writeIcon(192, 1, resolve(publicDir, 'favicon-192.png'), { opaque: false, mark: 'seal' })

  // Logo yang dipakai di UI (navbar/hero/kartu). Transparan agar bisa
  // ditempel di latar krem maupun gelap; pemakaian membungkusnya rounded-full.
  await writeIcon(1024, 1, resolve(logosDir, 'logo-bageur.png'), { opaque: false })

  console.log('done')
}

main().catch((err) => {
  console.error(err)
  process.exit(1)
})
