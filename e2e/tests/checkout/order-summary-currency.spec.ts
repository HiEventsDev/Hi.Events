import { test, expect } from '../../fixtures';
import { CheckoutPage } from '../../pages/checkout.page';
import { createLiveEventWithProduct } from '../../api/factory';

const cases = [
  { locale: 'es-ES', currency: 'ARS', total: /^\d[\d.]*,\d{2}\sARS\s?$/ },
  { locale: 'en-US', currency: 'CHF', total: /^CHF\s\d[\d,]*\.\d{2}\s?$/ },
  { locale: 'en-US', currency: 'USD', total: /^\$\d[\d,]*\.\d{2}\s?USD$/ },
];

test.describe('order summary currency', () => {
  for (const { locale, currency, total } of cases) {
    test.describe(`${currency} in ${locale}`, () => {
      test.use({ locale });

      test('the total names the currency once', async ({ page, api, account }) => {
        const event = await createLiveEventWithProduct(api, {
          organizerId: account.organizerId,
          price: 25,
          currency,
        });

        const checkout = new CheckoutPage(page);
        await checkout.gotoPublicEvent(event.eventId, event.slug);
        await checkout.setFirstProductQuantity(1);
        await checkout.continueToCheckout();

        const summary = page.getByTestId('inline-order-summary');
        await expect(summary.locator('[class*="headerTotal"]')).toHaveText(total);
        await expect(summary.locator('[class*="totalsFinalValue"]')).toHaveText(total);
      });
    });
  }
});
