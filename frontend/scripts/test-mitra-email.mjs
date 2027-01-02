import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

test('mitra bulk registration collects participant email and offers a WhatsApp share link', async () => {
  const [page, api] = await Promise.all([
    read('src/pages/MitraDaftarPage.tsx'),
    read('src/lib/api.ts'),
  ])

  assert.match(page, /email: string/)
  assert.match(page, /Email Peserta/)
  assert.match(page, /errors\.email/)
  assert.match(page, /email: row\.email\.trim\(\)/)
  assert.match(page, /Kirim ke WhatsApp/)
  assert.match(page, /wa\.me\//)
  assert.match(api, /email: string/)
  assert.match(api, /\/mitra\/participants\/\$\{registrationId\}\/resend-proof-email/)
})

test('mitra participants page can resend the proof email', async () => {
  const page = await read('src/pages/MitraParticipantsPage.tsx')

  assert.match(page, /resendMitraProofEmail/)
  assert.match(page, /Kirim ulang email tiket/)
})
