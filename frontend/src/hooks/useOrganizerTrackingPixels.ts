import {useEffect, useMemo} from 'react';
import {useLocation} from 'react-router';
import {TrackingPixelConfig} from '../types';
import {cleanup, initializeTrackingPixels, pixelConsentCategory, reportUrlChange, trackPageView} from '../utilites/trackingPixels';
import {useCookieConsent} from './useCookieConsent';

interface UseOrganizerTrackingPixelsReturn {
    pixelsReady: boolean;
    withheldProviders: string[];
}

export function useOrganizerTrackingPixels(
    trackingPixels: TrackingPixelConfig[] | undefined
): UseOrganizerTrackingPixelsReturn {
    const prefs = useCookieConsent();
    const {pathname} = useLocation();

    const allowedKey = JSON.stringify((trackingPixels ?? []).filter((pixel) => {
        const category = pixelConsentCategory[pixel.provider];
        return pixel.enabled && category !== undefined && !!prefs?.[category];
    }));
    const allowed = useMemo<TrackingPixelConfig[]>(() => JSON.parse(allowedKey), [allowedKey]);

    useEffect(() => {
        if (allowed.length === 0) return;

        initializeTrackingPixels(allowed);
        const timer = setTimeout(() => trackPageView(), 100);

        return () => {
            clearTimeout(timer);
            cleanup();
        };
    }, [allowed]);

    useEffect(() => {
        reportUrlChange();
    }, [pathname]);

    const withheldProviders = prefs === undefined
        ? []
        : (trackingPixels ?? [])
            .filter((pixel) => pixel.enabled && !allowed.some(({provider}) => provider === pixel.provider))
            .map(({provider}) => provider);

    return {pixelsReady: allowed.length > 0, withheldProviders};
}
