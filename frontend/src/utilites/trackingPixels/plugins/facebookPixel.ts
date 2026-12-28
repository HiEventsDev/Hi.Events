import {TrackingPixelPlugin, PageViewData, TrackingEventData} from '../types';
import {isOrderUrl, trackingUrl} from '../trackingUrl';

declare global {
    interface Window {
        fbq?: (...args: any[]) => void;
        _fbq?: unknown;
    }
}

const FRAME_PATH = '/pixel-frame.html';

let frame: HTMLIFrameElement | null = null;
let callsAwaitingFrame: unknown[][] | null = null;

function fbq(...args: unknown[]) {
    if (typeof window === 'undefined') return;
    if (callsAwaitingFrame) {
        callsAwaitingFrame.push(args);
        return;
    }
    const target = frame ? frame.contentWindow : window;
    target?.fbq?.(...args);
}

function installPixel(target: Window, pixelId: string, trackNavigation: boolean) {
    const f = target as any;
    const n = (f.fbq = function (...args: unknown[]) {
        if (n.callMethod) {
            n.callMethod(...args);
        } else {
            n.queue.push(args);
        }
    }) as any;
    if (!f._fbq) f._fbq = n;
    n.push = n;
    n.loaded = true;
    n.version = '2.0';
    n.queue = [] as unknown[];
    n.callMethod = undefined;
    n.disablePushState = !trackNavigation;

    const script = target.document.createElement('script');
    script.async = true;
    script.src = 'https://connect.facebook.net/en_US/fbevents.js';
    script.dataset.trackingPixel = 'facebook';
    target.document.head.appendChild(script);

    f.fbq('init', pixelId);
}

function installPixelInFrame(pixelId: string) {
    const pixelFrame = document.createElement('iframe');
    pixelFrame.src = FRAME_PATH;
    pixelFrame.hidden = true;
    pixelFrame.referrerPolicy = 'no-referrer';
    pixelFrame.setAttribute('aria-hidden', 'true');
    pixelFrame.addEventListener('load', () => {
        const target = pixelFrame.contentWindow;
        if (frame !== pixelFrame || !target) return;

        const calls = callsAwaitingFrame ?? [];
        callsAwaitingFrame = null;
        target.history.replaceState(null, '', trackingUrl(window.location.href));
        installPixel(target, pixelId, true);
        calls.forEach((args) => fbq(...args));
    }, {once: true});

    frame = pixelFrame;
    callsAwaitingFrame = [];
    document.body.appendChild(pixelFrame);
}

export const facebookPixelPlugin: TrackingPixelPlugin = {
    name: 'facebook_pixel',
    ignoresFreePurchases: true,

    initialize(pixelId: string) {
        if (typeof window === 'undefined' || window.fbq || frame) return;

        if (isOrderUrl(window.location.href)) {
            installPixelInFrame(pixelId);
        } else {
            installPixel(window, pixelId, false);
        }
    },

    pageView(_data: PageViewData) {
        fbq('track', 'PageView');
    },

    urlChanged(url: string) {
        if (!frame || callsAwaitingFrame) return;
        frame.contentWindow?.history.replaceState(null, '', url);
    },

    trackEvent(data: TrackingEventData) {
        const eventMap: Record<string, string> = {
            'ViewContent': 'ViewContent',
            'InitiateCheckout': 'InitiateCheckout',
            'Purchase': 'Purchase',
        };
        const fbEvent = eventMap[data.eventName] || data.eventName;
        const hasAmount = !!data.value && !!data.currency;
        fbq('track', fbEvent, {
            ...(hasAmount ? {value: data.value, currency: data.currency} : {}),
            content_name: data.contentName,
            content_ids: data.contentId ? [String(data.contentId)] : undefined,
        }, ...(data.transactionId ? [{eventID: data.transactionId}] : []));
    },

    cleanup() {
        frame?.remove();
        frame = null;
        callsAwaitingFrame = null;
        document.querySelectorAll('script[data-tracking-pixel="facebook"]').forEach(el => el.remove());
        delete (window as any).fbq;
        delete (window as any)._fbq;
    },
};
