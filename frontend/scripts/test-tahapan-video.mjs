import assert from 'node:assert/strict'
import test from 'node:test'

import {
  TAHAPAN_VIDEO_Hp,
  defaultTahapanVideo,
  resolveTahapanVideo,
} from '../src/lib/tahapan-video.mjs'

test('video HP dipakai di layar sempit, Browser di layar lebar', () => {
  assert.equal(TAHAPAN_VIDEO_Hp, '(max-width: 639px)')
  assert.equal(defaultTahapanVideo('pendaftaran', true), '/videos/tahapan-pendaftaran-hp.mp4')
  assert.equal(defaultTahapanVideo('pendaftaran', false), '/videos/tahapan-pendaftaran-browser.mp4')
  assert.equal(defaultTahapanVideo('jadi-mitra', true), '/videos/tahapan-jadi-mitra-hp.mp4')
  assert.equal(defaultTahapanVideo('kelola-voucher', false), '/videos/tahapan-kelola-voucher-browser.mp4')
})

test('video unggahan admin menggantikan video bawaan', () => {
  const item = {
    video_browser_url: 'https://contoh.test/storage/support/videos/registration/daftar.mp4',
    video_hp_url: 'https://contoh.test/storage/support/videos/registration/daftar-hp.mp4',
  }

  assert.equal(resolveTahapanVideo(item, 'pendaftaran', false), item.video_browser_url)
  assert.equal(resolveTahapanVideo(item, 'pendaftaran', true), item.video_hp_url)
})

test('bila hanya satu versi diunggah, versi lain memakai video bawaan', () => {
  const item = { video_browser_url: 'https://contoh.test/storage/daftar.mp4', video_hp_url: null }

  assert.equal(resolveTahapanVideo(item, 'pendaftaran', false), 'https://contoh.test/storage/daftar.mp4')
  assert.equal(resolveTahapanVideo(item, 'pendaftaran', true), '/videos/tahapan-pendaftaran-hp.mp4')
})

test('semua video bawaan benar-benar ada di public', async () => {
  const { existsSync } = await import('node:fs')
  const root = new URL('../', import.meta.url)

  for (const slug of ['pendaftaran', 'jadi-mitra', 'kelola-voucher']) {
    for (const isPhone of [true, false]) {
      const src = defaultTahapanVideo(slug, isPhone)
      assert.ok(existsSync(new URL(`public${src}`, root)), `file video tidak ada: public${src}`)
    }
  }
})
