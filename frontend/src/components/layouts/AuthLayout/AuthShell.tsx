import {ReactNode, useCallback, useRef} from "react";
import classNames from "classnames";
import classes from "./Auth.module.scss";
import {t} from "@lingui/macro";
import {PoweredByFooter} from "../../common/PoweredByFooter";
import {LanguageSwitcher} from "../../common/LanguageSwitcher";
import {getConfig} from "../../../utilites/config.ts";
import {isHiEvents} from "../../../utilites/helpers.ts";
import {showInfo} from "../../../utilites/notifications.tsx";

const getTickerFeatures = () => [
    t`Recurring events`,
    t`Instant Stripe payouts`,
    t`Custom branding`,
    t`QR code check-in`,
    t`Waitlist`,
    t`Promo codes`,
    t`Real-time analytics`,
    t`Email & scheduled messages`,
    t`Embeddable widget`,
    t`Affiliate program`,
    t`Team collaboration`,
    t`Custom questions`,
    t`Webhook integrations`,
    t`Full data ownership`,
    t`Multiple ticket types`,
    t`Capacity management`,
];

export interface TicketPreview {
    title: string;
    meta: string;
}

const SAMPLE_TICKET: TicketPreview = {
    title: 'Dublin Jazz Festival',
    meta: 'Sat, Aug 16 · 8:00 PM · Dublin',
};

const FeaturePanel = ({ticketPreview}: { ticketPreview?: Partial<TicketPreview> }) => {
    const isPreviewingOwnEvent = !!ticketPreview?.title;
    const ticket = isPreviewingOwnEvent
        ? {title: ticketPreview.title, meta: ticketPreview.meta ?? ''}
        : SAMPLE_TICKET;
    const tickerFeatures = getTickerFeatures();
    const tickerLoop = [...tickerFeatures, ...tickerFeatures];

    return (
        <div className={classes.rightPanel}>
            <div className={classes.noise}/>
            <div className={classes.rings}/>

            <div className={classes.panelInner}>
                <h1 className={classes.heroTitle}>
                    <span className={classes.heroBold}>{t`Sell out your event.`}</span>
                    <span className={classes.heroLight}>{t`Keep the profit.`}</span>
                </h1>

                <div className={classes.ticketScene} aria-hidden="true">
                    <div className={classes.ticketGhost}/>
                    <div className={classes.ticket}>
                        <div className={classes.ticketInner}>
                            <div className={classes.ticketMain}>
                                <div className={classes.ticketTop}>
                                    <span>{t`Admit One`}</span>
                                    <span>№ 000482</span>
                                </div>
                                <div className={classes.ticketTitle}>{ticket.title}</div>
                                <div className={classes.ticketMeta}>{ticket.meta}</div>
                                <div className={classes.ticketFields}>
                                    <div className={classes.ticketField}>
                                        <span>{t`Door`}</span>
                                        <strong>3</strong>
                                    </div>
                                    <div className={classes.ticketField}>
                                        <span>{t`Seat`}</span>
                                        <strong>GA</strong>
                                    </div>
                                    <div className={classes.ticketField}>
                                        <span>{t`Price`}</span>
                                        <strong>€89.00</strong>
                                    </div>
                                </div>
                                <div className={classes.barcode}/>
                            </div>
                            <div className={classes.ticketStub}>
                                <span className={classes.stubLabel}>{t`Admit One`}</span>
                                <svg className={classes.stubQr} viewBox="0 0 25 25">
                                    <path fillRule="evenodd" d="M0 0h7v7H0zm1 1v5h5V1z"/>
                                    <rect x="2" y="2" width="3" height="3"/>
                                    <path fillRule="evenodd" d="M18 0h7v7h-7zm1 1v5h5V1z"/>
                                    <rect x="20" y="2" width="3" height="3"/>
                                    <path fillRule="evenodd" d="M0 18h7v7H0zm1 1v5h5v-5z"/>
                                    <rect x="2" y="20" width="3" height="3"/>
                                    <rect x="9" y="0" width="2" height="2"/>
                                    <rect x="13" y="2" width="2" height="2"/>
                                    <rect x="10" y="5" width="2" height="2"/>
                                    <rect x="15" y="5" width="2" height="2"/>
                                    <rect x="0" y="9" width="2" height="2"/>
                                    <rect x="4" y="10" width="2" height="2"/>
                                    <rect x="8" y="9" width="3" height="3"/>
                                    <rect x="13" y="10" width="2" height="2"/>
                                    <rect x="17" y="9" width="2" height="2"/>
                                    <rect x="21" y="10" width="2" height="2"/>
                                    <rect x="2" y="14" width="2" height="2"/>
                                    <rect x="7" y="13" width="2" height="2"/>
                                    <rect x="11" y="14" width="2" height="2"/>
                                    <rect x="15" y="13" width="3" height="3"/>
                                    <rect x="20" y="14" width="2" height="2"/>
                                    <rect x="9" y="18" width="2" height="2"/>
                                    <rect x="13" y="19" width="2" height="2"/>
                                    <rect x="18" y="18" width="2" height="2"/>
                                    <rect x="22" y="19" width="2" height="2"/>
                                    <rect x="10" y="22" width="3" height="2"/>
                                    <rect x="16" y="22" width="2" height="2"/>
                                </svg>
                                <span className={classes.stubSeat}>GA — €89</span>
                            </div>
                        </div>
                    </div>
                    {!isPreviewingOwnEvent && <div className={classes.stamp}>{t`Sold Out`}</div>}
                </div>
            </div>

            <div className={classes.ticker} aria-hidden="true">
                <div className={classes.tickerTrack}>
                    {tickerLoop.map((item, i) => (
                        <span key={i} className={classes.tickerItem}>
                            {item}
                            <span className={classes.tickerDot}/>
                        </span>
                    ))}
                </div>
            </div>
        </div>
    );
};

