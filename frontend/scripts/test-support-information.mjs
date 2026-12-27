import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'

const page = await readFile(new URL('../src/pages/SupportPage.tsx', import.meta.url), 'utf8')
const api = await readFile(new URL('../src/lib/api.ts', import.meta.url), 'utf8')

test('halaman bantuan memuat informasi lengkap di atas formulir pengaduan', () => {
  assert.match(page, /Bantuan & Informasi/)
  assert.match(page, /Tata cara penulisan/)
  assert.match(page, /Teknik penulisan/)
  assert.match(page, /Tahapan pelaksanaan/)
  assert.match(page, /Video tutorial/)
  assert.match(page, /getSupportInformation/)
  assert.match(page, /youtubeEmbedUrl/)
  assert.match(page, /resolveWritingGuideImage/)
  assert.match(page, /resolveWritingTechniqueVideo/)
  assert.ok(page.indexOf('Tata cara penulisan') < page.indexOf('Kirim Pengaduan'))
  assert.ok(page.indexOf('withImages') < page.indexOf('<VideoTutorialSection'))
  assert.ok(page.indexOf('<VideoTutorialSection') < page.indexOf('<WritingTechniqueSection'))
  assert.ok(page.indexOf('<WritingTechniqueSection') < page.indexOf('kicker="Alur program"'))
})

test('panduan menulis mushaf menampilkan gambar ilustrasi', () => {
  assert.match(page, /withImages/)
  assert.match(page, /resolveWritingGuideImage\(item\)/)
  assert.match(page, /<img/)
})

test('video tutorial mendukung file video upload selain YouTube', () => {
  const card = page.slice(page.indexOf('function TutorialVideoCard'))

  assert.match(card, /video\.video_url/)
  assert.match(card, /<video/)
  assert.match(card, /playsInline/)
  assert.ok(card.indexOf('if (fileUrl)') < card.indexOf('<video'))
})

test('section teknik penulisan memakai video bawaan atau video admin', () => {
  const section = page.slice(page.indexOf('function WritingTechniqueSection'), page.indexOf('function VideoTutorialSection'))

  assert.match(section, /resolveWritingTechniqueImage\(technique\)/)
  assert.match(section, /<img/)
  assert.match(section, /resolveWritingTechniqueVideo\(technique\)/)
  assert.match(section, /<video/)
  assert.match(section, /youtubeEmbedUrl\(technique\.url\)/)
})

test('API mendefinisikan field media upload untuk panduan dan video', () => {
  assert.match(api, /image_url\?: string \| null/)
  assert.match(api, /video_url\?: string \| null/)
})

test('API menyertakan section teknik penulisan', () => {
  assert.match(api, /export type SupportWritingTechnique/)
  assert.match(api, /writing_technique: SupportWritingTechnique/)
  assert.match(api, /export type SupportWritingTechnique[\s\S]*?image_url\?: string \| null/)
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
