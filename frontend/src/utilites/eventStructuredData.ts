/* eslint-disable lingui/no-unlocalized-strings */
import dayjs from "dayjs";
import timezone from "dayjs/plugin/timezone";
import utc from "dayjs/plugin/utc";
import {Event, EventLocation, EventOccurrence, EventOccurrenceStatus, LocationType, Product, ProductPrice} from "../types.ts";
import {formatAddress} from "./addressUtilities.ts";
import {resolveEventLocation} from "./effectiveLocation.ts";

dayjs.extend(utc);
dayjs.extend(timezone);

const MAX_DATES = 50;

type JsonLd = Record<string, unknown>;
type EventDate = Pick<EventOccurrence, 'id' | 'start_date' | 'end_date' | 'status' | 'is_past' | 'event_location'>;

interface EventPage {
    url: string;
    organizerUrl?: string;
    description?: string | null;
    keywords?: string | null;
    image?: string;
}

/** Leaves out empty fields: search engines report a null or an empty object as an error. */
const compact = (data: JsonLd): JsonLd => Object.fromEntries(
    Object.entries(data).filter(([, value]) => value != null && value !== '' && !(Array.isArray(value) && value.length === 0)),
);

/** Local time with its UTC offset, such as 2027-01-13T19:00:00-03:00. */
const localTime = (date: string | Date | null | undefined, tz: string) =>
    date ? dayjs.utc(date).tz(tz).format() : undefined;

export const structuredPlace = (eventLocation: EventLocation | null): JsonLd | null => {
    const address = eventLocation?.location?.structured_address;
    if (eventLocation?.type !== LocationType.InPerson || !address || !formatAddress(address)) {
        return null;
    }
    const {latitude, longitude} = eventLocation.location ?? {};

    return compact({
        "@type": "Place",
        name: eventLocation.location?.name || address.venue_name || formatAddress(address),
        address: compact({
            "@type": "PostalAddress",
            streetAddress: [address.address_line_1, address.address_line_2].filter(Boolean).join(', '),
            addressLocality: address.city,
            addressRegion: address.state_or_region,
            postalCode: address.zip_or_postal_code,
            addressCountry: address.country,
        }),
        geo: latitude != null && longitude != null
            ? {"@type": "GeoCoordinates", latitude, longitude}
            : null,
    });
};

/** What a buyer pays, fees and taxes included. On a seat map, the cheapest zone. */
const finalPrice = (price: ProductPrice): number => {
    const zones = Object.values(price.band_prices ?? {});
    return zones.length > 0 ? Math.min(...zones) : Number(price.price_including_taxes_and_fees ?? price.price);
};

const availability = (product: Product, price: ProductPrice, date: EventDate) => {
    if (date.status === EventOccurrenceStatus.SOLD_OUT || product.is_sold_out || price.is_sold_out) {
        return "https://schema.org/SoldOut";
    }
    if (product.is_before_sale_start_date || price.is_before_sale_start_date) {
        return "https://schema.org/PreOrder";
    }
    return product.is_available === false || price.is_available === false
        ? "https://schema.org/SoldOut"
        : "https://schema.org/InStock";
};

const offersFor = (event: Event, date: EventDate, url: string) =>
    (event.product_categories ?? [])
        .flatMap(category => category.products ?? [])
        // Merchandise and extras don't get anyone in.
        .filter(product => product.product_type === 'TICKET' && !product.is_hidden && !product.is_addon_only)
        .flatMap(product => (product.prices ?? [])
            .filter(price => !price.is_hidden)
            .map(price => compact({
                "@type": "Offer",
                name: [product.title, price.label].filter(Boolean).join(' · '),
                url,
                price: finalPrice(price),
                priceCurrency: event.currency,
                availability: availability(product, price, date),
                validFrom: localTime(price.sale_start_date ?? product.sale_start_date, event.timezone),
            })));

/**
 * The schedule items that take place during a date. Items belong to the event rather than to one of its dates,
 * so in a series each one goes to the date it falls on. A date without an end lasts until the end of its day.
 */
const subEventsDuring = (subEvent: unknown, date: EventDate, tz: string): unknown[] => {
    if (!Array.isArray(subEvent)) {
        return [];
    }
    const start = dayjs.utc(date.start_date);
    const end = date.end_date ? dayjs.utc(date.end_date) : start.tz(tz).endOf('day');

    return subEvent.filter(({startDate}: {startDate?: string}) => {
        const time = dayjs(startDate);
        return time.isValid() && !time.isBefore(start) && !time.isAfter(end);
    });
};

/** The dates to describe: those still to come, or the ones that were, once the event is over. */
const datesOf = (event: Event): EventDate[] => {
    const dates = event.occurrences ?? [];
    if (dates.length === 0) {
        return event.start_date ? [{start_date: event.start_date, end_date: event.end_date}] : [];
    }
    const upcoming = dates.filter(date => !date.is_past);
    return (upcoming.length > 0 ? upcoming : dates).slice(0, MAX_DATES);
};

/**
 * schema.org data for an event page: one `Event` per date, as Google asks for a series, each with its own address.
 * A date without an address has no `location`, rather than an empty one: Google needs it for event results,
 * but the rest, such as the lineup, still describes the event.
 * https://developers.google.com/search/docs/appearance/structured-data/event
 */
export const eventStructuredData = (
    event: Event,
    page: EventPage,
    lineup: {performer?: unknown; subEvent?: unknown} = {},
): JsonLd[] => {
    const dates = datesOf(event);

    return dates.flatMap(date => {
        const eventLocation = resolveEventLocation(event, date as EventOccurrence);
        const isOnline = eventLocation?.type === LocationType.Online;
        const url = dates.length > 1 && date.id ? `${page.url}?occurrence_id=${date.id}` : page.url;
        const location = isOnline ? {"@type": "VirtualLocation", url} : structuredPlace(eventLocation);

        return [compact({
            "@context": "https://schema.org",
            "@type": "Event",
            name: event.title,
            startDate: localTime(date.start_date, event.timezone),
            endDate: localTime(date.end_date, event.timezone),
            eventStatus: date.status === EventOccurrenceStatus.CANCELLED
                ? "https://schema.org/EventCancelled"
                : "https://schema.org/EventScheduled",
            eventAttendanceMode: isOnline
                ? "https://schema.org/OnlineEventAttendanceMode"
                : "https://schema.org/OfflineEventAttendanceMode",
            location,
            image: page.image ? [page.image] : null,
            description: page.description,
            keywords: page.keywords,
            url,
            organizer: event.organizer
                ? compact({
                    "@type": "Organization",
                    name: event.organizer.name,
                    url: event.organizer.website || page.organizerUrl,
                })
                : null,
            offers: offersFor(event, date, url),
            performer: lineup.performer,
            subEvent: dates.length === 1 ? lineup.subEvent : subEventsDuring(lineup.subEvent, date, event.timezone),
        })];
    });
};
