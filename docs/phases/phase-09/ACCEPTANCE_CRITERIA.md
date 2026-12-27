# Phase 9 — Central Notification System — Acceptance Criteria

> **Status:** Acceptance criteria defined for review. **Implementation performed
> on 2026-12-04; NOT owner-accepted.** These criteria remain the authoritative
> verification definitions; executed results and the PASS/BLOCKED/NOT-EXECUTED
> classification are recorded in [IMPLEMENTATION_REPORT.md](IMPLEMENTATION_REPORT.md).
> **Date:** 2026-12-04 (criteria defined 2026-12-03)
> **Authority:** [PRODUCT_SPECIFICATION.md](PRODUCT_SPECIFICATION.md) and
> Product Owner-approved Phase 9 decisions (`P9-PO-01…29`).
> **Companions:** [ARCHITECTURE.md](ARCHITECTURE.md),
> [DECISIONS.md](DECISIONS.md),
> [IMPLEMENTATION_READINESS.md](IMPLEMENTATION_READINESS.md),
> [TRACEABILITY_MATRIX.md](TRACEABILITY_MATRIX.md).

---

## 1. How to use these criteria

- Every criterion is written to be **specific and verifiable**.
- The **Verifies** column names the product requirements covered.
- The **Test category** column uses the project test layers:
  - **U** — PHP unit (WP-free)
  - **S** — static/architecture boundary check
  - **I** — PHPUnit integration (WP/WC/DB)
  - **Q** — queue/worker integration
  - **C** — Cypress component
  - **E** — Cypress E2E (requires `SMA_E2E_BASE_URL`; otherwise NOT EXECUTED)
  - **L** — live probe (no data mutation unless explicitly authorized)
  - **M** — manual/security review
- Criteria are **not** marked PASS by this document. A future implementation
  mission must produce runtime evidence.
- Authorization and Principal isolation are mandatory in every relevant
  criterion; a UI-only assertion is insufficient.

---

## 2. Audience and access

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-AUD-01 | Given an authenticated Representative, Marketer, Principal-authorized Administrator or Vendor, the system resolves the correct audience and permits only that audience's notification surface; a Client is denied. | P9-AUD-01, P9-AUD-02 | U, I, E |
| AC-AUD-02 | Given a user with `synergyAgent`, `administrator`, provider detection or any generic capability but no authoritative audience relationship, the system denies notification access. | P9-AUD-03, P9-OWN-09 | U, I, S |
| AC-AUD-03 | Given two different audiences, a notification for one audience is not returned to the other even when the other user knows the notification identifier. | P9-AUD-04, P9-OWN-08 | U, I |
| AC-AUD-04 | A Vendor notification inbox exists. When Dokan is installed and active the inbox is integrated into the Dokan vendor dashboard; when Dokan is absent Synergy's independent Vendor panel provides the inbox. Vendor access does not depend on Dokan or WooCommerce My Account alone, and WooCommerce remains the only mandatory dependency. | P9-AUD-05, P9-CHN-01, P9-PO-23 | S, M |
| AC-AUD-05 | A Client-authenticated request to any Phase 9 notification route is denied with a typed authorization failure and no notification data. | P9-AUD-02 | U, I |

---

## 3. Central engine and lifecycle

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-ENG-01 | A static/architecture check finds no business module writing notification tables, sending notification email, or implementing its own notification generation path; all generation flows through the central engine contract. | P9-ENG-01, P9-ENG-02, P9-ENG-04 | S, M |
| AC-ENG-02 | A generated notification records event intake, classification, recipient resolution, importance, impact, message generation, persistence, one retention policy, channel delivery state and audit evidence. | P9-ENG-03, P9-LC-01…P9-LC-12 | U, I |
| AC-ENG-03 | A test channel/provider can be registered and used without modifying core engine code; the core contains no provider-specific import or branch. | P9-ENG-05, P9-CHN-03, P9-CHN-05, P9-EXT-01 | S, U |
| AC-ENG-04 | Every generated notification has exactly one recorded retention policy identifier and no competing policy reference. | P9-ENG-06, P9-RET-03, P9-RET-04 | U, I |
| AC-ENG-05 | A module can publish a notification event only through the documented contract; direct internal engine mutation is not exposed. | P9-ENG-04, P9-API-01, P9-EXT-07 | S, U |
| AC-ENG-06 | A forced notification-engine failure does not change the result of the originating business operation. | P9-NFR-03, P9-LC-11 | U, I |
| AC-ENG-07 | A notification lifecycle reaches an explicit terminal state; an unknown or partial state is reported as failed/incomplete, never silently successful. | P9-LC-13, P9-DLV-08 | U, I |

---

