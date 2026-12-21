import assert from 'node:assert/strict';
import test from 'node:test';
import { isNotFoundError } from '../src/lib/lookupState.mjs';

test('only an ApiError with HTTP 404 counts as not found', () => {
  const notFound = Object.assign(new Error('Kode pendaftaran atau nomor WhatsApp tidak ditemukan.'), {
    name: 'ApiError',
    status: 404,
  });
  const serverError = Object.assign(new Error('Layanan sedang mengalami kendala.'), {
    name: 'ApiError',
    status: 500,
  });

  assert.equal(isNotFoundError(notFound), true);
  assert.equal(isNotFoundError(serverError), false);
  assert.equal(isNotFoundError(new Error('Tidak dapat terhubung ke layanan.')), false);
  assert.equal(isNotFoundError(null), false);
});
