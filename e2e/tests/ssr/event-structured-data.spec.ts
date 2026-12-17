import type { APIRequestContext } from '@playwright/test';
import { expect, test } from '../../fixtures';
import { createFreshOrganizer, createLiveEventWithProduct, createRecurringLiveEvent } from '../../api/factory';
import { uniqueName } from '../../utils/unique';

type JsonLd = Record<string, any>;

const theatre = {
  name: 'Abbey Theatre',
  structured_address: { address_line_1: '26 Abbey Street', city: 'Dublin', country: 'IE' },
};

const structuredData = async (request: APIRequestContext, event: { eventId: number; slug: string }): Promise<JsonLd[]> => {
  const html = await (await request.get(`/event/${event.eventId}/${event.slug}`)).text();
  const blocks = [...html.matchAll(/<script[^>]*application\/ld\+json[^>]*>(.*?)<\/script>/gs)].map(([, json]) => JSON.parse(json));

  return blocks.flat();
};

test.describe('event structured data', () => {
  test("an event at one of the organizer's saved locations is described with that address", async ({ request, api }) => {
    const organizer = await createFreshOrganizer(api);
    const event = await createLiveEventWithProduct(api, {
      organizerId: organizer.id,
      price: 20,
      startDate: '2035-07-01T18:00:00Z',
      timezone: 'Europe/Dublin',
      currency: 'EUR',
    });
    const location = await api.createOrganizerLocation(organizer.id, theatre);
    await api.setEventLocation(event.eventId, location.id);

    const [data, ...others] = await structuredData(request, event);

    expect(others).toEqual([]);
    expect(data).toMatchObject({
      '@type': 'Event',
      name: event.title,
      startDate: expect.stringMatching(/^2035-07-01T\d{2}:00:00\+01:00$/),
      location: {
        '@type': 'Place',
        name: 'Abbey Theatre',
        address: { '@type': 'PostalAddress', streetAddress: '26 Abbey Street', addressLocality: 'Dublin', addressCountry: 'IE' },
      },
      offers: [{ '@type': 'Offer', price: 20, priceCurrency: 'EUR', availability: 'https://schema.org/InStock' }],
    });
  });

  test('a ticket is offered at the price buyers pay, fees included', async ({ request, api }) => {
    const { id: accountId } = await api.getAccount();
    const organizer = await createFreshOrganizer(api);
    const fee = await api.createTaxOrFee(accountId, {
      name: 'Booking fee',
      type: 'FEE',
      calculation_type: 'PERCENTAGE',
      rate: 10,
      is_active: true,
      is_default: false,
    });
    const event = await createLiveEventWithProduct(api, { organizerId: organizer.id, price: 20, taxIds: [fee.id] });
    const location = await api.createOrganizerLocation(organizer.id, theatre);
    await api.setEventLocation(event.eventId, location.id);

    const [data] = await structuredData(request, event);

    expect(data.offers[0].price).toBe(22);
  });

  test('each loaded date of a recurring event is described on its own', async ({ request, api }) => {
    const organizer = await createFreshOrganizer(api);
    const event = await createRecurringLiveEvent(api, organizer.id, { count: 3 });
    const location = await api.createOrganizerLocation(organizer.id, theatre);
    await api.setEventLocation(event.eventId, location.id);

    const data = await structuredData(request, event);

    // The page loads the dates of one month, starting with the month of the next date.
    const dates = event.occurrences.map(({ start_date }) => new Date(`${start_date.replace(' ', 'T').replace(/Z?$/, 'Z')}`).getTime()).sort();
    const month = new Date(dates[0]).getUTCMonth();

    expect(data.map(({ startDate }) => new Date(startDate).getTime())).toEqual(dates.filter(date => new Date(date).getUTCMonth() === month));
    expect(new Set(data.map(({ url }) => url)).size).toBe(data.length);
  });

  test('each schedule item of a recurring event is described with the date it takes place on', async ({ request, api }) => {
    const organizer = await createFreshOrganizer(api);
    const event = await createRecurringLiveEvent(api, organizer.id, { count: 3 });
    const [first] = event.occurrences.map(({ start_date }) => start_date.slice(0, 10)).sort();
    const nextDay = new Date(Date.parse(`${first}T00:00:00Z`) + 86_400_000).toISOString().slice(0, 10);
    const during = uniqueName('During the first date');
    const between = uniqueName('Between dates');
    await api.importLineup(event.eventId, {
      people: [{ name: during }, { name: between }],
      slots: [
        { starts_at: `${first} 19:30:00`, ends_at: `${first} 20:30:00`, people: [during] },
        { starts_at: `${nextDay} 10:00:00`, ends_at: `${nextDay} 11:00:00`, people: [between] },
      ],
    });

    const data = await structuredData(request, event);
    const sessions = data.map(({ subEvent }) => (subEvent ?? []).map(({ name }: JsonLd) => name));

    expect(data[0].startDate).toMatch(new RegExp(`^${first}T19:00:00`));
    expect(sessions[0]).toEqual([during]);
    expect(sessions.slice(1).flat()).toEqual([]);
  });

  test("an event without an address has no location, not even the organizer's own address", async ({ request, api }) => {
    const organizer = await createFreshOrganizer(api);
    const office = await api.createOrganizerLocation(organizer.id, theatre);
    await api.setOrganizerLocation(organizer.id, office.id);
    const event = await createLiveEventWithProduct(api, { organizerId: organizer.id });

    const [data, ...others] = await structuredData(request, event);

    expect(others).toEqual([]);
    expect(data).toMatchObject({ '@type': 'Event', name: event.title });
    expect(data).not.toHaveProperty('location');
  });
});
