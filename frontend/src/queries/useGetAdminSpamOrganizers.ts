import {useQuery} from "@tanstack/react-query";
import {adminClient, GetAllAdminSpamEventsParams} from "../api/admin.client";

export const GET_ADMIN_SPAM_ORGANIZERS_QUERY_KEY = ['admin', 'spam-organizers'];

export const useGetAdminSpamOrganizers = (params: GetAllAdminSpamEventsParams = {}) => {
    return useQuery({
        queryKey: [...GET_ADMIN_SPAM_ORGANIZERS_QUERY_KEY, params],
        queryFn: () => adminClient.getAllAdminSpamOrganizers(params),
    });
};
