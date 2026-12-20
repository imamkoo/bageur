import { readFile, readdir, unlink } from 'node:fs/promises'
import { join } from 'node:path'
import sharp from 'sharp'

// Menghasilkan aset brand Android dari badge BAGEUR:
//   - launcher legacy (square + round) dan foreground adaptive icon
//   - splash icon (Android 12+) dan splash.png per densitas (Android ≤11)
//
// Badge adalah satu lingkaran krem ber-ring amber, jadi latar splash/ikon
// memakai krem yang sama (#FFF8EF) agar tidak ada kartu putih dingin.

const root = new URL('../', import.meta.url)
const resourceRoot = new URL('android/app/src/main/res/', root)
const badgePath = new URL('scripts/assets/bageur-badge.svg', root)
const badgeSvg = await readFile(badgePath)

const CREAM = { r: 255, g: 248, b: 239, alpha: 1 }
const TRANSPARENT = { r: 0, g: 0, b: 0, alpha: 0 }

async function badge(size, ratio, { opaque = false } = {}) {
  const inner = Math.round(size * ratio)
  const rendered = await sharp(badgeSvg).resize(inner, inner, { fit: 'contain' }).png().toBuffer()

  return sharp({
    create: {
      width: size,
      height: size,
      channels: opaque ? 3 : 4,
      background: opaque ? CREAM : TRANSPARENT,
    },
  })
    .composite([{ input: rendered, gravity: 'centre' }])
    .png()
    .toBuffer()
}

const launcherSizes = {
  'mipmap-mdpi': 48,
  'mipmap-hdpi': 72,
  'mipmap-xhdpi': 96,
  'mipmap-xxhdpi': 144,
  'mipmap-xxxhdpi': 192,
}

for (const [folder, size] of Object.entries(launcherSizes)) {
  const directory = join(resourceRoot.pathname, folder)

  // Ikon legacy: badge di atas krem, sudut membulat mengikuti launcher.
  await sharp(await badge(size, 0.9, { opaque: true }))
    .toFile(join(directory, 'ic_launcher.png'))

  // Ikon bulat: badge hampir penuh, sudut transparan (mask launcher = bulat).
  await sharp(await badge(size, 0.96))
    .toFile(join(directory, 'ic_launcher_round.png'))

  // Adaptive foreground: kanvas 108dp, badge 60% agar aman di safe zone 66dp.
  await sharp(await badge(Math.round(size * 2.25), 0.6))
    .toFile(join(directory, 'ic_launcher_foreground.png'))
}

// System splash Android 12+: badge 184px di dalam kanvas transparan 288px.
await sharp(await badge(184, 1))
  .extend({ top: 52, bottom: 52, left: 52, right: 52 })
  .png()
  .toFile(join(resourceRoot.pathname, 'drawable', 'splash_icon.png'))

try {
  await unlink(join(resourceRoot.pathname, 'drawable-v24', 'splash.png'))
} catch {}

const folders = (await readdir(resourceRoot)).filter(
  (name) => name.startsWith('drawable') && name !== 'drawable-v24' && name !== 'drawable-nodpi',
)

for (const folder of folders) {
  const directory = join(resourceRoot.pathname, folder)
  let width = 480
  let height = 800

  try {
    const metadata = await sharp(join(directory, 'splash.png')).metadata()
    width = metadata.width ?? width
    height = metadata.height ?? height
  } catch {}

  // Badge ~38% dari sisi terkecil kanvas, dibatasi agar rapi di semua densitas.
  const sealSize = Math.max(144, Math.min(Math.round(Math.min(width, height) * 0.38), 520))
  const seal = await badge(sealSize, 1)

  await sharp({
    create: {
      width,
      height,
      channels: 4,
      background: CREAM,
    },
  })
    .composite([{ input: seal, gravity: 'centre' }])
    .png()
    .toFile(join(directory, 'splash.png'))
}

// Lockup lama (segel + BAGEUR + tagline) tidak lagi dipakai sebagai splash
// native karena Android 12+ tidak bisa menampilkannya; hapus asset brand yang
// tak terpakai agar tidak tertinggal.
try {
  await unlink(join(resourceRoot.pathname, 'drawable-nodpi', 'splash_branding.png'))
} catch {}
