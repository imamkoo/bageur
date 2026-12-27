import assert from 'node:assert/strict'
import test from 'node:test'

import {
  DEFAULT_WRITING_TECHNIQUE_IMAGE,
  DEFAULT_WRITING_TECHNIQUE_VIDEO,
  resolveWritingTechniqueImage,
  resolveWritingTechniqueVideo,
} from '../src/lib/writing-technique.mjs'

test('memakai ilustrasi bawaan saat admin belum mengunggah gambar', () => {
  assert.equal(resolveWritingTechniqueImage({}), DEFAULT_WRITING_TECHNIQUE_IMAGE)
  assert.equal(DEFAULT_WRITING_TECHNIQUE_IMAGE, '/images/panduan/teknik-penulisan.svg')
})

test('memakai gambar unggahan admin bila ada', () => {
  assert.equal(
    resolveWritingTechniqueImage({ image_url: 'https://contoh.test/storage/support/writing-technique/teknik.png' }),
    'https://contoh.test/storage/support/writing-technique/teknik.png',
  )
})

test('memakai video unggahan admin bila ada', () => {
  assert.equal(
    resolveWritingTechniqueVideo({ video_url: 'https://contoh.test/storage/support/writing-technique/teknik.mp4' }),
    'https://contoh.test/storage/support/writing-technique/teknik.mp4',
  )
})

test('memakai video bawaan saat admin belum mengisi video', () => {
  assert.equal(resolveWritingTechniqueVideo({}), DEFAULT_WRITING_TECHNIQUE_VIDEO)
  assert.equal(DEFAULT_WRITING_TECHNIQUE_VIDEO, '/videos/teknik-penulisan.mp4')
})

test('tautan youtube menggantikan video bawaan', () => {
  assert.equal(resolveWritingTechniqueVideo({ url: 'https://youtu.be/abc123XYZ' }), null)
})

test('video unggahan tetap menang saat tautan youtube juga tersimpan', () => {
  assert.equal(
    resolveWritingTechniqueVideo({ url: 'https://youtu.be/abc123XYZ', video_url: 'https://contoh.test/teknik.mp4' }),
    'https://contoh.test/teknik.mp4',
  )
})
