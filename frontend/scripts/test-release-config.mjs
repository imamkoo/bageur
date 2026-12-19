import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

const gradle = await read('android/app/build.gradle')
const gitignore = await read('android/.gitignore')
const workflow = await read('../.github/workflows/android-release.yml')

test('setup Android SDK tidak meminta paket tools yang sudah tidak tersedia', () => {
  assert.match(
    workflow,
    /uses: android-actions\/setup-android@v\d+\s+with:\s+packages: platform-tools(?:\s|$)/,
    'input packages harus membatasi instalasi ke platform-tools',
  )
  assert.doesNotMatch(
    workflow,
    /packages:\s*tools\b/,
    'sdkmanager tidak lagi menyediakan paket tools',
  )
})

test('release build membaca keystore dari env CI atau keystore.properties', () => {
  for (const key of [
    'ANDROID_KEYSTORE_PATH',
    'ANDROID_KEYSTORE_PASSWORD',
    'ANDROID_KEY_ALIAS',
    'ANDROID_KEY_PASSWORD',
  ]) {
    assert.match(gradle, new RegExp(key), `build.gradle harus membaca ${key}`)
  }
  assert.match(gradle, /keystore\.properties/, 'harus mendukung keystore.properties lokal')
  assert.match(gradle, /signingConfig\s+signingConfigs\.release/, 'release harus memakai signingConfig release')
})

test('debug build tetap jalan tanpa konfigurasi keystore', () => {
  assert.match(
    gradle,
    /if \(hasReleaseSigning\)\s*\{\s*signingConfig signingConfigs\.release/,
    'signingConfig release hanya dipasang bila kredensial tersedia',
  )
})

test('keystore dan keystore.properties tidak pernah di-commit', () => {
  assert.match(gitignore, /^\*\.jks$/m)
  assert.match(gitignore, /^\*\.keystore$/m)
  assert.match(gitignore, /^keystore\.properties$/m)
  assert.doesNotMatch(gitignore, /^#\*\.jks$/m, 'baris *.jks tidak boleh masih dikomentari')
})

test('versionCode dan versionName terbaca oleh script bump', () => {
  assert.match(gradle, /^\s*versionCode \d+/m)
  assert.match(gradle, /^\s*versionName "[0-9]+\.[0-9]+\.[0-9]+"/m)
})
