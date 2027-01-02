# Admin AI Manager — Plan

An AI assistant inside the admin panel that does two jobs:

1. **Navigator** — knows the whole admin panel, answers "where do I find / how do I do X", and returns permission-aware links (pages and specific records).
2. **Manager** — continuously audits leads, bookings, calls, WhatsApp, tasks and providers; finds missing follow-ups, unfilled fields, stale/open work and inconsistencies; notifies the owner; guides them to fix it and tells them the next step.

---

## 0. Current progress — read this first

Last updated: 3 Jan 2027. Work so far is **local only**. Do not deploy, and do not notify live staff, unless the user asks.

**Start the next chat from here.** Another session should read this section, then section 8 for the phase list, then the files named below.

### Status

| Phase | Status | Notes |
| --- | --- | --- |
| Phase 0 | Done locally | Open Work now calls `mergePendingTasks()`. Missed booking follow-ups notify the owner. Production queue switch to `database` was not done. |
| Phase 1 | Done locally | Audit, My Issues, bell notifications, settings tables, and the settings reader are in. |
| Phase 2 | Done locally | Floating assistant, Find, how-to links, role-scoped tools, and permission-aware page search. Last local retest failures were fixed. |
| Phase 3 | Done locally | Record-page banners, Fix with `?focus=`, snooze/dismiss, Next Steps Fix buttons. |
| Phase 4 | Done locally | Digests, escalation, quiet hours, and rate caps. WhatsApp digest stays off. |
| Phase 5 | Done locally | Remaining rules, settings UI, dashboard, employee score, and dismiss-reason tuning. |

### Confirmed decisions

- All admin employees can use the assistant. Tools stay limited by role.
- Staff alerts are admin bell plus FCM only. No WhatsApp to staff for now.
- Safe write actions wait for an explicit Confirm click. None of those write tools are built yet.
- LLM is Gemini.
- Every threshold, rule, and hour is a setting. Defaults live in `config/ai_manager.php`. Saved values override them on the next run.

### What is built

Phase 1 files:

- `Modules/AdminModule/Database/Migrations/2026_12_26_000100_create_ai_manager_tables.php`
- `Modules/AdminModule/Entities/AiManagerFinding.php`
- `Modules/AdminModule/Services/AiManager/AiManagerAuditService.php`
- `Modules/AdminModule/Console/AiManagerAuditCommand.php` (`ai-manager:audit`, every 30 minutes)
- `config/ai_manager.php`
- `Modules/AdminModule/Http/Controllers/Web/Admin/AiManagerController.php`
- `Modules/AdminModule/Resources/views/admin/ai-manager/my-issues.blade.php`
- Page: `/admin/ai-manager/my-issues`

Rules currently running: 45, listed in `config/ai_manager.php`. Local audit last found 30 open matches. Existing keys kept their original names, including `lead.no_followup` and `whatsapp.draft_stale`.

Phase 2 files:

- Widget: `Modules/AdminModule/Resources/views/layouts/partials/_ai-assistant-widget.blade.php`
- JS/CSS: `public/assets/admin-module/js/admin-ai-assistant.js`, `public/assets/admin-module/css/admin-ai-assistant.css`
- `Modules/AdminModule/Http/Controllers/Web/Admin/AdminAssistantController.php`
- `Modules/AdminModule/Services/AdminAssistantGeminiRunner.php`
- `Modules/AdminModule/Services/AdminAssistantSessionService.php`
- `Modules/AdminModule/Services/Assistant/AdminAssistantAccess.php`
- `Modules/AdminModule/Services/Assistant/AdminKnowledgeService.php`
- `Modules/AdminModule/Services/Assistant/AdminAssistantKbService.php`
- `Modules/AdminModule/Services/Assistant/AdminAssistantToolService.php`
- `config/admin_assistant.php`
- How-to guides: `resources/assistant-kb/*.md`
- Routes under `admin/assistant/*`, gated by `ai_assistant_view`
- Rebuild page catalog: `php artisan assistant:build-catalog`

Phase 2 behavior already working locally:

- Widget sits outside `<turbo-frame id="admin-main">`. Ctrl+J opens it. Badge uses `ai_manager_open_count`.
- Employee tools: find page, record link, how-to, explain current page, my findings, next steps.
- Team lead adds team findings and employee activity. Super-admin also gets the existing Talk With AI tools.
- Find hides pages the employee cannot open, including Settings workspace pages that return 403.
- Find searches every workspace the user can enter, including HR timesheets, leave, payslips, training, accounts, marketing, and settings.
- Find keeps the main page for queries such as `all leads` and `task board`.
- How-to and chat links use readable labels such as Create lead and All Leads.
- Next Steps already calls `WorkflowNextStepService` for the current lead or booking.

### Phase 3, done locally

1. Issue banner on lead, booking, customer, and provider detail pages.
2. **Fix** opens the record and highlights the field with `?focus=`.
3. Snooze (1 hour or today) and dismiss with a reason.
4. Next Steps tab lists record issues and Fix buttons on pending steps.

