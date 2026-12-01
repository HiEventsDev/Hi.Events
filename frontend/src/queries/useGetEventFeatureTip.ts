import {useQuery} from "@tanstack/react-query";
import {featureTipClient} from "../api/feature-tip.client";
import {IdParam} from "../types";

export const GET_EVENT_FEATURE_TIP_QUERY_KEY = 'getEventFeatureTip';

export const useGetEventFeatureTip = (eventId: IdParam, enabled: boolean) => {
    return useQuery({
        queryKey: [GET_EVENT_FEATURE_TIP_QUERY_KEY, String(eventId)],
        queryFn: async () => {
            const {data} = await featureTipClient.forEvent(eventId);
            return data;
        },
        enabled: enabled && !!eventId,
        staleTime: 10 * 60 * 1000,
        refetchOnWindowFocus: false,
        retry: false,
    });
};