## 4. Event-driven generation

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-EVT-01 | A registered business event published through the integration contract creates the expected notification for the expected recipients. | P9-EVT-01, P9-EVT-02 | U, I |
| AC-EVT-02 | No scheduled/time-based reminder path exists in the Phase 9 implementation; static scan finds no cron/reminder generation for notifications. | P9-EVT-03 | S, M |
| AC-EVT-03 | An unregistered event, invalid payload, missing Principal or invalid event version is rejected with a typed error and audited; no notification is created. | P9-EVT-04, P9-NFR-08 | U, I |
| AC-EVT-04 | Publishing the same event idempotency key twice creates exactly one notification and one logical set of deliveries. | P9-EVT-04, P9-SCL-06 | U, I, Q |
| AC-EVT-05 | The event origin (source module, event name/version, event id) is recorded in the notification/audit evidence. | P9-EVT-04, P9-AUDT-02 | U, I |

---

## 5. Channels and providers

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-CHN-01 | An In-App notification is persisted and returned only to its authorized recipient in the correct Principal context. | P9-CHN-01, P9-OWN-08 | U, I, C |
| AC-CHN-02 | An Email notification is handed to the configured provider adapter with the expected recipient/content, and delivery status is recorded. | P9-CHN-02, P9-DLV-01 | U, I, Q |
| AC-CHN-03 | Replacing the Email provider adapter does not require changes to generation, recipient resolution, retention or In-App code. | P9-CHN-04, P9-CHN-05 | S, U |
| AC-CHN-04 | A forced failure in Email delivery does not prevent the In-App delivery from succeeding, and vice versa. | P9-CHN-05, P9-DLV-07 | U, Q |
| AC-CHN-05 | A future channel adapter can be registered and selected through configuration without modifying the core engine. | P9-CHN-03, P9-EXT-01 | S, U |
| AC-CHN-06 | The core engine contains no direct call to `wp_mail`, a provider SDK or a hard-coded channel class outside the adapter layer. | P9-ENG-05, P9-EXT-07 | S |

---

## 6. Ownership and Principal isolation

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-OWN-01 | A Representative sees only notifications resolved for that Representative's user identity and authorized Principal relationship. | P9-OWN-01, P9-SEC-01 | U, I, C |
| AC-OWN-02 | A Marketer sees only notifications resolved for that Marketer's user identity and supervising Representative/Principal context. | P9-OWN-02, P9-SEC-01 | U, I, C |
| AC-OWN-03 | A Principal-scoped notification is visible only to an Administrator with an explicit, non-revoked association for that Principal; an unassociated Administrator is denied. | P9-OWN-03, P9-OWN-04, P9-SEC-03 | U, I |
| AC-OWN-04 | An Administrator with grants for two Principals can see each Principal's notifications only in the selected context; no merged or cross-Principal result is returned. | P9-OWN-05, P9-OWN-07, P9-SEC-01 | U, I |
| AC-OWN-05 | Multiple Administrators explicitly associated with one Principal can each receive the Principal notification according to their authorization. | P9-OWN-06 | U, I |
| AC-OWN-06 | A forged, stale, revoked or missing `X-SMA-Principal` context is denied server-side; no fallback to another Principal occurs. | P9-OWN-07, P9-SEC-04 | U, I, L |
| AC-OWN-07 | A notification identifier from Principal A is denied when requested under Principal B, even for an Administrator associated with both. | P9-OWN-08, P9-SEC-01 | U, I |
| AC-OWN-08 | A WordPress Administrator without an explicit Principal association is denied Principal notification access; `manage_options` alone is insufficient. | P9-OWN-09, P9-SEC-02 | U, I, L |
| AC-OWN-09 | The Vendor ownership model is represented as a Principal-scoped audience and the Vendor in-app inbox is available per P9-PO-23 (Dokan-integrated when active, independent Synergy panel when absent). | P9-OWN-03, P9-AUD-05, P9-PO-23 | S, M |
| AC-OWN-10 | A module cannot inject an arbitrary recipient list that bypasses authoritative recipient resolution; such an event is rejected or the extra recipients are ignored fail-closed. | P9-API-05, P9-OWN-08 | U, S |
| AC-OWN-11 | Principal ownership does not imply delivery: a notification owned by a Principal but with no resolved recipient is delivered to no user; ownership and recipient resolution are recorded as distinct facts. | P9-OWN-03, P9-OWN-08, P9-LC-03 | U, I |
| AC-OWN-12 | Delivery does not imply viewing authorization: a delivered notification cannot be read or acted upon unless the authenticated viewer passes server-side authorization in the selected Principal context, even when the viewer is a recipient. | P9-ACT-05, P9-SEC-05, P9-NFR-01 | U, I, S |
| AC-OWN-13 | All explicitly and validly associated Administrators are eligible for the Principal's notifications by default, and category restrictions are enforced server-side; an unassociated Administrator and a category-restricted Administrator are both denied. | P9-OWN-11, P9-CAT-06, P9-SEC-03 | U, I |
| AC-OWN-14 | A historical notification retains its original recipient and Principal/relationship snapshot after a supervisor or Principal change; the snapshot is not rewritten, and access is granted only if the current actor passes current-permission and current-Principal-context authorization. | P9-OWN-12, P9-OWN-08, BIZ-D019 | U, I, L |

