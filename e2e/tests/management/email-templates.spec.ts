import { test, expect } from '../../fixtures';
import { EmailTemplatePage } from '../../pages/email-template.page';
import { CheckoutPage } from '../../pages/checkout.page';
import { createDraftEvent, createFreshOrganizer, createLiveEventWithFreeTicket } from '../../api/factory';
import { uniqueName, uniqueEmail } from '../../utils/unique';

test.describe('email templates', () => {

  test('an organizer creates an event-level order confirmation template', async ({ authedPage, api, account }) => {
    const event = await createDraftEvent(api, account.organizerId);
    const subject = uniqueName('Event Subject');
    const body = uniqueName('Event body copy');

    const templates = new EmailTemplatePage(authedPage);
    await templates.gotoEventTemplates(event.eventId);
    await templates.openCreateEditor('Order Confirmation');

    await expect(templates.subjectInput()).not.toHaveValue('');
    await templates.fillEditor(subject, body);
    await templates.saveTemplate();

    const card = templates.templateCard('Order Confirmation');
    await expect(card.getByText(subject)).toBeVisible();
    await expect(card.getByText('Active', { exact: true })).toBeVisible();
  });

  test('the template preview renders the saved subject and body', async ({ authedPage, api, account }) => {
    const event = await createDraftEvent(api, account.organizerId);
    const subject = uniqueName('Preview Subject');
    const bodyText = uniqueName('Preview body copy');
    await api.createEventEmailTemplate(event.eventId, {
      template_type: 'order_confirmation',
      subject,
      body: `<p>${bodyText}</p>`,
      ctaLabel: 'View Order',
    });

    const templates = new EmailTemplatePage(authedPage);
    await templates.gotoEventTemplates(event.eventId);
    await templates.openEditEditor('Order Confirmation');

    await expect(templates.subjectInput()).toHaveValue(subject);
    await templates.openPreviewTab();

    await expect(templates.editorDialog().getByText(subject, { exact: true })).toBeVisible();
    await expect(templates.previewBody()).toContainText(bodyText);
  });

  test('an organizer deletes an event-level template and the card resets', async ({ authedPage, api, account }) => {
    const event = await createDraftEvent(api, account.organizerId);
    const subject = uniqueName('Doomed Subject');
    await api.createEventEmailTemplate(event.eventId, {
      template_type: 'order_confirmation',
      subject,
      body: '<p>To be deleted</p>',
      ctaLabel: 'View Order',
    });

    const templates = new EmailTemplatePage(authedPage);
    await templates.gotoEventTemplates(event.eventId);

    const card = templates.templateCard('Order Confirmation');
    await expect(card.getByText(subject)).toBeVisible();

    await templates.deleteTemplate('Order Confirmation');

    await expect(card.getByTestId('email-template-create-button')).toBeVisible();
    await expect(card.getByText(subject)).toHaveCount(0);
  });

  test('an organizer creates an organizer-level attendee ticket template', async ({ authedPage, api }) => {
    const organizer = await createFreshOrganizer(api);
    const subject = uniqueName('Org Subject');
    const body = uniqueName('Org body copy');

    const templates = new EmailTemplatePage(authedPage);
    await templates.gotoOrganizerTemplates(organizer.id);
    await templates.openCreateEditor('Attendee Ticket');

    await expect(templates.subjectInput()).not.toHaveValue('');
    await templates.fillEditor(subject, body);
    await templates.saveTemplate();

    const card = templates.templateCard('Attendee Ticket');
    await expect(card.getByText(subject)).toBeVisible();
    await expect(card.getByText('Active', { exact: true })).toBeVisible();
  });
  test('an organizer creates, previews, and edits a new order notification template', async ({ authedPage, api, account }) => {
    const event = await createDraftEvent(api, account.organizerId);
    const subject = uniqueName('New order notification');
    const body = 'Commande de {{ order.first_name }}: {{ order.email }}';
    const templates = new EmailTemplatePage(authedPage);
    await templates.gotoEventTemplates(event.eventId);
    await templates.openCreateEditor('New Order Notification');

    await expect(templates.subjectInput()).not.toHaveValue('');
    await expect(templates.editorDialog().getByLabel('Button Label')).toHaveValue('View Order');
    await templates.fillEditor(subject, body);
    await templates.openPreviewTab();
    await expect(templates.previewBody()).toContainText('Commande de John: john@example.com');
    await expect(templates.previewBody().getByRole('link', { name: 'View Order' })).toHaveAttribute('href', /\/manage\/event\/123\/orders#order-456$/);
    await templates.saveTemplate();
    await expect(templates.templateCard('New Order Notification').getByText(subject)).toBeVisible();

    await templates.openEditEditor('New Order Notification');
    const updatedSubject = uniqueName('Updated notification');
    await templates.fillEditor(updatedSubject, 'Texte modifié');
    await templates.saveTemplate();
    await expect(templates.templateCard('New Order Notification').getByText(updatedSubject)).toBeVisible();
    await authedPage.reload();
    await expect(templates.templateCard('New Order Notification').getByText(updatedSubject)).toBeVisible();
  });

  test('an organizer creates a default new order notification for their events', async ({ authedPage, api }) => {
    const organizer = await createFreshOrganizer(api);
    const subject = uniqueName('Organizer notification');
    const templates = new EmailTemplatePage(authedPage);
    await templates.gotoOrganizerTemplates(organizer.id);
    await templates.openCreateEditor('New Order Notification');
    await expect(templates.subjectInput()).not.toHaveValue('');
    await templates.fillEditor(subject, 'A new order was placed');
    await templates.saveTemplate();
    await expect(templates.templateCard('New Order Notification').getByText(subject)).toBeVisible();
  });

  test('a completed order sends the customized notification to the organizer', async ({ page, api, mailpit }) => {
    const organizerEmail = uniqueEmail('notification');
    const organizer = await api.createOrganizer(uniqueName('Notification organizer'), { email: organizerEmail });
    const event = await createLiveEventWithFreeTicket(api, organizer.id);
    const subject = uniqueName('Commande reçue');
    await api.updateEventSettings(event.eventId, { notify_organizer_of_new_orders: true });
    await api.createEventEmailTemplate(event.eventId, {
      template_type: 'organizer_order_notification',
      subject,
      body: '<p>Commande de {{ order.first_name }} {{ order.last_name }}: {{ order.email }}</p>',
      ctaLabel: 'Voir la commande',
    });
    const buyer = { firstName: 'Buyer', lastName: 'One', email: uniqueEmail('buyer') };
    const checkout = new CheckoutPage(page);
    await checkout.gotoPublicEvent(event.eventId, event.slug);
    await checkout.setFirstProductQuantity(1);
    await checkout.continueToCheckout();
    await checkout.fillOrderDetails(buyer);
    await checkout.fillFirstAttendee(buyer);
    await checkout.completeFreeOrder();

    const summary = await mailpit.waitForMessage(organizerEmail, { subjectContains: subject });
    const message = await mailpit.getMessage(summary.ID);
    expect(message.Text).toContain(`Commande de Buyer One: ${buyer.email}`);
    expect(await mailpit.getLinks(summary.ID)).toEqual(expect.arrayContaining([
      expect.stringMatching(new RegExp(`/manage/event/${event.eventId}/orders#order-`)),
    ]));
  });

});
