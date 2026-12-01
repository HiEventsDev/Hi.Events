import { test, expect } from '../../fixtures';
import { createCompletedOrder, createLiveEventWithProduct } from '../../api/factory';
import { FeatureTipCard } from '../../pages/feature-tip.page';
import { IS_SAAS_MODE } from '../../utils/env';

test.describe('feature tips', () => {
  test('a live event shows one tip that can be dismissed and then turned off', async ({ freshAccount }) => {
    test.skip(!IS_SAAS_MODE, 'Feature tips only show on Hi.Events Cloud');

    const event = await createLiveEventWithProduct(freshAccount.api, { organizerId: freshAccount.organizerId });
    const page = await freshAccount.newAuthedPage();
    const tip = new FeatureTipCard(page);
    await tip.openEventDashboard(event.eventId);

    await expect(tip.card()).toContainText('Sell tickets on your own website');

    await tip.dismiss();
    await expect(tip.card()).toHaveCount(0);
    await expect(tip.acknowledgement()).toContainText('save the next tip for another day');

    await tip.turnOffTips();
    await expect(tip.status()).toContainText('Tips are off');

    await page.goto('/settings/profile');
    await expect(page.getByTestId('profile-show-feature-tips')).not.toBeChecked();
  });

  test('the tip action opens the feature and the tip does not come back', async ({ freshAccount }) => {
    test.skip(!IS_SAAS_MODE, 'Feature tips only show on Hi.Events Cloud');

    const event = await createLiveEventWithProduct(freshAccount.api, { organizerId: freshAccount.organizerId });
    const page = await freshAccount.newAuthedPage();
    const tip = new FeatureTipCard(page);
    await tip.openEventDashboard(event.eventId);

    await tip.openFeature();
    await expect(page).toHaveURL(new RegExp(`/manage/event/${event.eventId}/widget`));
    await expect(tip.card()).toHaveCount(0);

    await page.reload();
    await page.waitForLoadState('networkidle');
    await expect(tip.card()).toHaveCount(0);
  });

  test('a tip goes away once the feature is used another way', async ({ freshAccount }) => {
    test.skip(!IS_SAAS_MODE, 'Feature tips only show on Hi.Events Cloud');

    const event = await createLiveEventWithProduct(freshAccount.api, { organizerId: freshAccount.organizerId });
    const page = await freshAccount.newAuthedPage();
    const tip = new FeatureTipCard(page);
    await tip.openEventDashboard(event.eventId);
    await expect(tip.card()).toContainText('Sell tickets on your own website');

    await freshAccount.api.createEventWidget(event.eventId, { name: 'Homepage', type: 'TICKETS', settings: {} });
    await page.getByRole('navigation', { name: 'Main navigation' }).getByRole('link', { name: 'Orders' }).click();

    await expect(page).toHaveURL(new RegExp(`/manage/event/${event.eventId}/orders`));
    await expect(tip.card()).toHaveCount(0);
  });

  test('the waitlist tip opens the sold-out ticket on its waitlist setting', async ({ freshAccount, publicApi }) => {
    test.skip(!IS_SAAS_MODE, 'Feature tips only show on Hi.Events Cloud');

    const event = await createLiveEventWithProduct(freshAccount.api, {
      organizerId: freshAccount.organizerId,
      productTitle: 'Early Bird',
      quantityAvailable: 4,
    });
    await createCompletedOrder(publicApi, event, { quantity: 4 });

    const page = await freshAccount.newAuthedPage();
    const tip = new FeatureTipCard(page);
    await tip.openEventDashboard(event.eventId);
    await expect(tip.card()).toContainText('Early Bird is sold out');

    await tip.openFeature();

    await expect(page).toHaveURL(new RegExp(`/manage/event/${event.eventId}/products$`));
    await expect(page.getByRole('dialog').getByRole('switch', { name: 'Enable Waitlist' })).toBeVisible();
  });

  test('self-hosted installs never show tips', async ({ freshAccount }) => {
    test.skip(IS_SAAS_MODE, 'Covers the self-hosted build');

    const event = await createLiveEventWithProduct(freshAccount.api, { organizerId: freshAccount.organizerId });
    const page = await freshAccount.newAuthedPage();
    const tip = new FeatureTipCard(page);
    await tip.openEventDashboard(event.eventId);

    await expect(tip.card()).toHaveCount(0);
  });
});