---

## 7. Read and unread state

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-RD-01 | A recipient can read a notification and the system records Read/Unread, `read_at`, and an accurate unread count. | P9-RD-01 | U, I, C |
| AC-RD-02 | A recipient can mark one notification read and can mark all applicable notifications read; the affected set is exactly the authorized recipient's unread set in the selected Principal context. | P9-RD-02 | U, I |
| AC-RD-03 | Two recipients of the same notification have independent read state; one marking read does not change the other's state or count. | P9-RD-03 | U, I |
| AC-RD-04 | Reading an In-App notification does not mark the Email channel as read; channel read/delivery states remain independent. | P9-RD-04, P9-RD-05 | U, I |
| AC-RD-05 | Email delivery success is a delivery-state fact and does not create a read timestamp or read state; without a reliable provider receipt, Email read state remains unknown/not tracked. Presentation of that state must not display delivery as read (see P9-TD-04b). | P9-RD-05, P9-RD-06 | U, I, M |
| AC-RD-06 | Mark-all does not affect another Principal's notifications, another user's notifications, or archived/expired records outside the applicable set. | P9-RD-02, P9-SEC-01 | U, I |
| AC-RD-07 | Mark-read requests require authentication, nonce/CSRF validation and recipient/Principal authorization; a denied request leaves state unchanged. | P9-RD-02, P9-SEC-06 | U, I, S |
| AC-RD-08 | Repeating a mark-read request is idempotent and does not create duplicate read events or corrupt the count. | P9-RD-01, P9-NFR-09 | U, I |

---

## 8. Importance levels

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-IMP-01 | Default importance levels Normal, Important and Critical exist after a fresh configuration; they are data rows, not a hard-coded enum. | P9-IMP-01, P9-IMP-02 | U, I |
| AC-IMP-02 | An Administrator can add a fourth level, rename a level, reorder levels and deactivate a level; the changes are reflected in new notifications. | P9-IMP-03, P9-IMP-06 | U, I, C |
| AC-IMP-03 | An Administrator can configure visual presentation and relevant channel-delivery behaviour per level, and the notification rendering reflects it. | P9-IMP-04 | U, C |
| AC-IMP-04 | An Administrator can edit the default message template per importance level, use declared placeholders, preview it in English and Persian, and invalid placeholders are rejected/escaped. | P9-IMP-05 | U, C, M |
| AC-IMP-05 | A notification assigned to a fourth/custom importance level renders and delivers correctly; no code path assumes exactly three levels. | P9-IMP-06 | U, I |
| AC-IMP-06 | The MVP exposes no event-specific template editor and no per-channel administrator-managed template editor. | P9-IMP-07 | S, C |
| AC-IMP-07 | Deactivating an importance level does not make existing notifications unreadable; historical notifications retain their recorded level snapshot. | P9-IMP-03, P9-CFG-03 | U, I |

---

## 9. Categories

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-CAT-01 | An Administrator can create, rename, configure and deactivate a category; new notifications can use the category. | P9-CAT-01 | U, I, C |
| AC-CAT-02 | Category availability can be restricted per relevant user group, and an unavailable category is not offered/created for that group. | P9-CAT-02 | U, I |
| AC-CAT-03 | User notification preferences can be expressed by category within administrator boundaries. | P9-CAT-03, P9-PREF-03 | U, I, C |
| AC-CAT-04 | Predefined categories exist for the system's own event domains and are manageable; an additional business category is not introduced without documented approval, and an installation with the predefined categories functions. | P9-CAT-04, P9-CAT-05, P9-PO-26 | U, I |
| AC-CAT-05 | Deactivating a category does not delete or corrupt existing notifications; historical category snapshots remain readable. | P9-CAT-01, P9-CFG-03 | U, I |
| AC-CAT-06 | Every explicitly associated Administrator has access to all categories by default; an authorized Administrator can restrict access by category, and a restricted direct request is denied server-side rather than merely hidden in the UI. | P9-CAT-06, P9-OWN-11 | U, I, S |

---

