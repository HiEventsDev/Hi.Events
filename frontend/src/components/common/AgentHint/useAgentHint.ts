import {useCallback, useSyncExternalStore} from "react";
import {useGetAccount} from "../../../queries/useGetAccount.ts";
import {useGetMe} from "../../../queries/useGetMe.ts";
import {useGetOAuthConnections} from "../../../queries/useGetOAuthConnections.ts";

export type AgentHintPlacement = 'create-event' | 'create-ticket' | 'reports';

const storageKey = (placement: AgentHintPlacement) => `hi-agent-hint-dismissed:${placement}`;
const listeners = new Set<() => void>();
const dismissedThisSession = new Set<AgentHintPlacement>();

const subscribe = (listener: () => void) => {
    listeners.add(listener);
    window.addEventListener('storage', listener);

    return () => {
        listeners.delete(listener);
        window.removeEventListener('storage', listener);
    };
};

const readDismissed = (placement: AgentHintPlacement) => {
    if (dismissedThisSession.has(placement)) {
        return true;
    }

    try {
        return window.localStorage.getItem(storageKey(placement)) !== null;
    } catch {
        return false;
    }
};

const persistDismissal = (placement: AgentHintPlacement) => {
    try {
        window.localStorage.setItem(storageKey(placement), new Date().toISOString());
        return true;
    } catch {
        return false;
    }
};

export const useIsHiEventsCloud = () => {
    const {data: account} = useGetAccount();

    return !!account?.is_hi_events_cloud;
};

export const useAgentHint = (placement: AgentHintPlacement) => {
    const isCloud = useIsHiEventsCloud();
    const {data: me} = useGetMe();
    const wantsHints = isCloud && !!me && me.show_feature_tips !== false && !me.is_impersonating;
    const {data: connections, isSuccess: connectionsLoaded} = useGetOAuthConnections(wantsHints);

    const isDismissed = useSyncExternalStore(
        subscribe,
        () => readDismissed(placement),
        () => true,
    );

    const dismiss = useCallback(() => {
        dismissedThisSession.add(placement);
        persistDismissal(placement);
        listeners.forEach(listener => listener());
    }, [placement]);

    return {
        isVisible: wantsHints && connectionsLoaded && (connections ?? []).length === 0 && !isDismissed,
        dismiss,
    };
};
