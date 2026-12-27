import assert from 'node:assert/strict'
import test from 'node:test'

import {
  DEFAULT_WRITING_TECHNIQUE_VIDEO,
  resolveWritingTechniqueVideo,
} from '../src/lib/writing-technique.mjs'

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
