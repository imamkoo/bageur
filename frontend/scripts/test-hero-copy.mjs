import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

const files = ['HomeAside.tsx', 'HomeHero.tsx'];

for (const file of files) {
  test(`${file} keeps "Al Quran" on one line`, () => {
    const content = readFileSync(new URL(`../src/components/${file}`, import.meta.url), 'utf-8');

    assert.doesNotMatch(content, /Al Quran/, '"Al Quran" must not contain a breakable space');
    assert.match(content, /Al&nbsp;Quran/, 'use a non-breaking space between "Al" and "Quran"');
  });
}
