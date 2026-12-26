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
  assert.match(page, /writingGuideImage/)
  assert.ok(page.indexOf('Tata cara penulisan') < page.indexOf('Kirim Pengaduan'))
})

test('panduan menulis mushaf menampilkan gambar ilustrasi', () => {
  assert.match(page, /withImages/)
  assert.match(page, /writingGuideImage\(item\.title\)/)
  assert.match(page, /<img/)
})

test('API menyediakan endpoint informasi bantuan publik', () => {
  assert.match(api, /export type SupportInformation/)
  assert.match(api, /getSupportInformation/)
  assert.match(api, /'\/support-information'/)
})