### Phase 4, done locally

1. Owner alerts wait for working hours, skip medium and low items, and respect presence plus a 10-per-hour cap. Held items go to the next digest.
2. High issues escalate after 4 hours and critical issues after 30 minutes. With no Team Lead locally, escalation goes to super-admins. Items still open after 24 hours are marked for the super-admin digest.
3. Employee digest at 09:30 IST and team-lead / super-admin digest at 10:00 IST. Gemini writes the summary, with a plain-text fallback. Pages: `/admin/ai-manager/digests`.
4. WhatsApp digest is built but off until a template is configured.
5. Commands: `php artisan ai-manager:escalate` and `php artisan ai-manager:digest --kind=employee|leaders`. Both support `--dry-run`. Digest also supports `--force` and `--user=`.
6. End of day work report at 22:30 IST: `php artisan ai-manager:daily-work-report`. Checks each employee's leads, bookings, calls, WhatsApp, time, breaks, and correct vs incorrect data, then writes a short report. Supports `--dry-run`, `--force`, `--user=`, and `--date=`.

The live scheduler is `bootstrap/app.php`. Phase 4 local check sent digests only to the logged-in super-admin.

### Phase 5, done locally

1. The rest of the rule catalog is in, for 45 rules. Fast, standard, and deep tiers run from `bootstrap/app.php`. `php artisan ai-manager:audit` supports `--tier=`, `--rule=`, and `--dry-run`.
2. Settings page: `/admin/ai-manager/settings`, 8 tabs, change history, per-tab reset, and a dry-run button per rule. Route `admin.ai-manager.settings`. Gate `ai_manager_settings_update`.
3. Dashboard: `/admin/ai-manager/dashboard` for super-admin or a team lead. Open counts, resolve time, gaps, 14-day trend, dismiss-reason tuning, recent runs, and tokens today.
4. Employee score adds +2 per finding resolved within 24 hours and −3 per open critical finding.
5. Token budget warns at 80% and pauses assistant chat at 100%. Automatic checks keep running. Failed or slow runs log to the `ai_manager` channel and alert super-admins during working hours.
6. Write-action tools are still not built. The Actions tab only stores confirm-before-execute settings.

Phase 5 local check: settings save and reset wrote history, a rules dry-run returned matches, the knowledge base has 11 guides, and My Issues showed 30 open findings. Quiet hours held new finding pushes.

### Local check notes

- App root: `panun-admin`. Local URL: `http://127.0.0.1:8000`.
- Logged-in browser user used in testing: super-admin Kamran Maqbool.
- Junior Employee used for permission checks does not have Settings access. That employee must not see Message templates, WhatsApp AI support, or Meta events in Find.
- Local data used in earlier tests: lead 21 phone `9353294014`, booking `DEMO-0005`. Local DB had no team lead, and no customers, calls, or tasks, so those record links could only be checked as not found.
- Phase 3 customer banner was checked with a temporary local customer, then that customer and the temporary findings were deleted.
- `ai_assistant_view` uses `auth()->user()`. A tinker check must `auth()->login()` first.
- Gemini thought signatures must be replayed. Empty tool args must encode as `{}`, not `[]`.
- After page-catalog changes, run `php artisan assistant:build-catalog`.
- Timesheet, leave, payslips, and training pages must show in Find even when the user is in Operations. Junior Employee must see Timesheet and must not see Timesheet settings.

### Other files

- Design plan: this file.
- Readable proposal: `ai-manager-proposal.html` in the workspace root.
- UI mock: `ai-manager-demo.html` in the workspace root.

---

## 1. What already exists (build on it, don't duplicate)

