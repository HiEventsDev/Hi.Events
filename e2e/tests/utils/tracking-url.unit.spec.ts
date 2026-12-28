import { expect, test } from '@playwright/test';
import { isOrderUrl, trackingUrl } from '../../../frontend/src/utilites/trackingPixels/trackingUrl';

test('an order page is reported without its order id or payment parameters', () => {
  expect(trackingUrl('https://app.test/checkout/7/o_abc123/summary?payment_intent_client_secret=s&session_identifier=t#x'))
    .toBe('https://app.test/checkout/7/summary');
  expect(trackingUrl('https://app.test/checkout/7/o_abc123')).toBe('https://app.test/checkout/7');
});

test('campaign parameters survive on order pages', () => {
  expect(trackingUrl('https://app.test/checkout/7/o_abc123/details?utm_source=meta&fbclid=c&session_identifier=t'))
    .toBe('https://app.test/checkout/7/details?utm_source=meta&fbclid=c');
});

test('other pages and an empty referrer are left alone', () => {
  const eventUrl = 'https://app.test/event/7/my-event?utm_source=meta&aff=x';
  expect(trackingUrl(eventUrl)).toBe(eventUrl);
  expect(trackingUrl('')).toBe('');
  expect(isOrderUrl(eventUrl)).toBe(false);
  expect(isOrderUrl('https://app.test/checkout/7/o_abc123/payment')).toBe(true);
});