interface AuthShellProps {
    children: ReactNode;
    isStatic?: boolean;
    ticketPreview?: Partial<TicketPreview>;
}

export const AuthShell = ({children, isStatic = false, ticketPreview}: AuthShellProps) => {
    const clickCountRef = useRef(0);
    const clickTimerRef = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

    const handleLogoClick = useCallback(() => {
        clickCountRef.current += 1;
        clearTimeout(clickTimerRef.current);
        clickTimerRef.current = setTimeout(() => { clickCountRef.current = 0; }, 2000);

        if (clickCountRef.current >= 5) {
            clickCountRef.current = 0;
            showInfo(`HiEvents v${__APP_VERSION__}`);
        }
    }, []);

    return (
        <div className={classNames(classes.authLayout, {[classes.static]: isStatic})}>
            <div className={classes.splitLayout}>
                <div className={classes.leftPanel}>
                    <main className={classes.container}>
                        <div className={classes.logo} onClick={handleLogoClick} style={{cursor: 'pointer'}}>
                            <img
                                src={getConfig("VITE_APP_LOGO_DARK", "/logos/hi-events-horizontal-light.svg")}
                                alt={t`${getConfig("VITE_APP_NAME", "Hi.Events")} logo`}
                            />
                        </div>
                        <div className={classes.formArea}>
                            <div className={classes.wrapper}>
                                {children}
                            </div>
                        </div>
                        <div className={classes.panelFooter}>
                            {/*
                             * (c) Hi.Events Ltd 2024-present
                             *
                             * Hi.Events is licensed under the GNU Affero General Public License (AGPL) version 3.
                             * The full licence text is in the LICENCE file in the repository root.
                             *
                             * Under Section 7(b) of the AGPL, the "Powered by Hi.Events" notice must stay on all web pages
                             * and emails. If you modify Hi.Events you may rephrase it, for example "Powered by [Your Company]
                             * based on Hi.Events", but it must still link to https://hi.events.
                             *
                             * The notice must stay clearly visible and legible. Do not hide or obscure it, for example by
                             * shrinking its font size, lowering its contrast, matching its colour to the background, covering
                             * it or moving it off-screen.
                             *
                             * To remove the notice you need a commercial licence: https://hi.events/licensing
                             * With a licence, hide it through your licence key or configuration rather than by editing this code.
                             *
                             * Commercial licences help keep Hi.Events free and open source. To keep that fair for everyone who
                             * pays, we may work with a third-party compliance partner to find installations that remove or
                             * obscure this notice without a licence. If you hear from us or them, it will start as a friendly
                             * conversation, and you'll have 30 days to get a licence or restore the notice.
                             */}
                            {!isHiEvents() && <PoweredByFooter />}
                            {!isStatic && (
                                <div className={classes.languageSwitcher}>
                                    <LanguageSwitcher />
                                </div>
                            )}
                        </div>
                    </main>
                </div>

                <FeaturePanel ticketPreview={ticketPreview}/>
            </div>
        </div>
    );
};
