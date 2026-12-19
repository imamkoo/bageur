#!/usr/bin/env node
// Bump versionCode + versionName di frontend/android/app/build.gradle.
//
// Pemakaian:
//   node scripts/bump-version.mjs 1.1.0        # versionName 1.1.0, versionCode +1
//   node scripts/bump-version.mjs 1.1.0 --code 7  # versionCode eksplisit
//   node scripts/bump-version.mjs --check      # hanya verifikasi konsistensi
//
// Aturan: versionCode HARUS naik monoton. Android menolak APK dengan
// versionCode <= yang terpasang, sehingga regresi di sini = user harus uninstall.

import { readFile, writeFile } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'

const GRADLE = fileURLToPath(new URL('../android/app/build.gradle', import.meta.url))
const SEMVER = /^(\d+)\.(\d+)\.(\d+)$/

const source = await readFile(GRADLE, 'utf8')

const currentCode = Number(source.match(/^\s*versionCode\s+(\d+)/m)?.[1])
const currentName = source.match(/^\s*versionName\s+"([^"]+)"/m)?.[1]

if (!Number.isInteger(currentCode) || !currentName) {
  console.error('Gagal membaca versionCode/versionName dari', GRADLE)
  process.exit(1)
}

const args = process.argv.slice(2)
const checkOnly = args.includes('--check')
const codeFlagIndex = args.indexOf('--code')
const explicitCode = codeFlagIndex >= 0 ? args[codeFlagIndex + 1] : undefined
const consumed = new Set(codeFlagIndex >= 0 ? [codeFlagIndex, codeFlagIndex + 1] : [])
const positional = args.filter((arg, index) => !arg.startsWith('--') && !consumed.has(index))
const nextName = positional[0]

if (checkOnly) {
  if (!SEMVER.test(currentName)) {
    console.error(`versionName "${currentName}" bukan semver X.Y.Z`)
    process.exit(1)
  }
  console.log(`OK — versionName ${currentName}, versionCode ${currentCode}`)
  process.exit(0)
}

if (!nextName || !SEMVER.test(nextName)) {
  console.error('Pemakaian: node scripts/bump-version.mjs <X.Y.Z> [--code N]')
  process.exit(1)
}

const nextCode = explicitCode !== undefined ? Number(explicitCode) : currentCode + 1

if (!Number.isInteger(nextCode) || nextCode <= currentCode) {
  console.error(`versionCode baru (${nextCode}) harus > versionCode saat ini (${currentCode})`)
  process.exit(1)
}

const [curMajor, curMinor, curPatch] = currentName.split('.').map(Number)
const [nextMajor, nextMinor, nextPatch] = nextName.split('.').map(Number)
const regressed =
  nextMajor < curMajor ||
  (nextMajor === curMajor && nextMinor < curMinor) ||
  (nextMajor === curMajor && nextMinor === curMinor && nextPatch <= curPatch)

if (regressed) {
  console.error(`versionName baru (${nextName}) harus > versionName saat ini (${currentName})`)
  process.exit(1)
}

const updated = source
  .replace(/^(\s*versionCode\s+)\d+/m, `$1${nextCode}`)
  .replace(/^(\s*versionName\s+")[^"]+(")/m, `$1${nextName}$2`)

await writeFile(GRADLE, updated)
console.log(`versionName ${currentName} -> ${nextName}; versionCode ${currentCode} -> ${nextCode}`)
