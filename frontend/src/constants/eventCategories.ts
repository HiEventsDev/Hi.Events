import {useGetEventCategories} from "../queries/useGetEventCategories.ts";

export interface EventCategoryOption {
    id: string;
    name: string;
    emoji: string;
}

/**
 * Event categories are stored in the database and managed by the instance admin.
 */
export const useEventCategories = (): EventCategoryOption[] => {
    const {data} = useGetEventCategories();

    return (data?.data ?? []).map((category) => ({
        id: category.key,
        name: category.name,
        emoji: category.emoji ?? '',
    }));
};
