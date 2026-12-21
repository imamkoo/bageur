import assert from 'node:assert/strict';
import test from 'node:test';
import { countdownTone, formatCountdown, remainingMs } from '../src/lib/paymentCountdown.mjs';

const NOW = Date.parse('2026-12-21T10:00:00+07:00');

test('remainingMs returns null without a deadline or with an invalid date', () => {
  assert.equal(remainingMs(null, NOW), null);
  assert.equal(remainingMs(undefined, NOW), null);
  assert.equal(remainingMs('bukan-tanggal', NOW), null);
});

test('remainingMs counts down and never goes negative', () => {
  assert.equal(remainingMs('2026-12-21T10:42:15+07:00', NOW), 42 * 60_000 + 15_000);
  assert.equal(remainingMs('2026-12-21T10:00:00+07:00', NOW), 0);
  assert.equal(remainingMs('2026-12-21T09:59:00+07:00', NOW), 0);
});

test('formatCountdown renders mm:ss and h:mm:ss, rounding partial seconds up', () => {
  assert.equal(formatCountdown(42 * 60_000 + 15_000), '42:15');
  assert.equal(formatCountdown(61_500), '01:02');
  assert.equal(formatCountdown((60 * 60 + 2 * 60 + 3) * 1000), '1:02:03');
  assert.equal(formatCountdown(0), '00:00');
});

test('countdownTone separates normal, urgent (<= 5 minutes) and expired', () => {
  assert.equal(countdownTone(null), 'none');
  assert.equal(countdownTone(6 * 60_000), 'normal');
  assert.equal(countdownTone(5 * 60_000), 'urgent');
  assert.equal(countdownTone(1), 'urgent');
  assert.equal(countdownTone(0), 'expired');
});
