export const USER_GENERATED_LINK_REL = 'nofollow ugc noopener noreferrer';

const ANCHOR_TAG = /<a\b((?:[^>"']|"[^"]*"|'[^']*')*)>/gi;

const ATTRIBUTE = /\s+([^\s"'<>/=]+)(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s"'=<>`]+))?/g;

const REPLACED_ATTRIBUTES = ['rel', 'target'];

export const applyUserGeneratedLinkSafety = (html: string): string =>
    html.replace(ANCHOR_TAG, (_tag, attributes: string) => {
        const stripped = attributes
            .replace(ATTRIBUTE, (attribute, name: string) => REPLACED_ATTRIBUTES.includes(name.toLowerCase()) ? '' : attribute)
            .trimEnd();

        return `<a${stripped} rel="${USER_GENERATED_LINK_REL}" target="_blank">`;
    });
