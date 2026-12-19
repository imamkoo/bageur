import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'

const bookingPage = await readFile(new URL('../src/pages/BookingPage.tsx', import.meta.url), 'utf8')
const finishedPage = await readFile(new URL('../src/pages/BookingFinishedPage.tsx', import.meta.url), 'utf8')
const detailsPage = await readFile(new URL('../src/pages/BookingDetailsPage.tsx', import.meta.url), 'utf8')
const communitySelector = await readFile(new URL('../src/components/CommunitySelector.tsx', import.meta.url), 'utf8')

test('community selector is used for community registrants', () => {
  assert.match(bookingPage, /values\.institution_type === 'KOMUNITAS'\s*\?/)
  assert.match(bookingPage, /<CommunitySelector/)
  assert.match(bookingPage, /community_id/)
  assert.match(bookingPage, /period_id/)
})

test('campaign-closed state comes from the API gate and disables submission', () => {
  assert.match(bookingPage, /getRegistrationCampaignStatus\(/)
  assert.match(bookingPage, /campaignGateState\(/)
  assert.match(bookingPage, /campaignGate\.canRegister/)
  assert.match(bookingPage, /disabled=\{isSubmitting \|\| !campaignGate\.canRegister\}/)
})

test('edition catalog only offers public editions', () => {
  assert.match(bookingPage, /isPublicEdition/)
  assert.doesNotMatch(bookingPage, /fallbackEditionChoices[\s\S]*?kampung/)
})

test('community selector period notices come from the unit-tested helper', () => {
  assert.match(communitySelector, /communitySelectorState\(/)
  assert.match(communitySelector, /periodNotice/)
})

test('registration result supports payment reference when code and page have not been allocated', () => {
  assert.match(finishedPage, /bookingDisplay\(/)
  assert.match(finishedPage, /paymentReference/)
  assert.match(finishedPage, /paymentIdentity=/)
})

test('status lookup supports nullable registration code and community payment reference', () => {
  assert.match(detailsPage, /bookingDisplay\(/)
  assert.match(detailsPage, /paymentReference/)
})
