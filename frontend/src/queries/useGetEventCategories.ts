import {useQuery} from "@tanstack/react-query";
import {eventCategoryClient} from "../api/event-category.client";

export const GET_EVENT_CATEGORIES_QUERY_KEY = ['event-categories'];
export const GET_ADMIN_EVENT_CATEGORIES_QUERY_KEY = ['admin', 'event-categories'];

export const useGetEventCategories = () => {
    return useQuery({
        queryKey: GET_EVENT_CATEGORIES_QUERY_KEY,
        queryFn: () => eventCategoryClient.public(),
        staleTime: 60 * 1000,
    });
};

export const useGetAdminEventCategories = () => {
    return useQuery({
        queryKey: GET_ADMIN_EVENT_CATEGORIES_QUERY_KEY,
        queryFn: () => eventCategoryClient.all(),
    });
};