## 10. Impact

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-IMPT-01 | Impact classifications are independently configurable and assigned separately from importance. | P9-IMPT-01, P9-IMPT-04 | U, I |
| AC-IMPT-02 | A notification can be Normal importance and High impact (or equivalent) without contradiction. | P9-IMPT-02, P9-IMPT-03 | U, I |
| AC-IMPT-03 | Changing a notification's importance does not automatically change its impact, and changing impact does not automatically change importance. | P9-IMPT-01 | U, I |
| AC-IMPT-04 | Existing notifications retain the importance/impact snapshots recorded at creation after configuration changes. | P9-IMPT-01, P9-CFG-06 | U, I |
| AC-IMPT-05 | The default Impact levels Low, Medium, High and Severe exist and are configurable; Importance and Impact remain separate and can be assigned independently. | P9-IMPT-05, P9-IMPT-01 | U, I, C |

---

## 11. Retention

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-RET-01 | Every generated notification records exactly one retention policy identifier; a database/static check finds no notification with zero or multiple policies. | P9-RET-03, P9-RET-04, P9-RET-05 | U, I, S |
| AC-RET-02 | The default policy is resolved from the notification's importance and impact using the configured matrix. | P9-RET-01 | U, I |
| AC-RET-03 | An Administrator can override the default retention configuration, and the override affects new notifications according to the approved precedence. | P9-RET-02, P9-CFG-05 | U, I |
| AC-RET-04 | A policy can be configured as a duration or as permanent retention; both produce an unambiguous expiry/eligibility decision. | P9-RET-07, P9-RET-09 | U, I |
| AC-RET-05 | An expired notification becomes eligible for the configured archive/delete process; an unexpired/permanent notification is not selected. | P9-RET-08 | U, I, Q |
| AC-RET-06 | Changing default retention settings does not change the recorded policy or expiry of an existing notification. | P9-RET-10, P9-CFG-06 | U, I |
| AC-RET-07 | No notification is subject to two competing retention policies at any lifecycle stage. | P9-RET-04, P9-RET-06 | U, I, S |
| AC-RET-08 | No retroactive retention-migration feature is present in the MVP; the future option is documented only. | P9-RET-10 | S, M |
| AC-RET-09 | Important/impactful notifications can be configured for extended or permanent retention and are not deleted by a shorter default. | P9-RET-09 | U, I |
| AC-RET-10 | Notification expiry/archive does not delete the corresponding audit records; audit retention is independent. | P9-AUDT-07, P9-RET-08 | U, I, Q |
| AC-RET-11 | Default retention is 30 days for ordinary/low-impact, 90 days for medium, 180 days for important/high-impact, 365 days for critical/very-high-impact, and permanent for selected notifications; administrators can change durations for future notifications within their authorized Principal scope. | P9-RET-11, P9-RET-01, P9-RET-07 | U, I |
| AC-RET-12 | On expiry, ordinary/low-impact and medium notifications are automatically deleted; important or higher-impact notifications are archived and remain available for authorized manual deletion; permanent-retention notifications never auto-expire, are never automatically deleted or archived, and can be deleted only manually by an authorized Administrator in the applicable Principal scope. | P9-RET-11, P9-RET-08, P9-RET-09 | U, I, Q |
| AC-RET-13 | Overlapping Importance/Impact combinations resolve deterministically to exactly one retention policy using the documented precedence; no notification has competing policies, and the resolution is reproducible from the recorded classification snapshot. | P9-RET-03, P9-RET-04, P9-RET-06, P9-RET-11 | U, I |

---

## 12. Administration panel

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-ADM-01 | An authorized Administrator can list and search notifications; unauthorized Administrators are denied. | P9-ADM-01, P9-SEC-01 | U, I, C |
| AC-ADM-02 | The list can filter by recipient, Principal, category, importance, impact and date, and each filter is applied server-side. | P9-ADM-02 | U, I, C |
| AC-ADM-03 | The detail view shows per-channel delivery status and error details without exposing secrets. | P9-ADM-03, P9-DLV-02, P9-SEC-12 | U, I, C |
| AC-ADM-04 | An authorized Administrator can retry a failed delivery; an unauthorized Administrator cannot, and the attempt is audited. | P9-ADM-04, P9-DLV-05, P9-AUDT-02 | U, I |
| AC-ADM-05 | An authorized Administrator can manage importance, categories, templates, retention, channels and preferences; unauthorized roles are denied. | P9-ADM-05 | U, I, C |
| AC-ADM-06 | An authorized Administrator can inspect lifecycle and audit records for a notification, scoped to authorized Principals. | P9-ADM-06, P9-AUDT-04 | U, I, C |
| AC-ADM-07 | An Administrator associated with Principal A cannot list, inspect, retry or export Principal B notifications by changing a request parameter. | P9-ADM-01, P9-SEC-01, P9-SEC-11 | U, I |
| AC-ADM-08 | No administrative operation beyond the approved list is exposed without a recorded proposal. | P9-ADM-07 | S, M |

