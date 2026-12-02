import {CloseButton} from "@mantine/core";
import {IconSparkles} from "@tabler/icons-react";
import {t} from "@lingui/macro";
import classNames from "classnames";
import {AgentPluginButtons} from "./AgentPluginButtons.tsx";
import {AgentHintPlacement, useAgentHint} from "./useAgentHint.ts";
import classes from "./AgentHint.module.scss";

interface AgentHintProps {
    placement: AgentHintPlacement;
    title: string;
    description: string;
    className?: string;
}

export const AgentHint = ({placement, title, description, className}: AgentHintProps) => {
    const {isVisible, dismiss} = useAgentHint(placement);

    if (!isVisible) {
        return null;
    }

    return (
        <div className={classNames(classes.root, className)}>
            <aside className={classes.hint} aria-label={t`AI assistant tip`} data-testid={`agent-hint-${placement}`}>
                <span className={classes.icon} aria-hidden="true">
                    <IconSparkles size={16} stroke={1.8}/>
                </span>
                <div className={classes.text}>
                    <p className={classes.title}>{title}</p>
                    <p className={classes.description}>{description}</p>
                </div>
                <AgentPluginButtons className={classes.actions} testIdPrefix={`agent-hint-${placement}`}/>
                <CloseButton
                    className={classes.close}
                    size="sm"
                    iconSize={14}
                    onClick={dismiss}
                    aria-label={t`Dismiss tip`}
                    data-testid={`agent-hint-${placement}-dismiss`}
                />
            </aside>
        </div>
    );
};
