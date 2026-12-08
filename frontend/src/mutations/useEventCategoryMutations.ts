import {useMutation, useQueryClient} from "@tanstack/react-query";
import {eventCategoryClient, UpsertEventCategoryData} from "../api/event-category.client";
import {GET_ADMIN_EVENT_CATEGORIES_QUERY_KEY, GET_EVENT_CATEGORIES_QUERY_KEY} from "../queries/useGetEventCategories";
import {IdParam} from "../types";

const useInvalidate = () => {
    const queryClient = useQueryClient();
    return () => {
        queryClient.invalidateQueries({queryKey: GET_ADMIN_EVENT_CATEGORIES_QUERY_KEY});
        queryClient.invalidateQueries({queryKey: GET_EVENT_CATEGORIES_QUERY_KEY});
    };
};

export const useCreateEventCategory = () => {
    const invalidate = useInvalidate();
    return useMutation({
        mutationFn: (data: UpsertEventCategoryData) => eventCategoryClient.create(data),
        onSuccess: invalidate,
    });
};

export const useUpdateEventCategory = () => {
    const invalidate = useInvalidate();
    return useMutation({
        mutationFn: ({id, data}: { id: IdParam, data: UpsertEventCategoryData }) => eventCategoryClient.update(id, data),
        onSuccess: invalidate,
    });
};

export const useDeleteEventCategory = () => {
    const invalidate = useInvalidate();
    return useMutation({
        mutationFn: (id: IdParam) => eventCategoryClient.delete(id),
        onSuccess: invalidate,
    });
};
