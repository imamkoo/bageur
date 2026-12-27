import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'

const page = await readFile(new URL('../src/pages/SupportPage.tsx', import.meta.url), 'utf8')
const api = await readFile(new URL('../src/lib/api.ts', import.meta.url), 'utf8')

test('halaman bantuan memuat informasi lengkap di atas formulir pengaduan', () => {
  assert.match(page, /Bantuan & Informasi/)
  assert.match(page, /Tata cara penulisan/)
  assert.match(page, /Teknik penulisan/)
  assert.match(page, /Video tutorial/)
  assert.match(page, /getSupportInformation/)
  assert.match(page, /youtubeEmbedUrl/)
  assert.match(page, /resolveWritingGuideImage/)
  assert.match(page, /resolveWritingTechniqueVideo/)
  assert.ok(page.indexOf('Tata cara penulisan') < page.indexOf('Kirim Pengaduan'))
  assert.ok(page.indexOf('withImages') < page.indexOf('<VideoTutorialSection'))
  assert.ok(page.indexOf('<VideoTutorialSection') < page.indexOf('<WritingTechniqueSection'))
  assert.ok(page.indexOf('<WritingTechniqueSection') < page.indexOf('registration_stage'))
  assert.ok(page.indexOf('registration_stage') < page.indexOf('mitra_join_stage'))
  assert.ok(page.indexOf('mitra_join_stage') < page.indexOf('mitra_voucher_stage'))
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

test('API mendefinisikan tahapan pendaftaran, jadi Mitra, dan kelola voucher', () => {
  assert.match(api, /export type SupportStage =/)
  assert.match(api, /registration_stage: SupportStage/)
  assert.match(api, /mitra_join_stage: SupportStage/)
  assert.match(api, /mitra_voucher_stage\?: SupportStage/)
})

test('tahapan kelola voucher hanya dirender untuk sesi Mitra', () => {
  assert.match(page, /isMitra = Boolean\(readMitraToken\(\)\)/)
  assert.match(page, /\{isMitra && information\.mitra_voucher_stage \? \(\s*<StageSection\s+slug="kelola-voucher"/)
})

test('section tahapan hanya menampilkan judul dan satu video, tanpa daftar deskripsi', () => {
  const section = page.slice(page.indexOf('function StageSection'), page.indexOf('function WritingTechniqueSection'))

  assert.match(section, /resolveTahapanVideo\(stage, slug, isCompact\)/)
  assert.match(section, /TAHAPAN_VIDEO_Hp/)
  assert.match(section, /<video/)
  assert.doesNotMatch(section, /item\.title/)
  assert.doesNotMatch(section, /item\.body/)
  assert.doesNotMatch(section, /\.map\(/)
  assert.doesNotMatch(section, /<figcaption/)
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
