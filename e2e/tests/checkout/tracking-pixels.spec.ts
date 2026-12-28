import type { Page } from '@playwright/test';
import { test, expect } from '../../fixtures';
import { CheckoutPage } from '../../pages/checkout.page';
import type { ApiClient } from '../../api/api-client';
import {
  createAwaitingOfflineOrder,
  createCompletedOrder,
  createCompletedPaidOrder,
  createLiveEventWithProduct,
} from '../../api/factory';
import { noStoredConsent } from '../../utils/consent';
import { facebookEvents, googleEvents, recordPixelCalls } from '../../utils/trackingPixels';

const enablePixels = (api: ApiClient, organizerId: number) => api.updateOrganizerSettings(organizerId, {
  tracking_consent_acknowledged: true,
  tracking_pixels: [
    { provider: 'facebook_pixel', pixel_id: '123456789012345', enabled: true },
    { provider: 'google_analytics_4', pixel_id: 'G-ABCDEF1234', enabled: true },
  ],
});

const openSummary = async (page: Page, eventId: number, orderShortId: string) => {
  await page.goto(`/checkout/${eventId}/${orderShortId}/summary`);
  await page.waitForLoadState('networkidle');
};

test.describe('organizer tracking pixels', () => {
  test('a paid order is one Purchase with its total and an order-stable id @smoke', async ({ page, browser, api, publicApi, account }) => {
    await enablePixels(api, account.organizerId);
    const event = await createLiveEventWithProduct(api, { organizerId: account.organizerId, price: 25, currency: 'AUD' });
    const order = await createCompletedPaidOrder(api, publicApi, event, { quantity: 2 });

    const calls = await recordPixelCalls(page);
    await openSummary(page, event.eventId, order.orderShortId);

    await expect.poll(() => facebookEvents(calls, 'Purchase').length).toBe(1);
    const [purchase] = facebookEvents(calls, 'Purchase');
    expect(purchase.args[2]).toMatchObject({ value: order.totalGross, currency: 'AUD' });
    const { eventID } = purchase.args[3] as { eventID: string };
    expect(eventID).toBeTruthy();
    expect(googleEvents(calls, 'purchase')).toHaveLength(1);

    const laterVisit = await page.context().newPage();
    const laterCalls = await recordPixelCalls(laterVisit);
    await openSummary(laterVisit, event.eventId, order.orderShortId);
    await expect.poll(() => facebookEvents(laterCalls, 'PageView').length).toBeGreaterThan(0);
    expect(facebookEvents(laterCalls, 'Purchase')).toHaveLength(0);
    expect(googleEvents(laterCalls, 'purchase')).toHaveLength(0);

    const otherDevice = await browser.newContext({
      ignoreHTTPSErrors: true,
      storageState: { cookies: (await page.context().cookies()).filter(({ name }) => name === 'hi_cookie_consent'), origins: [] },
    });
    const otherPage = await otherDevice.newPage();
    const otherCalls = await recordPixelCalls(otherPage);
    await otherPage.goto(page.url());
    await expect.poll(() => facebookEvents(otherCalls, 'Purchase').length).toBe(1);
    expect(facebookEvents(otherCalls, 'Purchase')[0].args[3]).toEqual({ eventID });
    await otherDevice.close();

    expect(JSON.stringify([calls, laterCalls, otherCalls].map((list) => list.map(({ args, provider, url }) => ({
      args,
      url: provider === 'facebook' ? url : null,
    }))))).not.toContain(order.orderShortId);
  });

  test('an order awaiting offline payment is not a purchase', async ({ page, api, publicApi, account }) => {
    await enablePixels(api, account.organizerId);
    const event = await createLiveEventWithProduct(api, { organizerId: account.organizerId, price: 25 });
    const order = await createAwaitingOfflineOrder(api, publicApi, event);

    const calls = await recordPixelCalls(page);
    await openSummary(page, event.eventId, order.orderShortId);

    await expect.poll(() => facebookEvents(calls, 'PageView').length).toBeGreaterThan(0);
    expect(facebookEvents(calls, 'Purchase')).toHaveLength(0);
    expect(googleEvents(calls, 'purchase')).toHaveLength(0);
  });

  test('a free order is not a Facebook purchase', async ({ page, api, publicApi, account }) => {
    await enablePixels(api, account.organizerId);
    const event = await createLiveEventWithProduct(api, { organizerId: account.organizerId, price: 0 });
    const order = await createCompletedOrder(publicApi, event);

    const calls = await recordPixelCalls(page);
    await openSummary(page, event.eventId, order.orderShortId);

    await expect.poll(() => facebookEvents(calls, 'PageView').length).toBeGreaterThan(0);
    await expect.poll(() => googleEvents(calls, 'purchase').length).toBe(1);
    expect(facebookEvents(calls, 'Purchase')).toHaveLength(0);
  });

  test('a refunded order is not a purchase', async ({ page, api, publicApi, account }) => {
    await enablePixels(api, account.organizerId);
    const event = await createLiveEventWithProduct(api, { organizerId: account.organizerId, price: 25 });
    const order = await createCompletedPaidOrder(api, publicApi, event);

    const calls = await recordPixelCalls(page);
    await page.route(`**/public/events/${event.eventId}/order/${order.orderShortId}?**`, async (route) => {
      const response = await route.fetch();
      const body = await response.json();
      body.data.refund_status = 'REFUNDED';
      await route.fulfill({ response, json: body });
    });
    await openSummary(page, event.eventId, order.orderShortId);

    await expect.poll(() => facebookEvents(calls, 'PageView').length).toBeGreaterThan(0);
    expect(facebookEvents(calls, 'Purchase')).toHaveLength(0);
  });

  test('checkout reports the reserved total and never the order link', async ({ page, api, account }) => {
    await enablePixels(api, account.organizerId);
    const event = await createLiveEventWithProduct(api, { organizerId: account.organizerId, price: 25, currency: 'AUD' });

    const calls = await recordPixelCalls(page);
    const checkout = new CheckoutPage(page);
    await checkout.gotoPublicEvent(event.eventId, event.slug);
    await expect.poll(() => facebookEvents(calls, 'ViewContent').length).toBe(1);
    const viewed = facebookEvents(calls, 'ViewContent')[0].args[2] as Record<string, unknown>;
    expect(viewed.value).toBeUndefined();
    expect(viewed.currency).toBeUndefined();

    await checkout.setFirstProductQuantity(2);
    await checkout.continueToCheckout();
    await expect.poll(() => facebookEvents(calls, 'InitiateCheckout').length).toBeGreaterThan(0);
    const started = facebookEvents(calls, 'InitiateCheckout')[0].args[2] as { value: number; currency: string };
    expect(started.currency).toBe('AUD');
    expect(started.value).toBeGreaterThanOrEqual(50);

    const orderShortId = new URL(page.url()).pathname.split('/')[3];
    const sentUrls = calls.filter(({ provider }) => provider === 'facebook').map(({ url }) => url);
    expect(sentUrls.join('\n')).not.toContain(orderShortId);
    expect(JSON.stringify(calls.map(({ args }) => args))).not.toContain(orderShortId);
    const googleConfig = calls.filter(({ provider, args }) => provider === 'google' && args[0] === 'config').at(-1);
    expect((googleConfig?.args[2] as { page_location?: string }).page_location).toContain(`/checkout/${event.eventId}/details`);
  });

  test.describe('before consent', () => {
    test.use({ storageState: noStoredConsent });

    test('a purchase made before consent is not sent afterwards', async ({ page, api, publicApi, account }) => {
      await enablePixels(api, account.organizerId);
      const event = await createLiveEventWithProduct(api, { organizerId: account.organizerId, price: 25 });
      const order = await createCompletedPaidOrder(api, publicApi, event);

      const calls = await recordPixelCalls(page);
      await openSummary(page, event.eventId, order.orderShortId);
      const banner = page.getByRole('dialog', { name: 'Cookie settings' });
      await expect(banner).toBeVisible();
      expect(calls.filter(({ provider }) => provider === 'facebook')).toHaveLength(0);

      await banner.getByTestId('cookie-consent-accept-all').click();
      await expect.poll(() => facebookEvents(calls, 'PageView').length).toBeGreaterThan(0);
      expect(facebookEvents(calls, 'Purchase')).toHaveLength(0);
      expect(googleEvents(calls, 'purchase')).toHaveLength(0);
    });
  });
});
