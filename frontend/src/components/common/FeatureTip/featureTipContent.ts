import {plural, t} from "@lingui/macro";
import {FeatureTip} from "../../../api/feature-tip.client.ts";
import {IdParam} from "../../../types.ts";

export interface FeatureTipContent {
    illustration: string;
    title: string;
    body: string;
    actionLabel: string;
    path: string;
}

const doorsOpen = (days: number) => {
    if (days === 0) {
        return t`Doors open today`;
    }

    if (days === 1) {
        return t`Doors open tomorrow`;
    }

    return plural(days, {one: 'Doors open in # day', other: 'Doors open in # days'});
};

const waitlistTitle = (productName?: string | null, percentSold?: number | null) => {
    if (!productName || percentSold === null || percentSold === undefined) {
        return t`One of your dates is filling up`;
    }

    if (percentSold >= 100) {
        return t`${productName} is sold out`;
    }

    return t`${productName} is ${percentSold}% sold`;
};

export const getFeatureTipContent = ({tip, context}: FeatureTip, eventId: IdParam): FeatureTipContent | null => {
    const eventPath = `/manage/event/${eventId}`;

    switch (tip) {
        case 'WAITLIST':
            return {
                illustration: '/blank-slate/waitlist.svg',
                title: waitlistTitle(context.product_name, context.percent_sold),
                body: t`Nice problem to have. Turn on the waitlist so people can queue for a spot instead of leaving empty-handed.`,
                actionLabel: t`Turn on the waitlist`,
                path: context.product_id ? `${eventPath}/products#waitlist-${context.product_id}` : `${eventPath}/products`,
            };
        case 'CHECK_IN_LIST':
            return {
                illustration: '/blank-slate/check-in-lists.svg',
                title: doorsOpen(context.days_until_start ?? 0),
                body: t`Share a check-in list with your door team. They scan tickets with their phone camera, no account needed.`,
                actionLabel: t`Open check-in lists`,
                path: `${eventPath}/check-in`,
            };
        case 'REMINDER_MESSAGE': {
            const daysToGo = context.days_until_start ?? 0;

            return {
                illustration: '/blank-slate/messages.svg',
                title: plural(daysToGo, {one: '# day to go', other: '# days to go'}),
                body: t`A quick reminder the day before cuts no-shows. Write it now and schedule it to send itself.`,
                actionLabel: t`Schedule a reminder`,
                path: `${eventPath}/messages`,
            };
        }
        case 'TICKET_RESALE':
            return {
                illustration: '/blank-slate/attendees.svg',
                title: t`Plans change. Tickets can too.`,
                body: t`Let attendees pass a ticket to a friend, or resell it through your event page. The seller is refunded automatically.`,
                actionLabel: t`Set up transfers`,
                path: `${eventPath}/resale`,
            };
        case 'AUDIENCE': {
            const eventCount = context.event_count ?? 2;

            return {
                illustration: '/blank-slate/audience-overview.svg',
                title: plural(eventCount, {one: '# event in. Meet your regulars.', other: '# events in. Meet your regulars.'}),
                body: t`Audience gathers every buyer from every event into one list, so you can email the people most likely to come back.`,
                actionLabel: t`Open Audience`,
                path: `/manage/organizer/${context.organizer_id}/audience`,
            };
        }
        case 'EMBED':
            return {
                illustration: '/blank-slate/events.svg',
                title: t`Sell tickets on your own website`,
                body: t`Drop a ticket widget, a buy button or your lineup into any site. It takes about two minutes.`,
                actionLabel: t`Create an embed`,
                path: `${eventPath}/widget`,
            };
        case 'AFFILIATES':
            return {
                illustration: '/blank-slate/affiliates.svg',
                title: t`Who's selling your tickets?`,
                body: t`Give each promoter, partner or channel its own tracking link and see exactly what each one brings in.`,
                actionLabel: t`Add a tracking link`,
                path: `${eventPath}/affiliates`,
            };
        case 'HIDDEN_TICKETS':
            return {
                illustration: '/blank-slate/promo-codes.svg',
                title: t`Psst. Secret tickets.`,
                body: t`Hide a ticket until someone enters a promo code. Handy for VIPs, crew or early access.`,
                actionLabel: t`Set up a hidden ticket`,
                path: `${eventPath}/products`,
            };
        case 'SEQUENTIAL_TIERS': {
            const productName = context.product_name ?? '';
            const tierCount = context.tier_count ?? 0;

            return {
                illustration: '/blank-slate/tickets.svg',
                title: t`Let your tiers release themselves`,
                body: t`${productName} has ${tierCount} price tiers. Turn on sequential release and each one opens as the last sells out.`,
                actionLabel: t`Open your tickets`,
                path: `${eventPath}/products`,
            };
        }
        case 'ADDONS':
            return {
                illustration: '/blank-slate/orders.svg',
                title: t`Sell more than the ticket`,
                body: t`Offer merch, parking or drink tokens as add-ons, right in checkout.`,
                actionLabel: t`Create an add-on`,
                path: `${eventPath}/products`,
            };
        default:
            return null;
    }
};
