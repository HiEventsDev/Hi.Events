import {useEffect, useRef, useState} from "react";
import {Link, useLocation} from "react-router";
import {CloseButton, UnstyledButton} from "@mantine/core";
import {IconArrowRight} from "@tabler/icons-react";
import {t, Trans} from "@lingui/macro";
import {FeatureTip as FeatureTipData, FeatureTipKey} from "../../../api/feature-tip.client.ts";
import {useGetEventFeatureTip} from "../../../queries/useGetEventFeatureTip.ts";
import {useDismissFeatureTip} from "../../../mutations/useDismissFeatureTip.ts";
import {useUpdateMe} from "../../../mutations/useUpdateMe.ts";
import {useGetMe} from "../../../queries/useGetMe.ts";
import {useGetAccount} from "../../../queries/useGetAccount.ts";
import {useAccess} from "../../../hooks/useAccess.ts";
import {IdParam} from "../../../types.ts";
import {getFeatureTipContent} from "./featureTipContent.ts";
import classes from "./FeatureTip.module.scss";

type Phase = 'tip' | 'acknowledged' | 'turnedOff' | 'gone';

const ACKNOWLEDGED_VISIBLE_MS = 7000;
const TURNED_OFF_VISIBLE_MS = 6000;

export const EventFeatureTip = ({eventId}: { eventId: IdParam }) => {
    const {data: me} = useGetMe();
    const {data: account} = useGetAccount();
    const {isReadOnly} = useAccess();

    const isEligible = !!account?.is_saas_mode_enabled
        && !!me
        && me.show_feature_tips !== false
        && !me.is_impersonating
        && !isReadOnly;

    const {data: tip, refetch} = useGetEventFeatureTip(eventId, isEligible);
    const [phase, setPhase] = useState<Phase>('tip');
    const [shownTipKey, setShownTipKey] = useState<FeatureTipKey | null>(null);
    const {pathname} = useLocation();
    const lastPathname = useRef(pathname);
    const isTipVisible = !!tip && phase === 'tip' && (shownTipKey === null || tip.tip === shownTipKey);

    useEffect(() => {
        if (tip && shownTipKey === null) {
            setShownTipKey(tip.tip);
        }
    }, [tip, shownTipKey]);

    useEffect(() => {
        if (lastPathname.current === pathname) {
            return;
        }

        lastPathname.current = pathname;

        if (isTipVisible) {
            refetch();
        }
    }, [pathname, isTipVisible, refetch]);

    useEffect(() => {
        if (phase !== 'acknowledged' && phase !== 'turnedOff') {
            return;
        }

        const timeout = window.setTimeout(
            () => setPhase('gone'),
            phase === 'acknowledged' ? ACKNOWLEDGED_VISIBLE_MS : TURNED_OFF_VISIBLE_MS,
        );

        return () => window.clearTimeout(timeout);
    }, [phase]);

    const dismissMutation = useDismissFeatureTip();
    const updateMeMutation = useUpdateMe();

    const handleDismiss = (featureTip: FeatureTipData) => {
        setPhase('acknowledged');
        dismissMutation.mutate(featureTip.tip);
    };

    const handleOpen = (featureTip: FeatureTipData) => {
        setPhase('gone');
        dismissMutation.mutate(featureTip.tip);
    };

    const handleTurnOff = () => {
        setPhase('turnedOff');
        updateMeMutation.mutate({userData: {show_feature_tips: false}});
    };

    if (phase === 'acknowledged') {
        return (
            <div className={classes.note} role="status" data-testid="feature-tip-acknowledged" data-sidebar-pinned>
                <span>{t`Got it. We'll save the next tip for another day.`}</span>
                <UnstyledButton
                    className={classes.noteAction}
                    onClick={handleTurnOff}
                    data-testid="feature-tip-turn-off"
                >
                    {t`Turn off tips`}
                </UnstyledButton>
            </div>
        );
    }

    if (phase === 'turnedOff') {
        return (
            <div className={classes.note} role="status" data-sidebar-pinned>
                <span>
                    <Trans>Tips are off. You can turn them back on in your <Link to="/settings/profile" className={classes.noteLink}>profile</Link>.</Trans>
                </span>
            </div>
        );
    }

    const content = tip && isTipVisible ? getFeatureTipContent(tip, eventId) : null;

    if (!tip || !content) {
        return null;
    }

    return (
        <aside className={classes.card} aria-label={t`Tip`} data-testid="feature-tip" data-sidebar-pinned>
            <CloseButton
                className={classes.close}
                size="sm"
                iconSize={14}
                onClick={() => handleDismiss(tip)}
                aria-label={t`Dismiss tip`}
                data-testid="feature-tip-dismiss"
            />
            <div className={classes.illustration} aria-hidden="true">
                <img src={content.illustration} alt="" width={240} height={240}/>
            </div>
            <h4 className={classes.title}>{content.title}</h4>
            <p className={classes.body}>{content.body}</p>
            <Link
                to={content.path}
                className={classes.action}
                onClick={() => handleOpen(tip)}
                data-testid="feature-tip-action"
            >
                {content.actionLabel}
                <IconArrowRight size={14} stroke={2.2}/>
            </Link>
        </aside>
    );
};
