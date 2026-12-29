import { test, expect } from '../../fixtures';
import { createCompletedPaidOrder, createEventWithAttendee, createFreshOrganizer, createLiveEventWithFreeTicket, createLiveEventWithProduct } from '../../api/factory';
import { AttendeePage } from '../../pages/attendee.page';
import { ProductCreatePage } from '../../pages/product-create.page';
import { BASE_URL } from '../../utils/env';

test.describe('the dashboard in Spanish', () => {
  test.beforeEach(async ({ authedPage }) => {
    await authedPage.context().addCookies([{ name: 'locale', value: 'es', url: BASE_URL }]);
  });

  test('the promo code hint reads as one sentence around its link', async ({ authedPage, api, account }) => {
    const event = await createLiveEventWithFreeTicket(api, account.organizerId);
    const products = new ProductCreatePage(authedPage);

    await products.goto(event.eventId);
    await authedPage.getByTestId('product-create-button').click();
    await authedPage.getByRole('menuitem').first().click();
    await products.openLedgerRow('access');

    const dialog = authedPage.getByRole('dialog');
    await expect(dialog.getByText('Puedes crear un código promocional para este producto en la página de códigos promocionales', { exact: true })).toBeVisible();
    await expect(dialog.getByRole('link', { name: 'página de códigos promocionales' })).toHaveAttribute('href', /\/promo-codes$/);
  });

  test('exports get a Spanish file name', async ({ authedPage, api, account }) => {
    const event = await createEventWithAttendee(api, account.organizerId);

    await new AttendeePage(authedPage).goto(event.eventId);
    const [download] = await Promise.all([
      authedPage.waitForEvent('download'),
      authedPage.getByRole('button', { name: 'Exportar' }).click(),
    ]);

    expect(download.suggestedFilename()).toBe('asistentes.xlsx');
  });

  test('the text editor controls and currency names are translated', async ({ authedPage, account }) => {
    await authedPage.goto(`/manage/organizer/${account.organizerId}/settings/basic`);

    await expect(authedPage.getByRole('button', { name: 'Negrita' })).toBeVisible();
    await expect(authedPage.getByRole('button', { name: 'Cursiva' })).toBeVisible();
    await expect(authedPage.locator('#organizer-basic-currency')).toHaveValue('dólar estadounidense');
  });

  test('the sales chart tooltip names the metric', async ({ authedPage, api, publicApi }) => {
    const organizer = await createFreshOrganizer(api);
    await createCompletedPaidOrder(api, publicApi, await createLiveEventWithProduct(api, { organizerId: organizer.id, price: 25 }));
    await authedPage.goto(`/manage/organizer/${organizer.id}/dashboard`);

    const chart = authedPage.locator('.recharts-surface').first();
    await chart.scrollIntoViewIfNeeded();
    await chart.hover();

    const tooltip = authedPage.locator('.recharts-tooltip-wrapper').first();
    await expect(tooltip).toContainText('Ventas brutas');
    await expect(tooltip).not.toContainText('value');
  });
});
