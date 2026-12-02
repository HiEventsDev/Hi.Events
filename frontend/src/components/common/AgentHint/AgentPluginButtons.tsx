import {Button} from "@mantine/core";
import {IconBrandOpenai} from "@tabler/icons-react";
import {t} from "@lingui/macro";
import classNames from "classnames";
import {ClaudeIcon} from "./ClaudeIcon.tsx";
import {CHATGPT_PLUGIN_URL, CLAUDE_PLUGIN_URL} from "./agentPlugins.ts";
import classes from "./AgentHint.module.scss";

interface AgentPluginButtonsProps {
    size?: 'xs' | 'sm';
    className?: string;
    testIdPrefix: string;
}

export const AgentPluginButtons = ({size = 'xs', className, testIdPrefix}: AgentPluginButtonsProps) => (
    <div className={classNames(classes.buttons, className)}>
        <Button
            component="a"
            href={CLAUDE_PLUGIN_URL}
            target="_blank"
            rel="noopener noreferrer"
            variant="default"
            size={size}
            leftSection={<ClaudeIcon size={size === 'xs' ? 14 : 16}/>}
            aria-label={t`Add Hi.Events to Claude (opens in a new tab)`}
            className={classes.button}
            data-testid={`${testIdPrefix}-claude`}
        >
            Claude
        </Button>
        <Button
            component="a"
            href={CHATGPT_PLUGIN_URL}
            target="_blank"
            rel="noopener noreferrer"
            variant="default"
            size={size}
            leftSection={<IconBrandOpenai size={size === 'xs' ? 15 : 17} stroke={1.6}/>}
            aria-label={t`Add Hi.Events to ChatGPT (opens in a new tab)`}
            className={classes.button}
            data-testid={`${testIdPrefix}-chatgpt`}
        >
            ChatGPT
        </Button>
    </div>
);
