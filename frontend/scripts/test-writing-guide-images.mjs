import assert from 'node:assert/strict'
import { existsSync } from 'node:fs'
import test from 'node:test'
import { resolveWritingGuideImage, writingGuideImage } from '../src/lib/writing-guide.mjs'

const root = new URL('../', import.meta.url)

const guideTitles = [
  'Suci dari hadas dan najis',
  'Pakaian dan tempat',
  'Tenangkan diri dan berkonsentrasi',
  'Gunakan pensil 2B',
  'Ikuti arah penulisan huruf Arab',
  "Gunakan Al-Qur'an pojok sebagai panduan",
  'Tuntas dalam satu ayat',
]

test('setiap poin panduan punya gambar yang berbeda', () => {
  const sources = guideTitles.map((title) => {
    const image = writingGuideImage(title)
    assert.ok(image, `gambar tidak ditemukan untuk: ${title}`)
    return image.src
  })

  assert.equal(new Set(sources).size, guideTitles.length)
})

test('gambar yang dipakai benar-benar ada di public', () => {
  for (const title of guideTitles) {
    const image = writingGuideImage(title)
    const file = new URL(`public${image.src}`, root)
    assert.ok(existsSync(file), `file gambar tidak ada: public${image.src}`)
  }
})

test('judul yang tidak cocok tidak dipaksakan diberi gambar', () => {
  assert.equal(writingGuideImage('Langkah khusus'), null)
  assert.equal(writingGuideImage(''), null)
  assert.equal(writingGuideImage(null), null)
  assert.equal(writingGuideImage(undefined), null)
})

test('judul dari admin tetap cocok tanpa memperhatikan huruf besar/kecil', () => {
  assert.ok(writingGuideImage('GUNAKAN PENSIL 2B'))
  assert.ok(writingGuideImage('gunakan al-qur’an pojok'))
})

test('gambar upload dari admin menggantikan gambar bawaan', () => {
  const uploaded = resolveWritingGuideImage({
    title: 'Suci dari hadas dan najis',
    image_url: 'https://bageur.followtheline.id/storage/support/writing-guide/baru.webp',
  })

  assert.equal(uploaded.src, 'https://bageur.followtheline.id/storage/support/writing-guide/baru.webp')
  assert.match(uploaded.alt, /Suci dari hadas dan najis/)
})

test('tanpa gambar upload, kartu memakai gambar bawaan berdasarkan judul', () => {
  const fallback = resolveWritingGuideImage({
    title: 'Gunakan pensil 2B',
    image_url: null,
  })

  assert.equal(fallback.src, '/images/panduan/pensil-2b.webp')

  const unknown = resolveWritingGuideImage({ title: 'Langkah khusus', image_url: '' })
  assert.equal(unknown, null)
})
