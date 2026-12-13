import {useMutation, useQueryClient} from "@tanstack/react-query";
import {adminClient} from "../api/admin.client";
import {IdParam} from "../types";
import {GET_ADMIN_SPAM_ORGANIZERS_QUERY_KEY} from "../queries/useGetAdminSpamOrganizers";

export const useApproveSpamOrganizer = () => {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (organizerId: IdParam) => adminClient.approveSpamOrganizer(organizerId),
        onSuccess: () => {
            queryClient.invalidateQueries({queryKey: GET_ADMIN_SPAM_ORGANIZERS_QUERY_KEY});
        },
    });
};
