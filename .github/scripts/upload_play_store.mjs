#!/usr/bin/env node
import { createSign } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import process from 'node:process'
import { pathToFileURL } from 'node:url'

const SCOPE = 'https://www.googleapis.com/auth/androidpublisher'
const TOKEN_URL = 'https://oauth2.googleapis.com/token'
const API_BASE = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications'
const UPLOAD_BASE = 'https://androidpublisher.googleapis.com/upload/androidpublisher/v3/applications'
const ALLOWED_STATUSES = new Set(['draft', 'inProgress', 'completed', 'halted'])

function base64url(value) {
  return Buffer.from(value).toString('base64')
    .replace(/\+/g, '-')
    .replace(/\//g, '_')
    .replace(/=+$/g, '')
}

export function parseServiceAccount(raw) {
  const trimmed = String(raw ?? '').trim()
  if (!trimmed) throw new Error('PLAY_SERVICE_ACCOUNT_JSON_B64 kosong')

  const jsonText = trimmed.startsWith('{')
    ? trimmed
    : Buffer.from(trimmed, 'base64').toString('utf8')

  let account
  try {
    account = JSON.parse(jsonText)
  } catch {
    throw new Error('Service account JSON tidak valid')
  }
  if (!account?.client_email || !account?.private_key) {
    throw new Error('Service account JSON tidak punya client_email/private_key')
  }
  return account
}

export function createAssertion(account, nowSeconds = Math.floor(Date.now() / 1000)) {
  const header = base64url(JSON.stringify({ alg: 'RS256', typ: 'JWT' }))
  const payload = base64url(JSON.stringify({
    iss: account.client_email,
    scope: SCOPE,
    aud: account.token_uri || TOKEN_URL,
    iat: nowSeconds,
    exp: nowSeconds + 3600,
  }))
  const signingInput = `${header}.${payload}`
  const signer = createSign('RSA-SHA256')
  signer.update(signingInput)
  signer.end()
  const signature = signer.sign(account.private_key)
    .toString('base64')
    .replace(/\+/g, '-')
    .replace(/\//g, '_')
    .replace(/=+$/g, '')
  return `${signingInput}.${signature}`
}

export function buildReleaseBody({
  versionCode,
  track,
  status = 'completed',
  releaseNotes = '',
  language = 'id-ID',
  userFraction,
} = {}) {
  if (!versionCode) throw new Error('versionCode wajib diisi')
  if (!track) throw new Error('track wajib diisi')
  if (!ALLOWED_STATUSES.has(status)) {
    throw new Error(`status release tidak dikenal: ${status}`)
  }

  const release = {
    versionCodes: [String(versionCode)],
    status,
  }
  if (releaseNotes) {
    release.releaseNotes = [{ language, text: String(releaseNotes).slice(0, 500) }]
  }
  if (status === 'inProgress' && userFraction !== undefined && userFraction !== null && userFraction !== '') {
    const fraction = Number(userFraction)
    if (!Number.isFinite(fraction) || fraction <= 0 || fraction > 1) {
      throw new Error('userFraction harus antara 0 dan 1')
    }
    release.userFraction = fraction
  }
  return { track, releases: [release] }
}

export async function getAccessToken(account, fetchImpl = fetch, nowSeconds) {
  const assertion = createAssertion(account, nowSeconds)
  const tokenUrl = account.token_uri || TOKEN_URL
  const response = await fetchImpl(tokenUrl, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({
      grant_type: 'urn:ietf:params:oauth:grant-type:jwt-bearer',
      assertion,
    }).toString(),
  })
  const text = await response.text()
  if (!response.ok) {
    throw new Error(`OAuth Google gagal HTTP ${response.status}: ${text.slice(0, 300)}`)
  }
  let data
  try {
    data = JSON.parse(text)
  } catch {
    throw new Error('OAuth Google mengembalikan respons tidak valid')
  }
  if (!data?.access_token) throw new Error('OAuth Google tidak mengembalikan access_token')
  return data.access_token
}

async function apiJson(url, token, options = {}, fetchImpl = fetch) {
  const headers = {
    Authorization: `Bearer ${token}`,
    ...(options.body ? { 'Content-Type': 'application/json' } : {}),
    ...(options.headers || {}),
  }
  const response = await fetchImpl(url, { ...options, headers })
  const text = await response.text()
  if (!response.ok) {
    throw new Error(`Play API ${options.method || 'GET'} gagal HTTP ${response.status}: ${text.slice(0, 500)}`)
  }
  if (!text) return null
  try {
    return JSON.parse(text)
  } catch {
    return null
  }
}

export async function uploadAab({
  aabPath,
  packageName,
  track = 'internal',
  status = 'completed',
  releaseNotes = '',
  language = 'id-ID',
  userFraction,
  serviceAccount,
  fetchImpl = fetch,
  nowSeconds,
} = {}) {
  if (!aabPath) throw new Error('aabPath wajib diisi')
  if (!packageName) throw new Error('packageName wajib diisi')
  if (!serviceAccount) throw new Error('serviceAccount wajib diisi')

  const token = await getAccessToken(serviceAccount, fetchImpl, nowSeconds)
  const editsUrl = `${API_BASE}/${encodeURIComponent(packageName)}/edits`
  const edit = await apiJson(editsUrl, token, { method: 'POST', body: '{}' }, fetchImpl)
  if (!edit?.id) throw new Error('Play API tidak mengembalikan edit id')
  const editId = edit.id

  try {
    const aab = await readFile(aabPath)
    const uploadUrl = `${UPLOAD_BASE}/${encodeURIComponent(packageName)}/edits/${encodeURIComponent(editId)}/bundles?uploadType=media`
    const uploadResponse = await fetchImpl(uploadUrl, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${token}`,
        'Content-Type': 'application/octet-stream',
      },
      body: aab,
    })
    const uploadText = await uploadResponse.text()
    if (!uploadResponse.ok) {
      throw new Error(`Upload AAB gagal HTTP ${uploadResponse.status}: ${uploadText.slice(0, 500)}`)
    }
    let bundle = null
    try {
      bundle = uploadText ? JSON.parse(uploadText) : null
    } catch {
      bundle = null
    }
    const versionCode = bundle?.versionCode
    if (!versionCode) throw new Error('Play API tidak mengembalikan versionCode')

    const releaseBody = buildReleaseBody({
      versionCode,
      track,
      status,
      releaseNotes,
      language,
      userFraction,
    })
    await apiJson(
      `${editsUrl}/${encodeURIComponent(editId)}/tracks/${encodeURIComponent(track)}`,
      token,
      { method: 'PUT', body: JSON.stringify(releaseBody) },
      fetchImpl,
    )
    await apiJson(
      `${editsUrl}/${encodeURIComponent(editId)}:commit`,
      token,
      { method: 'POST', body: '{}' },
      fetchImpl,
    )
    return {
      packageName,
      track,
      status,
      versionCode: String(versionCode),
      editId,
    }
  } catch (error) {
    try {
      await apiJson(
        `${editsUrl}/${encodeURIComponent(editId)}`,
        token,
        { method: 'DELETE' },
        fetchImpl,
      )
    } catch {
      // Edit yang gagal akan kedaluwarsa sendiri; error asli tetap dilempar.
    }
    throw error
  }
}

function parseArgs(argv) {
  const args = {}
  for (let index = 0; index < argv.length; index += 1) {
    const arg = argv[index]
    if (!arg.startsWith('--')) continue
    if (index + 1 >= argv.length) throw new Error(`Argumen ${arg} butuh nilai`)
    args[arg.slice(2)] = argv[index + 1]
    index += 1
  }
  return args
}

export async function main(argv = process.argv.slice(2), env = process.env, fetchImpl = fetch) {
  const args = parseArgs(argv)
  const aabPath = args.aab
  const packageName = args.package || env.PLAY_PACKAGE_NAME
  if (!aabPath || !packageName) throw new Error('--aab dan --package wajib diisi')

  const rawAccount = env.PLAY_SERVICE_ACCOUNT_JSON_B64
  if (!rawAccount) {
    console.log('PLAY_SERVICE_ACCOUNT_JSON_B64 kosong; lewati upload Play Store.')
    return null
  }

  const serviceAccount = parseServiceAccount(rawAccount)
  const track = args.track || env.PLAY_TRACK || 'internal'
  const status = args.status || env.PLAY_RELEASE_STATUS || 'completed'
  const language = args.language || env.PLAY_RELEASE_LANGUAGE || 'id-ID'
  const releaseNotes = args.notes ?? env.PLAY_RELEASE_NOTES ?? ''
  const userFraction = args['user-fraction'] ?? env.PLAY_USER_FRACTION

  const result = await uploadAab({
    aabPath,
    packageName,
    track,
    status,
    releaseNotes,
    language,
    userFraction,
    serviceAccount,
    fetchImpl,
  })
  console.log(
    `Berhasil upload AAB ke Play Store: package=${result.packageName} versionCode=${result.versionCode} track=${result.track} status=${result.status}`,
  )
  return result
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  main().catch((error) => {
    console.error(`ERROR: ${error.message}`)
    process.exit(1)
  })
}
