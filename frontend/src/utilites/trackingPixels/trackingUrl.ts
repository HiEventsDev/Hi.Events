const ORDER_PATH_PATTERN = /^\/checkout\/([^/]+)\/[^/]+(?:\/([^/]+))?/;
const CAMPAIGN_PARAM_PATTERN = /^(utm_\w+|fbclid|gclid|gbraid|wbraid|ttclid)$/;

export const isOrderUrl = (href: string): boolean => ORDER_PATH_PATTERN.test(new URL(href).pathname);

export const trackingUrl = (href: string): string => {
    if (!href) return href;

    const url = new URL(href);
    const order = url.pathname.match(ORDER_PATH_PATTERN);
    if (!order) return href;

    const [, eventId, step] = order;
    const campaign = new URLSearchParams([...url.searchParams].filter(([name]) => CAMPAIGN_PARAM_PATTERN.test(name))).toString();

    return `${url.origin}/checkout/${eventId}${step ? `/${step}` : ''}${campaign ? `?${campaign}` : ''}`;
};
