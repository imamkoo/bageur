import assert from 'node:assert/strict'
import test from 'node:test'
import { youtubeEmbedUrl, youtubeThumbnailUrl, youtubeVideoId } from '../src/lib/youtube.mjs'

const ID = 'dQw4w9WgXcQ'

test('mengambil ID dari bentuk tautan YouTube yang umum', () => {
  for (const url of [
    `https://www.youtube.com/watch?v=${ID}`,
    `https://youtube.com/watch?v=${ID}&t=10s`,
    `https://m.youtube.com/watch?v=${ID}`,
    `https://youtu.be/${ID}?si=abc`,
    `https://www.youtube.com/shorts/${ID}`,
    `https://www.youtube.com/embed/${ID}`,
    `https://www.youtube.com/live/${ID}`,
  ]) {
    assert.equal(youtubeVideoId(url), ID, url)
  }
})

test('tautan bukan YouTube atau tanpa ID valid menghasilkan null', () => {
  assert.equal(youtubeVideoId('https://example.com/video'), null)
  assert.equal(youtubeVideoId('https://www.youtube.com/watch?v=pendek'), null)
  assert.equal(youtubeVideoId(''), null)
  assert.equal(youtubeVideoId(null), null)
  assert.equal(youtubeVideoId('bukan url'), null)
})

test('embed memakai domain nocookie dan autoplay', () => {
  assert.equal(
    youtubeEmbedUrl(`https://youtu.be/${ID}`),
    `https://www.youtube-nocookie.com/embed/${ID}?autoplay=1&rel=0`,
  )
})

test('thumbnail memakai i.ytimg.com', () => {
  assert.equal(youtubeThumbnailUrl(`https://youtu.be/${ID}`), `https://i.ytimg.com/vi/${ID}/hqdefault.jpg`)
})