| Area | Existing piece | Path |
| --- | --- | --- |
| AI chat with tools | "Talk With AI" — Gemini function-calling, ~40 read-only tools, NL-to-SQL over allowlisted tables, charts | `Modules/AdminModule/Services/AdminBusinessAi*`, `Http/Controllers/Web/Admin/AdminBusinessAiController.php`, `config/admin_business_ai.php`, route `admin.business-ai.*` |
| LLM client | Gemini multi-turn tool loop | `Modules/WhatsAppModule/Services/WhatsAppGeminiSupportClient.php`, `config/services.php` (`GEMINI_API_KEY`) |
| Admin page catalog | Nav/settings/reports/marketing registries, menu+keyword trait, global search, generated routes JSON | `app/Support/Admin{Nav,Settings,Reports,Marketing}Registry.php`, `Modules/AdminModule/Traits/AdminMenuWithRoutes.php`, `Modules/AdminModule/Services/AdvanceSearch.php`, `public/json/admin/admin_formatted_routes.json` |
| Permission filter for URLs | URI → Gate mapping | `app/Support/EmployeeSearchAccessFilter.php`, `app/Providers/AuthServiceProvider.php` (`{section}_{action}` gates), `app/Support/AdminWorkspace.php` |
| Open work per employee | P1/P2/P3 aggregation | `Modules/AdminModule/Services/OpenWorkService.php` (`/admin/open-work`) |
| SOP / next steps | 4 workflows + auto-detectors, `findStuckLeads()`, `findStuckBookings()` | `Modules/AdminModule/Services/WorkflowNextStepService.php`, `Support/WorkflowStepDefinitions.php` |
| Data quality | Lead 0–100 score | `Modules/AdminModule/Services/LeadDataQualityScoreService.php` |
| Lead SLA diagnostics | overdue, no_schedule, never_followed_up, delayed_first_contact | `Modules/LeadManagement/Services/LeadOpenStatusDeepBuilder.php` |
| Lead open/closed logic | Canonical open-lead query | `Modules/LeadManagement/Services/LeadOpenStatusService.php` |
| Missed-call queue | `SuperfoneCall::scopeAwaitingCallback()` | `Modules/LeadManagement/Entities/SuperfoneCall.php` |
| Notifications | `user_notifications` + bell (polled every 45–60s) + FCM; dedupe per (user, type, reference) | `Modules/AdminModule/Services/AdminInboxNotificationService.php`, `app/Lib/AdminInboxNotificationHelpers.php` |
| Scheduler | Lead follow-up reminders, booking follow-up miss recorder, phone audits | `app/Console/Kernel.php`, `bootstrap/app.php`, `cron.sh` |

### Gaps found during analysis

- "Talk With AI" is a standalone page under **Settings → Integrations**, which the `AdminWorkspace` guard blocks for front-line employees. Its tools don't check per-employee Gates, it has no navigation/link tools, and its markdown renderer escapes links.
- `OpenWorkService::mergePendingTasks()` is written but **never called** from `build()`, so Task Board tickets never show up in Open Work.
- `BookingFollowupMissedRecorder` logs missed booking follow-ups but **sends no notification** to `bookings.assignee_id`. Lead follow-ups do send one.
- `providers` has no `lead_id`, so provider-lead → provider conversion isn't linked and has to be detected by phone.
- `QUEUE_CONNECTION` defaults to `sync`. Background audit and LLM jobs need a real queue worker (database driver) in production.

---

## 2. Architecture

```
                   ┌──────────────────────────────────────────────┐
                   │            Floating AI widget (all pages)    │
                   │  Chat │ My Issues │ Next Steps │ Find page   │
                   └───────────────┬──────────────────────────────┘
                                   │ (page URL + entity context)
             ┌─────────────────────▼──────────────────────┐
             │  AdminAssistantController (new, admin.*)   │
             │  → AdminBusinessAiGeminiRunner (reused)    │
             │  → ToolExecutor + new tool groups:         │
             │     navigation · findings · guidance       │
             │  → Gate/ownership scoping per user         │
             └───────┬───────────────────────┬────────────┘
                     │                       │
     ┌───────────────▼───────┐   ┌───────────▼────────────────────┐
     │ AdminKnowledgeService │   │ ai_manager_findings (new table)│
     │ page catalog + how-to │   │  ▲ written by Audit Engine     │
     └───────────────────────┘   └──┬──────────────────────────────┘
                                    │
          ┌─────────────────────────▼──────────────────────────┐
          │ Audit Engine (scheduled, deterministic PHP rules)  │
          │ rules/*.php → detect → upsert finding → resolve    │
          │ → OwnerResolver → Notifier (inbox, FCM, digest)    │
          └────────────────────────────────────────────────────┘
```

**Core principle:** issue detection is **deterministic PHP/SQL rules**, not the LLM. Rules are cheap, testable and consistent, and they run every few minutes for free. The LLM is used only to chat, explain, prioritize, write digests and coach. That keeps cost low and avoids hallucinated "issues".

---

## 3. Pillar A — Navigator (admin knowledge + links)

### 3.1 `AdminKnowledgeService` (new, `Modules/AdminModule/Services/Assistant/`)
- Builds one **page catalog** by merging `AdminNavRegistry`, `AdminSettingsRegistry`, `AdminReportsRegistry`, `AdminMarketingRegistry` and `AdminMenuWithRoutes`, then falls back to `Route::getRoutes()` for `admin.*` GET routes that aren't listed elsewhere.
- Each entry has: `route_name`, `url`, `title`, `workspace`, `keywords`, `description`, `required_gate`. Cache it (`admin_assistant_catalog`, rebuilt on deploy or `php artisan assistant:build-catalog`).
- Filter per user with `EmployeeSearchAccessFilter::isAllowed($uri)` plus `AdminWorkspace::userCanEnter()`, so the assistant never links to a page the user can't open.

### 3.2 How-to knowledge base
- `resources/assistant-kb/*.md`: short guides written per workflow (create lead, qualify lead, convert lead to booking, assign provider, schedule follow-ups, close lead with reason, provider onboarding checklist, offline payment verification, reopen booking, WhatsApp human handover, Task Board).
- Seed the guides from `WorkflowStepDefinitions` so the SOP steps and the KB stay consistent. Front-matter: `title`, `keywords`, `related_routes`.
- Retrieval: keyword/BM25 search over titles and keywords first. Embeddings aren't needed at this size (fewer than 100 docs), and the matched guides can go straight into the prompt.

