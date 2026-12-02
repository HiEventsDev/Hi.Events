---
paths:
  - "backend/app/Services/Domain/FeatureTip/**"
  - "backend/app/Services/Application/Handlers/FeatureTip/**"
  - "backend/app/Http/Actions/FeatureTips/**"
  - "backend/app/DomainObjects/Enums/FeatureTip.php"
  - "frontend/src/components/common/FeatureTip/**"
  - "frontend/src/components/common/AgentHint/**"
---

# Feature tips

- Hi.Events Cloud only: the handler returns nothing unless `app.saas_mode_enabled`, and the frontend never fetches without `account.is_saas_mode_enabled`. Self-hosted installs never see a tip.
- The server picks the tip: one per event, the first eligible case in `FeatureTip` order (enum order is the priority). Eligibility checks only data, never stores or schedules anything.
- Only live events with an unfinished date, only for members with EDIT (plus the feature's own permission, e.g. ISSUE_REFUNDS for resale), never while impersonating, and never a licensed feature the account can't use (`FeatureFlagService`).
- Dismissing or opening a tip records it per user, across all events, and pauses every tip for `DAYS_BETWEEN_TIPS`. `users.feature_tips_hidden_at` turns them off (profile switch, or "Turn off tips" after a dismissal).
- Check the setting that actually controls the feature, and ignore rows the app creates on its own: the waitlist is switched on per ticket (`products.waitlist_enabled`, never for reserved seating), and every event gets a system default check-in list (`is_system_default`). Link straight to the control when it sits inside a drawer (the products page opens `#waitlist-<product id>`).
- A new tip needs: an enum case, a check in `FeatureTipSelectionService` with a unit test, copy and a link in `featureTipContent.ts` with translations, and an illustration from `public/blank-slate/`. Keep the copy short and in the tips' voice.
- AI assistant hints (`common/AgentHint`) point to the published Claude and ChatGPT apps. They show only on Hi.Events Cloud (`account.is_hi_events_cloud`, from `LicenceService::isCloud()`, not `is_saas_mode_enabled`, which other SaaS installs also set), respect `show_feature_tips` and impersonation, hide once the user has any OAuth connection, and are dismissed per placement in browser storage. Change the listing URLs only in `agentPlugins.ts`.
