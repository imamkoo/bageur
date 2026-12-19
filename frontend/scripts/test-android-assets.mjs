import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { join } from 'node:path'
import test from 'node:test'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root))
const pngSize = (buffer) => ({
  width: buffer.readUInt32BE(16),
  height: buffer.readUInt32BE(20),
})

const apiEnv = await read('.env.production')
const capacitorConfig = await read('capacitor.config.ts')
const manifest = await read('android/app/src/main/AndroidManifest.xml')
const iconXml = await read('android/app/src/main/res/mipmap-anydpi-v26/ic_launcher.xml')

const launcherSizes = {
  'mipmap-mdpi': 48,
  'mipmap-hdpi': 72,
  'mipmap-xhdpi': 96,
  'mipmap-xxhdpi': 144,
  'mipmap-xxxhdpi': 192,
}

const portraitSplash = {
  'drawable-port-mdpi': { width: 320, height: 480 },
  'drawable-port-hdpi': { width: 480, height: 800 },
  'drawable-port-xhdpi': { width: 720, height: 1280 },
  'drawable-port-xxhdpi': { width: 960, height: 1600 },
  'drawable-port-xxxhdpi': { width: 1280, height: 1920 },
}

test('production API points to the GEMMA449 API and Capacitor HTTP is enabled', () => {
  assert.match(apiEnv.toString(), /^VITE_API_URL=https:\/\/gemma449\.followtheline\.id\/api$/m)
  assert.match(capacitorConfig.toString(), /CapacitorHttp:\s*\{\s*enabled:\s*true/s)
})

test('Android launcher uses adaptive icons and has brand PNGs at each density', async () => {
  assert.match(manifest.toString(), /android:icon="@mipmap\/ic_launcher"/)
  assert.match(manifest.toString(), /android:roundIcon="@mipmap\/ic_launcher_round"/)
  assert.match(iconXml.toString(), /@mipmap\/ic_launcher_foreground/)
  assert.match(iconXml.toString(), /@color\/ic_launcher_background/)

  for (const [density, size] of Object.entries(launcherSizes)) {
    const icon = await read(join('android/app/src/main/res', density, 'ic_launcher.png'))
    const roundIcon = await read(join('android/app/src/main/res', density, 'ic_launcher_round.png'))
    const foreground = await read(join('android/app/src/main/res', density, 'ic_launcher_foreground.png'))

    assert.deepEqual(pngSize(icon), { width: size, height: size }, `${density} launcher icon`)
    assert.deepEqual(pngSize(roundIcon), { width: size, height: size }, `${density} round icon`)
    assert.deepEqual(pngSize(foreground), { width: size * 2.25, height: size * 2.25 }, `${density} adaptive foreground`)
  }
})

test('splash screen tampil konsisten di semua versi Android (ikon segel, tanpa lockup terpisah)', async () => {
  const styles = await read('android/app/src/main/res/values/styles.xml')

  // Tema launch memakai ikon segel + latar krem (dipakai Android ≤11 maupun 12+).
  assert.match(styles.toString(), /windowSplashScreenAnimatedIcon">@drawable\/splash_icon/)
  assert.match(styles.toString(), /windowSplashScreenBackground">@color\/splash_background/)
  // Latar kartu ikon dibuat krem agar menyatu (tanpa kartu putih berbasis OEM).
  assert.match(styles.toString(), /windowSplashScreenIconBackgroundColor">@color\/splash_background/)

  // Tidak ada lagi override per-API yang memuat branding image terpisah.
  await assert.rejects(
    read('android/app/src/main/res/values-v31/styles.xml'),
    /ENOENT/,
    'values-v31/styles.xml tidak seharusnya ada (konsisten via values/styles.xml saja)',
  )
  await assert.rejects(
    read('android/app/src/main/res/drawable-nodpi/splash_branding.png'),
    /ENOENT/,
    'splash_branding.png dihapus (Android 13+ mengabaikannya; bikin tampilan beda)',
  )

  // Semua densitas punya splash.png portrait dengan ukuran benar.
  for (const [folder, size] of Object.entries(portraitSplash)) {
    const png = await read(join('android/app/src/main/res', folder, 'splash.png'))
    assert.deepEqual(pngSize(png), size, `${folder} splash`)
  }

  // Ikon splash (segel 184px dalam kanvas 288px) dipakai Android 12+.
  assert.deepEqual(pngSize(await read('android/app/src/main/res/drawable/splash_icon.png')), {
    width: 288,
    height: 288,
  })
})