### 3.3 New tools for the chat runner
| Tool | Purpose |
| --- | --- |
| `find_admin_page(query)` | Returns top matches from the catalog, with URLs filtered for the user |
| `get_record_link(type, id_or_phone_or_readable_id)` | Deep link to a lead, booking (`PK…`), customer, provider, task or WhatsApp thread |
| `how_to(topic)` | Returns the matching KB guide with step links |
| `explain_current_page(url)` | Says what the page is for and what the user should do there, using the widget's page context |

### 3.4 Link rendering
- All tool outputs return `{label, url}`. The widget renders `[label](url)` as safe anchors restricted to the same origin. Clicking a link navigates through the existing `<turbo-frame id="admin-main">` partial nav, so the chat stays open.

---

## 4. Pillar B — Manager (Audit Engine)

### 4.1 Data model (new migrations in `AdminModule`)

**`ai_manager_findings`**
- `id` (uuid), `rule_key`, `severity` (`critical|high|medium|low`), `entity_type` (`lead|booking|booking_followup|superfone_call|whatsapp_user|whatsapp_booking|task_ticket|provider|customer|web_request`), `entity_id`
- `fingerprint` (unique: rule + entity, used for dedupe), `owner_user_id` (nullable), `team_lead_user_id` (nullable)
- `title`, `details` (json: the missing fields, due times and so on), `fix_url`, `next_step` (text)
- `status` (`open|snoozed|resolved|dismissed|auto_resolved`), `first_detected_at`, `last_detected_at`, `notified_at`, `escalated_at`, `snoozed_until`, `resolved_at`, `resolved_by`, `dismiss_reason`
- Indexes: `(owner_user_id, status)`, `(entity_type, entity_id)`, `(rule_key, status)`

**`ai_manager_rule_settings`**: `rule_key`, `enabled`, `severity_override`, `threshold_json` (e.g. hours), `notify_owner`, `notify_team_lead`, `escalate_after_minutes`, `quiet_hours`.

**`ai_manager_runs`**: per-run stats (rule, duration, found, resolved, errors) for monitoring.

### 4.2 Engine
- `Modules/AdminModule/Services/AiManager/Rules/*Rule.php`, each implementing:
  ```php
  interface AuditRule {
      public function key(): string;
      public function defaultSeverity(): string;
      public function detect(): iterable;           // yields FindingDraft (entity, details, fix_url, next_step)
  }
  ```
- `AiManagerAuditService::run(?array $ruleKeys)`: runs each enabled rule and upserts by fingerprint, refreshing `last_detected_at`. Any open finding for that rule that wasn't detected again is marked **`auto_resolved`**, so fixing the data closes the issue automatically.
- `OwnerResolver` (follows the ownership matrix):
  - Lead → `leads.handled_by` (if `Lead::assigneeIsHuman`), otherwise `created_by`, otherwise the team-lead pool
  - Booking / booking follow-up → `bookings.assignee_id`, otherwise the linked lead's `handled_by`
  - WhatsApp thread → `whatsapp_users.handled_by`, otherwise the linked lead owner
  - Superfone call → `employee_user_id`, otherwise the lead or booking owner
  - Task → `task_ticket_assignees`, otherwise `created_by`
  - Provider queues and web/app intake → the role-holders of the matching Gate section
- Schedule (`app/Console/Kernel.php`):
  - `ai-manager:audit --tier=fast` every 5 min (calls, WhatsApp, due follow-ups)
  - `ai-manager:audit --tier=standard` every 30 min (leads, bookings, tasks)
  - `ai-manager:audit --tier=deep` daily at 02:00 (data quality, cross-entity consistency, duplicates)
  - All runs use `withoutOverlapping()` and chunked queries, and touch read replicas only where available.

### 4.3 Rule catalog (thresholds are defaults, editable in settings)

