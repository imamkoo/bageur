import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'

const page = await readFile(new URL('../src/pages/SupportPage.tsx', import.meta.url), 'utf8')
const api = await readFile(new URL('../src/lib/api.ts', import.meta.url), 'utf8')

test('halaman bantuan memuat informasi lengkap di atas formulir pengaduan', () => {
  assert.match(page, /Bantuan & Informasi/)
  assert.match(page, /Tata cara penulisan/)
  assert.match(page, /Tahapan pelaksanaan/)
  assert.match(page, /Video tutorial/)
  assert.match(page, /getSupportInformation/)
  assert.match(page, /youtubeEmbedUrl/)
  assert.match(page, /resolveWritingGuideImage/)
  assert.ok(page.indexOf('Tata cara penulisan') < page.indexOf('Kirim Pengaduan'))
})

test('panduan menulis mushaf menampilkan gambar ilustrasi', () => {
  assert.match(page, /withImages/)
  assert.match(page, /resolveWritingGuideImage\(item\)/)
  assert.match(page, /<img/)
})

test('video tutorial mendukung file video upload selain YouTube', () => {
  assert.match(page, /video\.video_url/)
  assert.match(page, /<video/)
  assert.match(page, /playsInline/)
  assert.ok(page.indexOf('if (fileUrl)') < page.indexOf('<video'))
})

test('API mendefinisikan field media upload untuk panduan dan video', () => {
  assert.match(api, /image_url\?: string \| null/)
  assert.match(api, /video_url\?: string \| null/)
})

test('API menyediakan endpoint informasi bantuan publik', () => {
  assert.match(api, /export type SupportInformation/)
  assert.match(api, /getSupportInformation/)
  assert.match(api, /'\/support-information'/)
})

test('kartu video tutorial selebar teks maksimal dan satu kolom', () => {
  const section = page.slice(page.indexOf('function VideoTutorialSection'), page.indexOf('function TutorialVideoCard'))

  assert.match(section, /<section className="mt-10 max-w-\[620px\]">/)
  assert.match(section, /<div className="mt-4 grid gap-4">/)
  assert.doesNotMatch(section, /sm:grid-cols-2/)
})
