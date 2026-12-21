import test from 'node:test'
import assert from 'node:assert/strict'
import * as editions from '../src/lib/editions.ts'

test('resolveEditionContent uses admin content when present', () => {
  assert.equal(typeof editions.resolveEditionContent, 'function')

  const content = editions.resolveEditionContent({
    slug: 'reguler',
    description: 'Deskripsi admin.',
    benefits: ['Manfaat admin A', 'Manfaat admin B'],
  })

  assert.equal(content.description, 'Deskripsi admin.')
  assert.deepEqual(content.benefits, ['Manfaat admin A', 'Manfaat admin B'])
})

test('resolveEditionContent falls back to bundled defaults when admin content is empty', () => {
  assert.equal(typeof editions.resolveEditionContent, 'function')

  const content = editions.resolveEditionContent({ slug: 'reguler' })

  assert.deepEqual(content.benefits, editions.editionBenefits.reguler)
  assert.equal(content.description, 'Untuk peserta umum dengan alur pendaftaran standar.')
})

test('resolveEditionContent keeps bundled defaults for kampung', () => {
  const content = editions.resolveEditionContent({ slug: 'kampung' })

  assert.deepEqual(content.benefits, editions.editionBenefits.kampung)
  assert.equal(content.description, editions.editionDescriptions.kampung)
})

test('resolveEditionContent falls back field by field for the vip invitation', () => {
  assert.equal(typeof editions.resolveEditionContent, 'function')

  const content = editions.resolveEditionContent({
    slug: 'vip',
    invitation: { kicker: 'Kicker admin', notes: ['Catatan admin'] },
  })

  assert.equal(content.invitation.kicker, 'Kicker admin')
  assert.equal(content.invitation.title, editions.vipInvitation.title)
  assert.deepEqual(content.invitation.notes, ['Catatan admin'])
})