**Leads**
| Key | Condition | Sev | Next step shown to user |
| --- | --- | --- | --- |
| `lead.unassigned` | Open lead, `handled_by` null/''/'AI' for > 30 min since `date_time_of_lead_received` | high | Assign an owner |
| `lead.no_followup_scheduled` | Open lead with `next_followup_at IS NULL` | high | Schedule next follow-up |
| `lead.followup_overdue` | `next_followup_at < now() - 1h` | high → critical > 24h | Call now / log follow-up |
| `lead.never_contacted` | Open > 24h, no `lead_followups.taken` and no answered Superfone call | high | Make first contact |
| `lead.reschedule_loop` | ≥ 3 reschedules with no `taken` | medium | Escalate or mark non-responsive |
| `lead.stuck_unknown` | Open `lead_type='unknown'` after an answered call / taken follow-up | medium | Classify the lead type |
| `lead.customer_missing_fields` | Customer lead missing `zone_id`, `area_id`, `service_category`, `estimated_service_at`, or `remarks` | medium | Fill the listed fields |
| `lead.provider_missing_fields` | Provider lead missing `district_id`, `zone_ids`, `provider_service_category` | medium | Fill the listed fields |
| `lead.closed_without_reason` | Cancelled/invalid/future lead without reason ID or remarks | medium | Add a closing reason |
| `lead.booked_without_booking` | Status base `booked/completed`, and no booking is linked to this lead | high | Link the existing booking or create one |
| `lead.open_but_has_booking` | Active booking exists but the lead status is still `pending`, or hunting is still `published` | medium | Update lead status / unpublish |
| `lead.hunting_stale` | `hunting_status='published'` > 48h with no interests | medium | Re-target or close |
| `lead.provider_already_exists` | Open provider lead whose phone matches an approved `providers.contact_phone_digits` | medium | Close the lead as already a provider |
| `lead.provider_completed_no_provider` | Provider lead completed with no matching company, contact, owner, or other provider phone | high | Create the provider account |
| `lead.low_quality_closed` | Closed lead with `LeadDataQualityScoreService` score < 60 (deep tier) | low | Coaching item in digest |

**Bookings**
| Key | Condition | Sev |
| --- | --- | --- |
| `booking.unassigned` | Active booking with `assignee_id IS NULL` | high |
| `booking.no_provider_near_schedule` | `provider_id IS NULL` and `service_schedule` within 24h (critical if past) | high/critical |
| `booking.no_followup_scheduled` | Active booking with no `scheduled` follow-up row for `customer` or for `provider` | high |
| `booking.followup_overdue` | `booking_followups.status='scheduled' AND date < now()` (fills the missing-notification gap) | high |
| `booking.accepted_past_schedule` | `accepted` and `service_schedule < now() - 2h` | high |
| `booking.ongoing_too_long` | `ongoing` > 48h past schedule | medium |
| `booking.pending_cancellation_stale` | `pending_cancellation` > 4h | high |
| `booking.verification_pending` | `is_verified = 0` > 2h | high |
| `booking.offline_payment_pending` | `booking_offline_payments` pending > 4h | medium |
| `booking.completed_unpaid` | `completed`, `is_paid = 0`, without `allow_complete_without_full_payment` | high |
| `booking.feedback_missing` | Completed > 24h, customer/provider feedback not taken or skipped | low |
| `booking.missing_fields` | Missing `area_id`, `sub_category_id`, `service_address_id`, `service_description` | medium |
| `booking.reopen_unresolved` | `last_reopen_event_at` set and `reopen_resolved_at` null > 24h | high |

**Calls / WhatsApp / intake**
| Key | Condition | Sev |
| --- | --- | --- |
| `call.awaiting_callback` | `SuperfoneCall::awaitingCallback()` older than 30 min (critical > 2h) | high |
| `call.unlinked` | `lead_id`, `provider_id`, `booking_id` all null and `manual_unmatched = 0` | medium |
| `call.answered_no_notes` | Answered call > 60s linked to a lead/booking whose follow-up has empty remarks | low |
| `whatsapp.human_waiting` | `human_support_requested_at` set > 15 min and not handled | critical |
| `whatsapp.unread_inbound` | `direction='IN' AND admin_seen_at IS NULL` > 1h | high |
| `whatsapp.draft_booking_stale` | `whatsapp_bookings` `DRAFT/TENTATIVE_PENDING_HUMAN`, `system_booking_id` null > 2h | high |
| `intake.web_provider_request_stale` | `web_provider_requests.status='PENDING_REVIEW'` > 24h | medium |
| `intake.app_custom_request_stale` | `app_custom_requests.status='pending'` > 4h | high |

**Tasks / providers / customers**
| Key | Condition | Sev |
| --- | --- | --- |
| `task.overdue` | Open ticket with `end_date < today` | medium |
| `task.no_assignee` / `task.no_due_date` | Open ticket with no assignees / no due date | low |
| `provider.onboarding_pending` | `is_approved = 2` > 48h | medium |
| `provider.change_request_pending` | `provider_change_requests.status = 2` > 24h | low |
| `provider.withdraw_pending` | `withdraw_requests.request_status='pending'` > 48h | medium |
| `customer.duplicate_phone` / `customer.phone_format` | Reuse the `AuditCustomerPhonesCommand` logic (deep tier) | low |

---

## 5. Pillar C — Notify, guide, escalate

