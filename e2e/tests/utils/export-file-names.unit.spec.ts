import { readdirSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { expect, test } from '@playwright/test';

const localesDir = fileURLToPath(new URL('../../../frontend/src/locales/', import.meta.url));

const exportFileNames = (catalog: string): [string, string][] =>
  [...readFileSync(`${localesDir}${catalog}`, 'utf8').matchAll(/^msgctxt "Export file name"\nmsgid "(.*)"\nmsgstr "(.*)"$/gm)]
    .map(([, name, translation]) => [name, translation]);

test.describe('export file names', () => {
  const catalogs = readdirSync(localesDir).filter(file => file.endsWith('.po'));
  const names = exportFileNames('en.po').map(([name]) => name).sort();

  test('the English catalog has them', () => {
    expect(names).toContain('attendees');
  });

  for (const catalog of catalogs) {
    test(`${catalog} only has file names that are safe on every system`, () => {
      const translated = exportFileNames(catalog);

      expect(translated.map(([name]) => name).sort()).toEqual(names);
      expect(translated.filter(([, translation]) => !/^[a-z0-9_-]*$/.test(translation))).toEqual([]);
    });
  }
});
