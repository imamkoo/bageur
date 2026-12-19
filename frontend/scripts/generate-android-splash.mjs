import { readFile, readdir, unlink } from 'node:fs/promises'
import { join } from 'node:path'
import sharp from 'sharp'

// Menghasilkan aset splash Android yang KONSISTEN di semua versi OS:
//   - Android 12+ memakai "system splash screen": hanya ikon (segel) di
//     tengah dengan latar krem (windowSplashScreenAnimatedIcon).
//   - Android 11 ke bawah memakai android:windowBackground: agar tampilannya
//     sama, splash.png di-generate sebagai krem + segel di tengah (BUKAN
//     lockup bertulisan) sehingga semua perangkat terlihat seragam.
//
// Splash icon (splash_icon.png) dan launcher icon diusahakan pakai segel
// yang sama supaya UI konsisten.

const root = new URL('../', import.meta.url)
const resourceRoot = new URL('android/app/src/main/res/', root)
const logoPath = new URL('public/assets/images/logos/logo-gemma449.png', root)
const logo = await sharp(await readFile(logoPath)).resize(176, 176, { fit: 'contain' }).png().toBuffer()

// Segel untuk system splash: logo 176px di dalam kanvas transparan 288px.
const splashIconLogo = await sharp(await readFile(logoPath))
  .resize(184, 184, { fit: 'contain' })
  .png()
  .toBuffer()

await sharp({
  create: {
    width: 288,
    height: 288,
    channels: 4,
    background: { r: 0, g: 0, b: 0, alpha: 0 },
  },
})
  .composite([{ input: splashIconLogo, left: 52, top: 52 }])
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

  // Segel diambil dari logo agar sama persis dengan ikon di Android 12+.
  // Ukuran = ~38% dari sisi terkecil kanvas (dibatasi agar rapi di semua
  // ukuran/densitas), diletakkan di tengah.
  const sealSize = Math.max(144, Math.min(Math.round(Math.min(width, height) * 0.38), 520))
  const seal = await sharp(logo).resize(sealSize, sealSize, { fit: 'contain' }).png().toBuffer()

  await sharp({
    create: {
      width,
      height,
      channels: 4,
      background: { r: 248, g: 250, b: 252, alpha: 1 },
    },
  })
    .composite([{ input: seal, gravity: 'centre' }])
    .png()
    .toFile(join(directory, 'splash.png'))
}

// Lockup lama (segel + GEMMA449 + tagline) tidak lagi dipakai sebagai splash
// native karena Android 12+ tidak bisa menampilkannya; hapus asset brand yang
// tak terpakai agar tidak tertinggal.
try {
  await unlink(join(resourceRoot.pathname, 'drawable-nodpi', 'splash_branding.png'))
} catch {}