### 5.1 Channels
1. **Admin inbox** (existing bell): new type `UserNotification::TYPE_AI_MANAGER`, category `internal`, `action_url = fix_url`, deduped per finding through `AdminInboxNotificationService::notifyUser()`. FCM push comes with it for free.
2. **Floating widget badge**: count of the user's open findings, refreshed by the existing `GET /admin/get-updated-data` poll (add `ai_manager_open_count` to the payload, so no new polling loop is needed).
3. **Contextual banner on record pages**: on lead, booking, customer and provider detail views, an "AI Manager: 3 issues on this record" strip that lists each issue with a **Fix** button. The button scrolls to or opens the right form and highlights the empty fields.
4. **Daily digest** at 09:30 per employee: the LLM writes a short summary ("You have 4 overdue follow-ups, 2 bookings without a provider for tomorrow…") with links. It goes to the inbox, and optionally to WhatsApp through an approved template via `WhatsAppCloudService::sendTemplateMessage()`.
5. **Team-lead / super-admin digest**: per-employee counts, oldest open critical items, and resolution rate.

### 5.2 Noise control (needed for adoption)
- Notify once per finding. Re-notify only on a severity bump or when the finding becomes overdue again.
- Respect quiet hours and the employee's shift/presence (`users.staff_presence_status`), and batch low-severity items into the digest only.
- Per-user cap, e.g. at most 10 push notifications an hour; the rest go to the digest.
- Users can **snooze** (1h, today, until a date) or **dismiss with a reason**. Dismiss reasons feed rule tuning.

### 5.3 Escalation ladder
- `critical` unresolved for 30 min, or `high` for 4h → notify the team lead (`is_team_lead()` / Team Lead role).
- Still open after 24h → super-admin digest.
- Unowned findings go straight to the triage pool (users with the matching Gate).

### 5.4 Guidance ("what next")
- Each finding stores `next_step` plus `fix_url` (with anchor/query, e.g. `/admin/lead/123?focus=next_followup_at`).
- Add a small JS helper that reads `?focus=` on detail pages and highlights the field.
- The widget's **Next Steps** tab calls `WorkflowNextStepService` for the current record so the user sees the SOP checklist (done / pending) with links.
- In chat, "what should I do now?" sorts the user's findings and Open Work by severity, age and schedule time, then answers with a short ordered plan.

---

## 6. Pillar D — Floating assistant UI

- New partial `Modules/AdminModule/Resources/views/layouts/partials/_ai-assistant-widget.blade.php`, included **before `</body>` and outside `<turbo-frame id="admin-main">`** in both `layouts/new-master.blade.php` and `layouts/master.blade.php`, so it survives partial navigation.
- Stack: jQuery + Bootstrap 5, the same as the rest of the admin (no new framework). JS lives in `public/assets/admin-module/js/admin-ai-assistant.js` and CSS in `.../css/admin-ai-assistant.css`.
- Tabs:
  - **Chat**: streaming-style responses (start with polling, add SSE later), with safe markdown links, tables and charts reused from `business-ai/index.blade.php`.
  - **My Issues**: grouped by severity, with Fix / Snooze / Dismiss buttons.
  - **Next Steps**: for the current page's record.
  - **Find**: instant page search through the catalog (shares logic with the Cmd+K modal).
- Every request sends **page context** (current URL, route name, entity type and id parsed from the route), so "what's missing here?" just works.
- Keyboard shortcut (e.g. `Ctrl+J`). Open/closed state and conversation are kept in `localStorage` plus the server session (`AdminBusinessAiSessionService`).

### Backend
- New `AdminAssistantController` under `admin/assistant/*` (`admin.assistant.chat|messages|reset|findings|findings.snooze|findings.dismiss|context`).
- Move access out of the `settings` workspace so every admin employee can use it. Add a Gate `ai_assistant_view` to `SYSTEM_MODULES` and `AuthServiceProvider`.
- Reuse `AdminBusinessAiGeminiRunner`. Pass a **tool profile** per role:
  - **Employee**: navigation, how-to, own findings, own records, next steps. No SQL analytics, no financials unless they hold `transaction_view` / `report_view`.
  - **Team lead**: everything above plus team findings and employee activity.
  - **Super-admin**: all existing BI tools, SQL analytics, and AI Manager settings.
- Harden `AdminBusinessAiToolExecutor`: gate check per tool, plus **row scoping**. Employees only get leads and bookings where they're owner or creator, unless they hold broader view gates.

---

## 7. Settings, monitoring, metrics

- **Settings page**: every decision in this plan is a setting with a sensible default. Nothing is hard-coded. Full spec in section 7.1.

### 7.1 AI Manager settings (all editable)

**Where:** Settings hub → Integrations → **AI Manager & Assistant**, route `admin.ai-manager.settings`. It's registered in `AdminSettingsRegistry`, so it shows in the settings sidebar and in Cmd+K search.
**Who can edit:** super-admin, plus anyone with the new Gate `ai_manager_settings_update` (added to `SYSTEM_MODULES` and `AuthServiceProvider`).

