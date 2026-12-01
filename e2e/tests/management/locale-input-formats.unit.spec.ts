import { expect, test } from '@playwright/test';
import { getDecimalSeparator } from '../../../frontend/src/utilites/numberFormat';
import { localeFormats } from '../../../frontend/src/utilites/dateLocales';

test.describe('locale input formats', () => {
  test('number inputs use the decimal separator of the locale', () => {
    expect(getDecimalSeparator('en')).toBe('.');
    expect(getDecimalSeparator('de')).toBe(',');
    expect(getDecimalSeparator('pt-br')).toBe(',');
    expect(getDecimalSeparator('sv')).toBe(',');
    expect(getDecimalSeparator('ja')).toBe('.');
  });

  test('the German date time picker uses the 24-hour clock', () => {
    expect(localeFormats.de.dateTimePicker).toBe('D. MMM YYYY HH:mm');
  });
});
