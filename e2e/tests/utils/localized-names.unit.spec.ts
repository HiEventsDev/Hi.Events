import { readFileSync } from 'node:fs';
import { register } from 'node:module';
import { expect, test } from '@playwright/test';

const i18n = { locale: 'en' };
(globalThis as Record<string, unknown>).localizedNamesI18n = i18n;

const moduleUrl = (source: string): string => `data:text/javascript,${encodeURIComponent(source)}`;
const countries = readFileSync(new URL('../../../frontend/data/countries.json', import.meta.url), 'utf8');
const stubs = {
  '@lingui/core': moduleUrl('export const i18n = globalThis.localizedNamesI18n;'),
  '@lingui/macro': moduleUrl('export const t = (strings) => strings[0];'),
  'embedLocale.ts': moduleUrl('export const resolveClientEmbedLocale = () => null;'),
  'countries.json': moduleUrl(`export default ${countries};`),
};

register(moduleUrl(
  `const stubs = ${JSON.stringify(stubs)};
  export async function resolve(specifier, context, next) {
    const stub = stubs[specifier] ?? stubs[specifier.split('/').pop()];
    return stub ? { url: stub, shortCircuit: true } : next(specifier, context);
  }`,
));

const load = (locale: string) => {
  i18n.locale = locale;

  return import('../../../frontend/src/utilites/localizedNames');
};

const labelOf = (options: { value: string; label: string }[], value: string) => options.find(option => option.value === value)?.label;

test.describe('localized currency and country names', () => {
  test('names are in the active language', async () => {
    const english = await load('en');
    expect(labelOf(english.getCurrencyOptions(), 'USD')).toBe('US Dollar');
    expect(labelOf(english.getCountryOptions(), 'DE')).toBe('Germany');

    const spanish = await load('es');
    expect(labelOf(spanish.getCurrencyOptions(), 'USD')).toBe('dólar estadounidense');
    expect(labelOf(spanish.getCountryOptions(), 'DE')).toBe('Alemania');
  });

  test('the Swedish catalog, named "se", gets Swedish names', async () => {
    const { getCountryOptions } = await load('se');

    expect(labelOf(getCountryOptions(), 'DE')).toBe('Tyskland');
  });

  test('options keep every code and are sorted by the translated name', async () => {
    const codes = (await load('en')).getCurrencyOptions().map(option => option.value).sort();
    const options = (await load('es')).getCurrencyOptions();
    const labels = options.map(option => option.label);

    expect(options.map(option => option.value).sort()).toEqual(codes);
    expect(labels).toEqual([...labels].sort((a, b) => a.localeCompare(b, 'es')));
  });

  test('every option has a name', async () => {
    const { getCurrencyOptions, getCountryOptions } = await load('es');

    expect(getCurrencyOptions().filter(option => !option.label)).toEqual([]);
    expect(getCountryOptions().filter(option => option.value && !option.label)).toEqual([]);
  });
});