**Storage**
- Global options go in table `ai_manager_settings` (`key`, `value` json, `updated_by`, `updated_at`), read through `AiManagerSettings::get('key', default)`. Reads are cached (`ai_manager_settings_v1`), and the cache is cleared on save.
- Per-rule options go in `ai_manager_rule_settings` (section 4.1).
- Defaults live in `config/ai_manager.php`, so a fresh install works with no rows. A DB value overrides the config default, and **Reset to default** is available per field and per tab.
- Every change is written to `ai_manager_settings_audit` (who, when, old value, new value), shown in a "Change history" drawer.
- The audit engine, notifier, widget and assistant read settings on **every run**, so changes apply at the next run without a deploy.

**Tabs and fields (defaults shown)**

1. **General**
   - AI Manager enabled: on. Assistant widget enabled: on.
   - Audit run intervals: fast tier 5 min, standard tier 30 min, deep tier daily at 02:00.
   - Timezone: Asia/Kolkata.
2. **Assistant access**
   - Which roles can use the assistant: all admin employees (multi-select of roles; per-employee override on the employee edit page).
   - Tool profile per role (Employee / Team Lead / Super-admin), with toggles for: navigation, how-to, own findings, team findings, BI tools, SQL analytics, financial data.
   - Employee data scope: own records only, or all records they have view permission for.
3. **Actions (confirm-before-execute)**
   - Actions allowed: on.
   - Per-action toggle and the roles allowed for each: schedule follow-up, log follow-up, assign lead, assign booking, schedule booking follow-up, snooze/dismiss, create task.
   - Confirm-card expiry: 10 min.
   - The "never allowed" list from section 9 is shown read-only and can't be turned on from settings.
4. **Notifications**
   - Channels: admin bell on, FCM push on, WhatsApp to staff off (the toggle is shown disabled until a Meta template is configured).
   - Working hours: 09:00–20:00 IST, set per weekday, with an optional holiday list.
   - Outside working hours: hold push and add to the next digest (or: send anyway).
   - Max push per user: 10 per hour.
   - Minimum severity that sends a push: high. Lower severities go to the digest only.
   - Re-notify: only on severity bump (or: every N hours while open).
   - Morning digest: on, 09:30. Team-lead digest: on, 10:00. Super-admin digest: on, 10:00.
5. **Escalation**
   - Escalation enabled: on.
   - Chain: the owner's Team Lead, then super-admin (alternatives: super-admin only, or no escalation).
   - Critical unresolved: escalate after 30 min. High unresolved: escalate after 4 h. To super-admin after 24 h.
   - Unowned findings go to the triage pool: holders of the record's view Gate (alternative: a selected list of employees).
   - Team mapping: picks each employee's Team Lead. Falls back to the `Team Lead` role holders.
6. **Rules and time limits**: one row per rule from section 4.3, grouped by Leads / Bookings / Calls & WhatsApp / Tasks & Providers. Each row has:
   - enabled, severity, time limit(s), notify owner, notify team lead, escalate-after override, and a "Run now (dry run)" button that shows how many records currently match without notifying anyone.
   - Default time limits:
     | Rule | Default |
     | --- | --- |
     | New lead unassigned | 30 min |
     | First contact on new lead | 24 h |
     | Lead follow-up overdue (high / critical) | 1 h / 24 h |
     | Reschedules without contact | 3 |
     | Hunting published with no interest | 48 h |
     | Booking without provider, before schedule | 24 h |
     | Booking follow-up overdue | 1 h |
     | Accepted but past schedule | 2 h |
     | Ongoing past schedule | 48 h |
     | Pending cancellation unresolved | 4 h |
     | Verification pending | 2 h |
     | Offline payment pending | 4 h |
     | Reopen unresolved | 24 h |
     | Missed call without callback (high / critical) | 30 min / 2 h |
     | WhatsApp customer waiting for a human | 15 min |
     | WhatsApp unread inbound | 1 h |
     | WhatsApp draft booking not converted | 2 h |
     | App custom request pending | 4 h |
     | Web provider request pending | 24 h |
     | Provider onboarding pending | 48 h |
     | Withdraw request pending | 48 h |
     | Closed lead minimum quality score | 60 |
   - The required-field lists for the missing-field rules (customer lead, provider lead, booking) are editable as checkbox lists.
7. **AI model**
   - Provider: Gemini (OpenAI and Claude are listed, and become selectable once their key is set in `admin.configuration.ai-configuration`).
   - Model: `gemini-2.5-flash`. Max tool rounds: 10. Max output tokens: 4096.
   - Daily token budget, with a warning at 80% and assistant chat paused at 100%. The automatic checks don't use the LLM and keep running.
   - Use AI for digests: on (off sends plain-list digests).
8. **Knowledge base**: list, edit and add how-to guides (stored in DB table `ai_assistant_kb_articles`, seeded from `resources/assistant-kb/*.md`), plus a "Rebuild page catalog" button.