---

## 13. Delivery, retry and failure handling

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-DLV-01 | Each notification/recipient/channel has an independent delivery record with status and attempt count. | P9-DLV-01 | U, I |
| AC-DLV-02 | A failed delivery records a structured error code/message sufficient for diagnosis, without credentials or excessive PII. | P9-DLV-02, P9-SEC-12 | U, I |
| AC-DLV-03 | A retryable failure triggers automatic retry according to the configured policy. | P9-DLV-03 | U, Q |
| AC-DLV-04 | Retry count and retry interval are configurable and enforced; changing them affects new retry decisions without rewriting historical attempts. | P9-DLV-04 | U, I, Q |
| AC-DLV-05 | An authorized Administrator can manually retry a failed delivery; manual retry respects duplicate prevention and is audited. | P9-DLV-05, P9-AUDT-02 | U, I |
| AC-DLV-06 | Replaying a delivery job or repeating a manual retry does not produce a second successful delivery for the same notification/recipient/channel. | P9-DLV-06, P9-SCL-06 | U, Q |
| AC-DLV-07 | A forced Email failure leaves In-App delivery successful and does not stop unrelated channels/recipients. | P9-DLV-07, P9-CHN-04 | U, Q |
| AC-DLV-08 | The system distinguishes generation, persistence, per-channel delivery, retry and terminal-failure states in storage and UI. | P9-DLV-08, P9-LC-13 | U, I, C |
| AC-DLV-09 | A successfully generated/persisted notification with a failed channel is not displayed or reported as delivered. | P9-DLV-09 | U, I, C |
| AC-DLV-10 | After the configured retry budget or a non-retryable error, the delivery reaches a terminal failure state and is visible to authorized Administrators. | P9-DLV-03, P9-DLV-08 | U, Q |
| AC-DLV-11 | After a worker interruption, pending jobs resume idempotently; completed deliveries are not re-sent, and recovery is audited. | P9-SCL-05, P9-DLV-06 | Q, I |

---

## 14. Preferences

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-PREF-01 | Administrators can configure default preferences, available categories, allowed channels and group settings. | P9-PREF-01, P9-PREF-02 | U, I, C |
| AC-PREF-02 | A user can change preferences only within the administrator-established boundaries. | P9-PREF-03 | U, I, C |
| AC-PREF-03 | A mandatory notification cannot be disabled by a user; the system enforces this server-side even if the UI is bypassed. | P9-PREF-04, P9-PREF-05 | U, I |
| AC-PREF-04 | When administrator restrictions conflict with user preferences, the administrator restriction wins and the effective preference is documented/visible. | P9-PREF-05 | U, I, C |
| AC-PREF-05 | A user cannot change another user's preferences or a Principal-scoped policy outside their authorization. | P9-SEC-01 | U, I |
| AC-PREF-06 | Category/channel restrictions are enforced at generation and delivery time, not only in the UI. | P9-PREF-02, P9-CAT-02 | U, I |

---

## 15. Interactive actions

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-ACT-01 | A notification can carry one or more actions, each with a localized label and destination/operation. | P9-ACT-01, P9-ACT-02 | U, C |
| AC-ACT-02 | Every action operation re-checks the current actor, selected Principal and resource authorization server-side. | P9-ACT-03, P9-ACT-04 | U, I |
| AC-ACT-03 | A user who possesses a notification but lacks the required relationship/capability is denied the action. | P9-ACT-05 | U, I |
| AC-ACT-04 | A forged action target, stale Principal context or revoked association is denied without executing the operation. | P9-ACT-03, P9-ACT-04 | U, I, L |
| AC-ACT-05 | Action results and execution timestamps are recorded with actor identity in the audit trail. | P9-ACT-06, P9-AUDT-02 | U, I |
| AC-ACT-06 | Repeating an action with the same idempotency token does not execute the business operation twice; the second result is a safe duplicate/conflict response. | P9-ACT-07, P9-NFR-09 | U, I |
| AC-ACT-07 | An action cannot bypass the owning module's authorization or call an internal mutation directly. | P9-ACT-08 | S, U |
| AC-ACT-08 | Action definitions with missing handlers, invalid targets or unknown operations fail closed and are not rendered as executable. | P9-ACT-02, P9-NFR-08 | U, C |

---

