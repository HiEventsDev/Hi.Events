/* eslint-disable lingui/no-unlocalized-strings */
import {Helmet} from "react-helmet-async";
import {Event} from "../../../types";
import {eventCoverImageUrl, eventHomepageUrl, organizerHomepageUrl} from "../../../utilites/urlHelper.ts";
import {summariseEventLocations} from "../../../utilites/effectiveLocation.ts";
import {eventMetaDescription} from "../../../utilites/eventMeta.ts";
import {htmlSafeJsonStringify} from "../../../utilites/safeScriptJson.js";
import {useGetEventLineupPublic} from "../../../queries/useGetEventLineupPublic.ts";
import {eventStructuredData, structuredPlace} from "../../../utilites/eventStructuredData.ts";
import {lineupStructuredData} from "../../../utilites/lineupStructuredData.ts";

interface EventDocumentHeadProps {
    event: Event;
}

export const EventDocumentHead = ({event}: EventDocumentHeadProps) => {
    const {data: lineup} = useGetEventLineupPublic(event.id);
    const eventSettings = event.settings;
    const title = (eventSettings?.seo_title ?? event.title) + ' | ' + event.organizer?.name;
    const keywords = eventSettings?.seo_keywords;
    const image = eventCoverImageUrl(event);
    const url = eventHomepageUrl(event);
    const description = eventMetaDescription(event);

    const locationSummary = summariseEventLocations(event);
    const eventPlace = locationSummary.kind === 'single' ? structuredPlace(locationSummary.eventLocation) : null;

    const structuredData = eventStructuredData(
        event,
        {
            url,
            organizerUrl: event.organizer ? organizerHomepageUrl(event.organizer) : undefined,
            // Not the fallback above: it names one date, which would be wrong for the others.
            description: eventSettings?.seo_description ?? event.description_preview,
            keywords,
            image,
        },
        lineupStructuredData(event, lineup, url, eventPlace ?? undefined),
    );

    return (
        <Helmet>
            <title>{event.status === 'DRAFT' ? 'DRAFT - ' + title : title}</title>
            <meta name="description" content={description}/>
            {keywords && <meta name="keywords" content={keywords}/>}
            <meta property="og:title" content={title}/>
            <meta property="og:description" content={description}/>
            {image && <meta property="og:image" content={image}/>}
            {url && <meta property="og:url" content={url}/>}
            <meta property="og:type" content="website"/>
            <meta name="author" content={event.organizer?.name}/>

            <meta name="twitter:title" content={title}/>
            <meta name="twitter:description" content={description}/>
            {image && <meta name="twitter:image" content={image}/>}
            <meta name="twitter:card" content="summary_large_image"/>

            <meta name="robots" content={eventSettings?.allow_search_engine_indexing === false ? "noindex, nofollow" : "index, follow"}/>

            <link rel="canonical" href={url}/>

            {structuredData.length > 0 && <script type="application/ld+json">
                {htmlSafeJsonStringify(structuredData.length === 1 ? structuredData[0] : structuredData)}
            </script>}
        </Helmet>
    );
}