**Validation**
- Time limits must be positive.
- Working-hour end must be after start.
- Critical escalation must be at or under high escalation.
- At least one notification channel must be on while the AI Manager is enabled.
- Turning a rule off moves its open findings to `dismissed` with the reason "rule disabled", after a confirm prompt.
- **AI Manager dashboard** (super-admin / team lead): open findings by rule, employee and severity; mean time to resolve; auto-resolved vs dismissed; top recurring data gaps; a trend chart.
- **Employee scoring**: feed `findings resolved within SLA` and `open critical count` into `EmployeeProgressScoreService` as a compliance signal.
- **Ops**: the `ai_manager_runs` table, log channel `ai_manager`, alert when a run fails or takes too long, and a token-usage log for LLM calls with a daily budget cap.

---

## 8. Delivery phases

**Phase 0 — Groundwork (1–2 days)** — done locally, except the production queue switch
- Switch production to `QUEUE_CONNECTION=database` with a supervised `queue:work` (or a cron-driven `queue:work --stop-when-empty` on Hostinger).
- Fix `OpenWorkService::build()` so it calls `mergePendingTasks()`.
- Add owner notification to `BookingFollowupMissedRecorder`. (This becomes a rule later, but it's a quick win now.)

**Phase 1 — Audit Engine MVP (1–1.5 weeks)** — done locally
- Migrations, the `AuditRule` interface, `AiManagerAuditService`, `OwnerResolver`, the `ai-manager:audit` command and schedule.
- `config/ai_manager.php` defaults, the `AiManagerSettings` reader and settings tables. Every rule reads its limits from settings from day one; the settings UI comes in Phase 5.
- About 15 highest-value rules: `lead.unassigned`, `lead.no_followup_scheduled`, `lead.followup_overdue`, `lead.never_contacted`, `lead.customer_missing_fields`, `lead.booked_without_booking`, `booking.unassigned`, `booking.no_provider_near_schedule`, `booking.no_followup_scheduled`, `booking.followup_overdue`, `booking.accepted_past_schedule`, `call.awaiting_callback`, `whatsapp.human_waiting`, `whatsapp.draft_booking_stale`, `task.overdue`.
- Inbox notifications plus a simple "My Issues" page (`/admin/ai-manager/my-issues`).
- Feature tests per rule (factory data → expected finding → fix → auto-resolved).

**Phase 2 — Floating assistant + Navigator (1 week)** — done locally
- Widget, `AdminAssistantController`, `AdminKnowledgeService`, the KB markdown seed, and the navigation/link/findings tools.
- Role tool profiles and per-tool Gate checks, and moving access out of the settings workspace.

**Phase 3 — Guided fixing (4–5 days)** — done locally
- Record-page banners, `?focus=` field highlighting, the Next Steps tab wired to `WorkflowNextStepService`, and snooze/dismiss.

**Phase 4 — Digests and escalation (4–5 days)** — done locally
- Daily employee and team-lead digests written by the LLM, the escalation ladder, quiet hours and rate caps, plus the optional WhatsApp template digest.

**Phase 5 — Remaining rules, settings UI, dashboard (1 week)** — done locally
- The rest of the rule catalog, the full settings page (section 7.1, all 8 tabs), the AI Manager dashboard, the employee score integration, and tuning from dismiss reasons.

---

## 9. Confirmed actions (write tools, confirm-before-execute)

The assistant can propose changes, but **never runs them without an explicit click**.

- Flow: the LLM calls a `propose_*` tool, the server validates it and stores a `pending_action` (uuid, user, payload, expiry 10 min), and the widget shows a confirm card with a summary and **Confirm / Cancel**. Only `POST admin.assistant.actions.confirm` runs it, through the **same service methods the normal UI uses**, so validation, change logs and notifications stay identical.
- Every action re-checks Gate and ownership at execution time and writes to `ai_assistant_action_logs` (user, action, entity, before/after, finding_id).
- v1 action set:
  | Action | Uses | Gate |
  | --- | --- | --- |
  | Schedule / reschedule lead follow-up | `LeadFollowupService` | `lead_update` |
  | Log a lead follow-up (taken + remarks) | `LeadFollowupService` | `lead_update` |
  | Assign lead owner | lead assignment path + `LeadWhatsAppAssignmentSyncService` | `lead_update` |
  | Schedule booking follow-up (customer/provider) | `BookingFollowupService` | `booking_update` |
  | Assign booking assignee | booking update path | `booking_update` |
  | Snooze / dismiss a finding | `AiManagerFindingService` | own finding, or team lead |
  | Create Task Board ticket linked to lead/booking | `TaskBoardService` | task board access |
- Never allowed through the assistant: status changes to cancelled or completed, payments, refunds, settlements, deletes, provider approval, or sending messages to customers.

## 10. Decisions

**Confirmed**
- Access: **all admin employees**, with tool profiles limited by role (section 6).
- Staff notifications: **admin bell plus FCM push only**. No WhatsApp to staff for now.
- Write actions: **allowed after user confirmation**, limited to the safe set in section 9.
- LLM: Gemini (already wired).

**Defaults (all changeable later in settings, section 7.1)**
- Escalation: owner's Team Lead, then super-admin after 24 h.
- Working hours: 09:00–20:00 IST.
- Time limits: as listed in section 7.1, tab 6.
