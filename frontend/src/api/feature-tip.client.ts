import {api} from "./client";
import {GenericDataResponse, IdParam} from "../types";

export type FeatureTipKey =
    | 'WAITLIST'
    | 'CHECK_IN_LIST'
    | 'REMINDER_MESSAGE'
    | 'TICKET_RESALE'
    | 'AUDIENCE'
    | 'EMBED'
    | 'AFFILIATES'
    | 'HIDDEN_TICKETS'
    | 'SEQUENTIAL_TIERS'
    | 'ADDONS';

export interface FeatureTipContext {
    product_id?: number | null;
    product_name?: string | null;
    percent_sold?: number | null;
    days_until_start?: number;
    tier_count?: number;
    organizer_id?: number;
    event_count?: number;
}

export interface FeatureTip {
    tip: FeatureTipKey;
    context: FeatureTipContext;
}

export const featureTipClient = {
    forEvent: async (eventId: IdParam) => {
        const response = await api.get<GenericDataResponse<FeatureTip | null>>(`events/${encodeURIComponent(String(eventId))}/feature-tip`);
        return response.data;
    },

    dismiss: async (tip: FeatureTipKey) => {
        await api.post(`feature-tips/${encodeURIComponent(tip)}/dismiss`);
    },
};
