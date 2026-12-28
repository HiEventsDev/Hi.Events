export type {TrackingPixelConfig} from '../../types';

export interface PageViewData {
    url: string;
    title: string;
    referrer?: string;
}

export interface TrackingEventData {
    eventName: string;
    value?: number;
    currency?: string;
    contentName?: string;
    contentId?: string | number;
    transactionId?: string;
    [key: string]: unknown;
}

export interface TrackingPixelPlugin {
    name: string;
    ignoresFreePurchases?: boolean;
    initialize(pixelId: string): void;
    pageView(data: PageViewData): void;
    urlChanged?(url: string): void;
    trackEvent(data: TrackingEventData): void;
    cleanup?(): void;
}
