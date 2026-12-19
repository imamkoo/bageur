import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'

const app = await readFile(new URL('../src/App.tsx', import.meta.url), 'utf8')
const navbar = await readFile(new URL('../src/components/AppNavbar.tsx', import.meta.url), 'utf8')
const communitiesPage = await readFile(new URL('../src/pages/CommunitiesPage.tsx', import.meta.url), 'utf8')

test('community progress page is routed and discoverable in the public navbar', () => {
  assert.match(app, /path="\/communities"/)
  assert.match(app, /CommunitiesPage/)
  assert.match(navbar, /to: '\/communities'/)
})

test('community progress page separates Reguler and VIP editions with explicit tabs', () => {
  assert.match(communitiesPage, /role="tablist"/)
  assert.match(communitiesPage, /editionLabels\[value\]/)
  assert.match(communitiesPage, /setEdition\(value\)/)
  assert.match(communitiesPage, /getCommunities\(\{/)
  assert.match(communitiesPage, /edition,/)
})
