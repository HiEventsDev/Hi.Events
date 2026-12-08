import {api} from "./client";
import {publicApi} from "./public-client";
import {GenericDataResponse, IdParam} from "../types";

export type EventCategoryTerminology = 'TICKETS' | 'CLASSES' | 'REGISTRATIONS' | 'BOOKINGS' | 'PASSES';

export interface PublicEventCategory {
    key: string;
    name: string;
    emoji: string | null;
    terminology: EventCategoryTerminology;
}

export interface AdminEventCategory extends PublicEventCategory {
    id: IdParam;
    sort_order: number;
    is_active: boolean;
}

export interface UpsertEventCategoryData {
    key?: string;
    name: string;
    emoji?: string | null;
    terminology: EventCategoryTerminology;
    sort_order?: number | null;
    is_active: boolean;
}

export const eventCategoryClient = {
    public: async () => {
        const response = await publicApi.get<GenericDataResponse<PublicEventCategory[]>>('event-categories');
        return response.data;
    },

    all: async () => {
        const response = await api.get<GenericDataResponse<AdminEventCategory[]>>('admin/event-categories');
        return response.data;
    },

    create: async (data: UpsertEventCategoryData) => {
        const response = await api.post<GenericDataResponse<AdminEventCategory>>('admin/event-categories', data);
        return response.data;
    },

    update: async (id: IdParam, data: UpsertEventCategoryData) => {
        const response = await api.put<GenericDataResponse<AdminEventCategory>>(`admin/event-categories/${id}`, data);
        return response.data;
    },

    delete: async (id: IdParam) => {
        const response = await api.delete(`admin/event-categories/${id}`);
        return response.data;
    },
};
