import assert from 'node:assert/strict'
import { createVerify, generateKeyPairSync } from 'node:crypto'
import { mkdtemp, rm, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import test from 'node:test'
import {
  buildReleaseBody,
  createAssertion,
  parseServiceAccount,
  uploadAab,
} from './upload_play_store.mjs'

const { privateKey, publicKey } = generateKeyPairSync('rsa', { modulusLength: 2048 })
const privatePem = privateKey.export({ type: 'pkcs8', format: 'pem' })
const publicPem = publicKey.export({ type: 'spki', format: 'pem' })

test('parseServiceAccount menerima base64 maupun JSON mentah', () => {
  const account = { client_email: 'play@example.iam.gserviceaccount.com', private_key: privatePem }
  assert.deepEqual(parseServiceAccount(Buffer.from(JSON.stringify(account)).toString('base64')), account)
  assert.deepEqual(parseServiceAccount(JSON.stringify(account)), account)
  assert.throws(() => parseServiceAccount(''), /kosong/)
  assert.throws(() => parseServiceAccount('bukan-json'), /tidak valid/)
  assert.throws(() => parseServiceAccount(Buffer.from('{}').toString('base64')), /client_email/)
})

test('createAssertion membuat JWT RS256 dengan scope Play Developer API', () => {
  const account = {
    client_email: 'play@example.iam.gserviceaccount.com',
    private_key: privatePem,
    token_uri: 'https://oauth2.googleapis.com/token',
  }
  const jwt = createAssertion(account, 1700000000)
  const [headerPart, payloadPart, signaturePart] = jwt.split('.')
  const decode = (value) => JSON.parse(
    Buffer.from(value.replace(/-/g, '+').replace(/_/g, '/'), 'base64').toString('utf8'),
  )
  const header = decode(headerPart)
  const payload = decode(payloadPart)
  assert.equal(header.alg, 'RS256')
  assert.equal(payload.iss, account.client_email)
  assert.equal(payload.scope, 'https://www.googleapis.com/auth/androidpublisher')
  assert.equal(payload.aud, account.token_uri)
  assert.equal(payload.iat, 1700000000)
  assert.equal(payload.exp, 1700003600)

  const verifier = createVerify('RSA-SHA256')
  verifier.update(`${headerPart}.${payloadPart}`)
  verifier.end()
  const signature = Buffer.from(
    signaturePart.replace(/-/g, '+').replace(/_/g, '/'),
    'base64',
  )
  assert.equal(verifier.verify(publicPem, signature), true)
})

test('buildReleaseBody menyusun release internal dan membatasi catatan rilis', () => {
  assert.deepEqual(
    buildReleaseBody({ versionCode: 123, track: 'internal', releaseNotes: 'Halo' }),
    {
      track: 'internal',
      releases: [{
        versionCodes: ['123'],
        status: 'completed',
        releaseNotes: [{ language: 'id-ID', text: 'Halo' }],
      }],
    },
  )

  const staged = buildReleaseBody({
    versionCode: 5,
    track: 'production',
    status: 'inProgress',
    releaseNotes: 'x'.repeat(600),
    userFraction: '0.2',
  })
  assert.equal(staged.releases[0].releaseNotes[0].text.length, 500)
  assert.equal(staged.releases[0].userFraction, 0.2)
  assert.throws(
    () => buildReleaseBody({ versionCode: 5, track: 'internal', status: 'inProgress', userFraction: '2' }),
    /userFraction/,
  )
})

test('uploadAab menjalankan edits, upload bundle, track, lalu commit', async () => {
  const tmp = await mkdtemp(join(tmpdir(), 'play-upload-'))
  const aabPath = join(tmp, 'app.aab')
  await writeFile(aabPath, Buffer.from('aab-bytes'))
  const calls = []
  const fetchImpl = async (url, options = {}) => {
    calls.push({ url: String(url), method: options.method || 'GET', body: options.body })
    if (String(url).startsWith('https://oauth2.googleapis.com/token')) {
      return new Response(JSON.stringify({ access_token: 'token-123' }), { status: 200 })
    }
    if (String(url).endsWith('/edits')) {
      return new Response(JSON.stringify({ id: 'edit-1' }), { status: 200 })
    }
    if (String(url).includes('/bundles?uploadType=media')) {
      return new Response(JSON.stringify({ versionCode: 77 }), { status: 200 })
    }
    if (String(url).includes('/tracks/internal')) {
      return new Response(JSON.stringify({ track: 'internal' }), { status: 200 })
    }
    if (String(url).endsWith(':commit')) {
      return new Response(JSON.stringify({ id: 'edit-1' }), { status: 200 })
    }
    return new Response('unexpected', { status: 500 })
  }

  try {
    const result = await uploadAab({
      aabPath,
      packageName: 'id.followtheline.bageur',
      track: 'internal',
      releaseNotes: 'Rilis uji',
      serviceAccount: {
        client_email: 'play@example.iam.gserviceaccount.com',
        private_key: privatePem,
      },
      fetchImpl,
      nowSeconds: 1700000000,
    })

    assert.deepEqual(result, {
      packageName: 'id.followtheline.bageur',
      track: 'internal',
      status: 'completed',
      versionCode: '77',
      editId: 'edit-1',
    })
    assert.equal(calls.length, 5)
    assert.match(calls[1].url, /\/edits$/)
    assert.match(calls[2].url, /bundles\?uploadType=media/)
    assert.match(calls[3].url, /tracks\/internal$/)
    assert.match(calls[4].url, /:commit$/)
    assert.match(String(calls[3].body), /"versionCodes":\["77"\]/)
  } finally {
    await rm(tmp, { recursive: true, force: true })
  }
})

test('uploadAab menghapus edit bila upload bundle gagal', async () => {
  const tmp = await mkdtemp(join(tmpdir(), 'play-upload-fail-'))
  const aabPath = join(tmp, 'app.aab')
  await writeFile(aabPath, Buffer.from('aab-bytes'))
  const calls = []
  const fetchImpl = async (url, options = {}) => {
    calls.push({ url: String(url), method: options.method || 'GET' })
    if (String(url).startsWith('https://oauth2.googleapis.com/token')) {
      return new Response(JSON.stringify({ access_token: 'token-123' }), { status: 200 })
    }
    if (String(url).endsWith('/edits')) {
      return new Response(JSON.stringify({ id: 'edit-9' }), { status: 200 })
    }
    if (String(url).includes('/bundles?uploadType=media')) {
      return new Response('boom', { status: 500 })
    }
    if (options.method === 'DELETE') {
      return new Response('', { status: 204 })
    }
    return new Response('unexpected', { status: 500 })
  }

  try {
    await assert.rejects(
      uploadAab({
        aabPath,
        packageName: 'id.followtheline.bageur',
        serviceAccount: {
          client_email: 'play@example.iam.gserviceaccount.com',
          private_key: privatePem,
        },
        fetchImpl,
        nowSeconds: 1700000000,
      }),
      /Upload AAB gagal HTTP 500/,
    )
    assert.equal(calls.at(-1).method, 'DELETE')
    assert.match(calls.at(-1).url, /\/edits\/edit-9$/)
  } finally {
    await rm(tmp, { recursive: true, force: true })
  }
})
