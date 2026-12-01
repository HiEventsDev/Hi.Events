import {useMutation, useQueryClient} from "@tanstack/react-query";
import {featureTipClient, FeatureTipKey} from "../api/feature-tip.client";
import {GET_EVENT_FEATURE_TIP_QUERY_KEY} from "../queries/useGetEventFeatureTip";

export const useDismissFeatureTip = () => {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (tip: FeatureTipKey) => featureTipClient.dismiss(tip),
        onMutate: async () => {
            await queryClient.cancelQueries({queryKey: [GET_EVENT_FEATURE_TIP_QUERY_KEY]});
            queryClient.setQueriesData({queryKey: [GET_EVENT_FEATURE_TIP_QUERY_KEY]}, null);
        },
    });
};
