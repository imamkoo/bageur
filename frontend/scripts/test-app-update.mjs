import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import { isDirectInstall, PLAY_STORE_INSTALLER } from '../src/lib/app-update.mjs'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

test('instalasi dari Play Store tidak menawarkan unduh APK langsung', () => {
  assert.equal(PLAY_STORE_INSTALLER, 'com.android.vending')
  assert.equal(isDirectInstall('com.android.vending'), false)
  assert.equal(isDirectInstall('com.google.android.packageinstaller'), true)
  assert.equal(isDirectInstall('com.android.chrome'), true)
  assert.equal(isDirectInstall(null), true)
  assert.equal(isDirectInstall(undefined), true)
  assert.equal(isDirectInstall(''), true)
})

test('plugin native AppInstallSource tersedia dan membaca installer', async () => {
  const [mainActivity, javaPlugin, buildGradle] = await Promise.all([
    read('android/app/src/main/java/id/followtheline/bageur/MainActivity.java'),
    read('android/app/src/main/java/id/followtheline/bageur/AppInstallSourcePlugin.java'),
    read('android/app/build.gradle'),
  ])

  assert.match(mainActivity, /registerPlugin\(AppInstallSourcePlugin\.class\)/)
  assert.match(javaPlugin, /@CapacitorPlugin\(name = "AppInstallSource"\)/)
  assert.match(javaPlugin, /getInstallSourceInfo/)
  assert.match(javaPlugin, /getInstallerPackageName/)
  assert.match(javaPlugin, /@PluginMethod[\s\S]*?void getInstaller/)
  assert.match(javaPlugin, /@PluginMethod[\s\S]*?void getUpdateInfo/)
  assert.match(javaPlugin, /@PluginMethod[\s\S]*?void startInAppUpdate/)
  assert.match(javaPlugin, /AppUpdateManagerFactory\.create/)
  assert.match(javaPlugin, /AppUpdateType\.IMMEDIATE/)
  assert.match(buildGradle, /com\.google\.android\.play:app-update:2\.1\.0/)
})

test('AppUpdatePrompt hanya memakai Play Store dan tidak menawarkan unduh APK', async () => {
  const prompt = await read('src/components/AppUpdatePrompt.tsx')

  assert.match(prompt, /registerPlugin<\w+>\('AppInstallSource'\)/)
  assert.match(prompt, /isDirectInstall/)
  assert.match(prompt, /getInstaller/)
  assert.match(prompt, /startInAppUpdate/)
  assert.match(prompt, /Pembaruan tersedia di Play Store/)
  assert.doesNotMatch(prompt, /Unduh APK/)
  assert.doesNotMatch(prompt, /apk_url/)
  assert.doesNotMatch(prompt, /getAppVersion/)
})
