import {Event} from "../../../types.ts";
import {Badge} from "@mantine/core";
import {t} from "@lingui/macro";

interface EventLifecycleStatusLabelProps {
    event: Event;
    showLifecycleStatus?: boolean;
}

export const EventStatusBadge = ({event, showLifecycleStatus = true}: EventLifecycleStatusLabelProps) => {
    const getLifecycleStatus = (() => {
        switch (event.lifecycle_status) {
            case 'ENDED':
                return t`Ended`;
            case 'UPCOMING':
                return t`Upcoming`;
            case 'ONGOING':
                return t`Ongoing`;
            default:
                return undefined;
        }
    })();

    const statusLabel = (() => {
        switch (event.status) {
            case 'PENDING_MANUAL_REVIEW':
                return t`PENDING REVIEW`;
            case 'LIVE':
                return t`Live`;
            case 'DRAFT':
                return t`Draft`;
            case 'ARCHIVED':
                return t`Archived`;
            default:
                return event.status;
        }
    })();

    return (
        <>
            <Badge
                variant={'outline'}
                color={event?.status === 'LIVE' ? 'green' : (event?.status === 'DRAFT' || event?.status === 'PENDING_MANUAL_REVIEW') ? 'orange' : 'gray'}
                size="sm"
            >
                {statusLabel} {showLifecycleStatus && (
                <>
                    &bull; {getLifecycleStatus}
                </>
            )}
            </Badge>
        </>
    );
}