## 16. Bulk and broadcast

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-BULK-01 | An authorized Administrator can target all eligible recipients, selected groups, Representative, Marketer, Principal/Vendor, individual users and specific Principals. | P9-BULK-01 | U, I, C |
| AC-BULK-02 | A bulk notification can configure category, importance, impact and permitted channels. | P9-BULK-02 | U, I, C |
| AC-BULK-03 | Preview renders the actual content and target summary without sending any notification. | P9-BULK-03 | U, C |
| AC-BULK-04 | The campaign records sender identity, target audience snapshot, created/executed timestamps and per-recipient/channel results. | P9-BULK-04, P9-AUDT-02 | U, I |
| AC-BULK-05 | Bulk notifications use the same central engine, recipient resolution, retention and delivery/retry policies as event-driven notifications. | P9-BULK-05, P9-BULK-06 | S, U, I |
| AC-BULK-06 | A large target is processed in batches with checkpointing; partial failure is reported and does not silently mark the whole campaign successful. | P9-BULK-06, P9-SCL-03 | U, Q |
| AC-BULK-07 | A bulk request cannot target or reveal a Principal outside the Administrator's explicit associations. | P9-SEC-01, P9-OWN-05 | U, I |
| AC-BULK-08 | Duplicate execution of the same bulk campaign/batch does not duplicate notifications or successful deliveries. | P9-BULK-04, P9-DLV-06 | U, Q |

---

## 17. System and security notifications

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-SYS-01 | A system/security event (e.g. suspicious login, role change, Administrator–Principal association change) creates a notification through the same engine. | P9-SYS-01, P9-SYS-02 | U, I |
| AC-SYS-02 | System/security notification content omits unnecessary sensitive values (passwords, tokens, secrets, full PII). | P9-SYS-03, P9-SEC-09 | U, S, M |
| AC-SYS-03 | Recipients for system/security notifications are resolved from event relevance, authorization and ownership, not from a broad administrator broadcast. | P9-SYS-04 | U, I |
| AC-SYS-04 | A delivery-provider failure can itself generate an operational notification without creating a failure loop. | P9-SYS-02, P9-SCL-04 | U, Q |

---

## 18. Audit trail

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-AUDT-01 | The audit trail contains records for event origin, generation, recipient resolution, persistence, delivery attempts/results/errors, retries, read events, actions and configuration changes. | P9-AUDT-02 | U, I |
| AC-AUDT-02 | An authorized Administrator can search and inspect audit records by notification, actor, Principal, event type and time range. | P9-AUDT-04 | U, I, C |
| AC-AUDT-03 | The application exposes no update/delete operation for audit records; unauthorized roles cannot modify or delete them. | P9-AUDT-03 | S, U, I |
| AC-AUDT-04 | Audit records preserve actor identity and timestamps where applicable. | P9-AUDT-05 | U, I |
| AC-AUDT-05 | An Administrator associated with Principal A cannot inspect Principal B audit records. | P9-AUDT-06, P9-SEC-01 | U, I |
| AC-AUDT-06 | Notification expiry/archive does not remove audit records under the notification retention policy. | P9-AUDT-07 | U, I |
| AC-AUDT-07 | If a hash chain or equivalent is implemented, verification detects a modified/deleted record; the residual risk against database administrators is documented and not overstated as absolute immutability. | P9-AUDT-03, P9-AUDT-08 | U, I, M |
| AC-AUDT-08 | Configuration changes to importance, categories, templates, retention, channels and preferences are audited with actor/time. | P9-AUDT-02, P9-CFG-02 | U, I |

---

## 19. Analytics and reporting

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-AN-01 | The dashboard reports total generated, counts over time, category distribution, importance distribution, delivery success/failure, per-channel performance, read/unread, action interaction and provider/channel errors. | P9-AN-01 | U, I, C |
| AC-AN-02 | Analytics can filter by Principal, user type, category, importance, impact, date range and channel. | P9-AN-02 | U, I, C |
| AC-AN-03 | An authorized Administrator can export the filtered report; the export respects the same scope and is audited. | P9-AN-03, P9-AUDT-02 | U, I |
| AC-AN-04 | An Administrator cannot obtain cross-Principal analytics or export data by changing filters/parameters. | P9-AN-04, P9-SEC-11 | U, I |
| AC-AN-05 | Dashboard queries use the approved rollup/index strategy and remain scoped; no unbounded cross-Principal scan is exposed. | P9-AN-01, P9-SCL-08 | I, Q, M |
| AC-AN-06 | Analytics export excludes secrets and unauthorized PII. | P9-SEC-12, P9-SEC-09 | U, M |

---

## 20. Localization

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-I18N-01 | The administrative notification screens render in English and Persian with no missing keys. | P9-I18N-01 | C, E |
| AC-I18N-02 | Notification content can be authored and rendered in English and Persian. | P9-I18N-02 | U, C |
| AC-I18N-03 | Persian renders RTL and English renders LTR without layout/content-direction defects. | P9-I18N-03 | C, E |
| AC-I18N-04 | The same declared placeholders work in both languages; missing/unknown placeholders fail closed. | P9-I18N-04 | U, C |
| AC-I18N-05 | Dates, times and numbers are presented according to the relevant locale. | P9-I18N-05 | U, C |
| AC-I18N-06 | The system respects the relevant user/site language configuration and does not force a single locale. | P9-I18N-06 | U, C |
| AC-I18N-07 | Localization is present in the first release; no Phase 9 screen or template is English-only by design. | P9-I18N-07 | C, M |

