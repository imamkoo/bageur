import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import ts from 'typescript'

// CI memakai Node 22.0 yang belum bisa mengimpor .ts langsung; transpile dulu.
const source = readFileSync(new URL('../src/lib/editions.ts', import.meta.url), 'utf8')
const compiled = ts.transpileModule(source, {
  compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 },
}).outputText
const editions = await import(`data:text/javascript;base64,${Buffer.from(compiled).toString('base64')}`)

test('uji_coba is a public edition with its own defaults', () => {
  assert.ok(editions.publicEditions.includes('uji_coba'))
  assert.equal(editions.isPublicEdition('uji_coba'), true)
  assert.equal(editions.isEdition('uji_coba'), true)
  assert.equal(editions.getEditionLabel('uji_coba'), 'Mushaf Uji Coba')
  assert.equal(editions.defaultEditionPrices.uji_coba, 35_000)
  assert.ok(editions.editionBenefits.uji_coba.length > 0)
  assert.ok(editions.editionDescriptions.uji_coba.length > 0)
})

test('edition content covers uji_coba', () => {
  const content = editions.buildEditionContent([])

  assert.deepEqual(content.uji_coba.benefits, editions.editionBenefits.uji_coba)
  assert.equal(content.uji_coba.description, editions.editionDescriptions.uji_coba)
})

test('inferEditionFromBatch recognises trial, vip, kampung, and reguler batches', () => {
  assert.equal(editions.inferEditionFromBatch({ institution_type: null, name: 'Mushaf Uji Coba I' }), 'uji_coba')
  assert.equal(editions.inferEditionFromBatch({ institution_type: null, name: 'Mushaf VIP I' }), 'vip')
  assert.equal(editions.inferEditionFromBatch({ institution_type: 'KAMPUNG', name: 'Mushaf Kampung X' }), 'kampung')
  assert.equal(editions.inferEditionFromBatch({ institution_type: null, name: 'Mushaf SMA X I' }), 'reguler')
})