---

## 21. Scalability, queue and recovery

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-SCL-01 | Notification intake persists/enqueues work without calling an Email/HTTP provider synchronously. | P9-SCL-01, P9-SCL-02 | U, Q, S |
| AC-SCL-02 | A business operation completes even when the notification worker/queue is unavailable; the notification is queued/failed visibly, not allowed to break the business result. | P9-SCL-02, P9-NFR-03 | U, Q |
| AC-SCL-03 | Bulk and large fan-out use batch processing with checkpointing. | P9-SCL-03 | Q |
| AC-SCL-04 | Failed jobs enter a failed queue/dead-letter state and are visible to authorized Administrators. | P9-SCL-04, P9-NFR-08 | Q, I |
| AC-SCL-05 | After a simulated worker/service interruption, pending work resumes idempotently and completed work is not repeated. | P9-SCL-05 | Q |
| AC-SCL-06 | Duplicate event/job/delivery/action keys are prevented by atomic claim/unique constraints. | P9-SCL-06, P9-NFR-09 | U, Q |
| AC-SCL-07 | Channels are processed independently; a blocked/failed channel does not block others. | P9-SCL-07 | U, Q |
| AC-SCL-08 | A second worker/consumer can be added without changing the core engine contract. | P9-SCL-08 | S, Q |
| AC-SCL-09 | No specific external queue service is required by the core; the queue adapter is replaceable. | P9-SCL-09, P9-TD-06 | S, M |

---

## 22. Module integration API

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-API-01 | A module can publish a notification event through the documented contract without importing internal engine classes. | P9-API-01, P9-API-03 | U, S |
| AC-API-02 | The event contract accepts the required event context (identity, Principal, resource refs, payload, idempotency) and rejects malformed input. | P9-API-02, P9-API-04 | U |
| AC-API-03 | The engine, not the module, resolves recipients and enforces authorization. | P9-API-05 | U, I |
| AC-API-04 | Event definitions are registered/validated and versioned; unknown versions fail closed. | P9-API-04, P9-EXT-05 | U |
| AC-API-05 | A new module can integrate without modifying the core engine. | P9-API-06 | S, U |
| AC-API-06 | The integration API does not expose unrestricted internal mutation or delivery primitives. | P9-EXT-07 | S |

---

## 23. Extension architecture

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-EXT-01 | A new channel can be added through the channel contract and selected without core edits. | P9-EXT-01 | S, U |
| AC-EXT-02 | A new provider for an existing channel can be added/swapped through the provider contract. | P9-EXT-02 | S, U |
| AC-EXT-03 | A new category and event definition can be registered through the controlled surface. | P9-EXT-03 | U, S |
| AC-EXT-04 | A specialized processor can be registered and invoked at the documented extension point. | P9-EXT-04 | U |
| AC-EXT-05 | Invalid, duplicate, cross-owner or incompatible extension registrations are rejected with typed errors and no partial state. | P9-EXT-05 | U |
| AC-EXT-06 | Ordinary extensions require no core engine code modification. | P9-EXT-06 | S, U |
| AC-EXT-07 | Extensions cannot access unrestricted engine internals or bypass authorization/retention/audit. | P9-EXT-07 | S, M |

---

## 24. Non-functional criteria

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-NFR-01 | Every notification read/mutation/action/export enforces server-side identity, authorization and Principal context. | P9-NFR-01, P9-SEC-01 | U, I, M |
| AC-NFR-02 | Notification content and audit records minimize sensitive data and honor BIZ-D021 Marketer privacy restrictions. | P9-NFR-02, P9-SEC-09 | U, M |
| AC-NFR-03 | Notification failures are isolated from business outcomes and sibling channels. | P9-NFR-03 | U, Q |
| AC-NFR-04 | The full lifecycle is auditable and searchable. | P9-NFR-04, P9-AUDT-02 | U, I |
| AC-NFR-05 | The implementation supports asynchronous/batch/recoverable processing for significant volume. | P9-NFR-05 | Q |
| AC-NFR-06 | A new ordinary extension does not require a core rewrite. | P9-NFR-06 | S, U |
| AC-NFR-07 | Accepted Phase 8 portal routes/contracts and financial read-only behaviour remain unchanged except the authorized notification projection. | P9-NFR-07 | U, I, S |
| AC-NFR-08 | Delivery/queue/provider failures are observable through structured status/error records. | P9-NFR-08 | U, I, C |
| AC-NFR-09 | Duplicate generation/delivery/action is prevented or safely handled. | P9-NFR-09 | U, Q |

---

## 25. Configuration and security cross-checks

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-CFG-01 | Administrators can configure all approved surfaces: importance, categories, templates, impact, retention, channels and preferences. | P9-CFG-01 | U, I, C |
| AC-CFG-02 | Configuration changes are audited with actor/time and old/new values where appropriate. | P9-CFG-02 | U, I |
| AC-CFG-03 | Deactivating a configuration item does not break historical notifications or their recorded snapshots. | P9-CFG-03 | U, I |
| AC-CFG-04 | Invalid configuration fails closed without corrupting existing notifications. | P9-CFG-04 | U, I |
| AC-CFG-05 | Administrator restrictions/mandatory policies override user preferences. | P9-CFG-05, P9-PREF-05 | U, I |
| AC-CFG-06 | Changing defaults does not retroactively rewrite existing notification snapshots. | P9-CFG-06 | U, I |
| AC-SEC-01 | Cross-Principal and cross-user isolation is verified for list, detail, count, read, action, audit, analytics and export. | P9-SEC-01 | U, I, M |
| AC-SEC-02 | WordPress Administrator is never treated as an implicit Principal. | P9-SEC-02 | U, I, L |
| AC-SEC-03 | Administrator–Principal access is explicit, scoped and revocable. | P9-SEC-03 | U, I |
| AC-SEC-04 | Selected Principal context is revalidated on every protected operation; forged/stale/revoked context is denied. | P9-SEC-04 | U, I, L |
| AC-SEC-05 | Notification possession never grants resource authorization. | P9-SEC-05 | U, I |
| AC-SEC-06 | State-changing operations require CSRF/nonce protection and reject missing/invalid nonces. | P9-SEC-06 | U, I, S |
| AC-SEC-07 | Notification content/action labels are escaped for HTML, attribute, URL and email contexts. | P9-SEC-07 | U, S, M |
| AC-SEC-08 | SQL and template placeholders are parameterized/validated; injection payloads are rejected/escaped. | P9-SEC-08 | U, S |
| AC-SEC-09 | PII is minimized and BIZ-D021 restrictions are enforced in content, analytics and audit. | P9-SEC-09 | U, M |
| AC-SEC-10 | Audit records are protected from unauthorized application-level modification/deletion. | P9-SEC-10 | U, I, S |
| AC-SEC-11 | Analytics/exports enforce the same isolation as notification reads. | P9-SEC-11 | U, I |
| AC-SEC-12 | Provider credentials/secrets are not exposed in content, logs, audit or exports. | P9-SEC-12 | S, M |
| AC-SEC-13 | Each category exposes only its configured allow-list of fields; the default list is minimal and non-sensitive, expansion requires system-approved/vetted fields, prohibited secrets are rejected, and a permitted field does not by itself authorize reading the underlying record or executing an action. | P9-SEC-13, P9-SEC-05, P9-SEC-12 | U, S, M |

---

## 26. Lifecycle cross-checks

| ID | Criterion | Verifies | Test category |
|---|---|---|---|
| AC-LC-01 | A valid event enters intake, is classified, and produces a persisted notification with origin evidence. | P9-LC-01, P9-LC-02 | U, I |
| AC-LC-02 | Recipient resolution and authorization occur before delivery and are recorded. | P9-LC-03 | U, I |
| AC-LC-03 | Message rendering, persistence and one-policy retention assignment are recorded in order. | P9-LC-04…P9-LC-07 | U, I |
| AC-LC-04 | Channel delivery, read state and interactive actions are represented as distinct lifecycle concerns. | P9-LC-08…P9-LC-10 | U, I |
| AC-LC-05 | Failure/retry/terminal handling is explicit and does not corrupt the notification record. | P9-LC-11, P9-DLV-08 | U, Q |
| AC-LC-06 | Every lifecycle stage produces audit evidence with actor/time where applicable. | P9-LC-12 | U, I |
| AC-LC-07 | A terminal notification/channel state is explicit; generation success is never reported as delivery success. | P9-LC-13, P9-DLV-09 | U, I, C |

---

## 27. Coverage statement

This document defines **199 acceptance criteria** across 25 criterion
sections. The traceability matrix in
[TRACEABILITY_MATRIX.md](TRACEABILITY_MATRIX.md) maps every product
requirement to at least one criterion. Implementation was performed on
2026-12-04: 199/199 criteria are verified at the unit/static/component contract
level, while the live integration/E2E/load variants of 170 criteria remain
**BLOCKED / NOT EXECUTED** in this environment. The phase is **NOT
owner-accepted**. See [IMPLEMENTATION_REPORT.md](IMPLEMENTATION_REPORT.md).
