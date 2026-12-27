# Phase 9 — Central Notification System — Traceability Matrix

> **Status:** Traceability documented for review. **Implementation was performed
> on 2026-12-04 and is NOT owner-accepted.** Every normative requirement is mapped
> to at least one acceptance criterion. Executed automated evidence and the
> PASS/BLOCKED/NOT-EXECUTED classification are recorded in
> [IMPLEMENTATION_REPORT.md](IMPLEMENTATION_REPORT.md). The mappings below remain
> the authoritative requirement-to-criterion cross-reference.
> **Date:** 2026-12-04 (mapping updated 2026-12-03)
> **Sources:** [PRODUCT_SPECIFICATION.md](PRODUCT_SPECIFICATION.md),
> [ARCHITECTURE.md](ARCHITECTURE.md),
> [ACCEPTANCE_CRITERIA.md](ACCEPTANCE_CRITERIA.md),
> [DECISIONS.md](DECISIONS.md).

---

## 1. How to read this matrix

| Column | Meaning |
|---|---|
| **Requirement** | Stable product requirement ID from the specification. |
| **Approved source** | Product Owner decision that authorizes the requirement. |
| **Spec §** | Specification section. |
| **Architecture component** | Logical component responsible for the behaviour. |
| **Acceptance criteria** | Planned verifiable criteria. |
| **Test category** | U=PHP unit, S=static/architecture, I=PHPUnit integration, Q=queue/worker, C=Cypress component, E=Cypress E2E, L=live probe, M=manual/security review. |

**Coverage rule:** every requirement below has at least one criterion; every
criterion in [ACCEPTANCE_CRITERIA.md](ACCEPTANCE_CRITERIA.md) names at least one
requirement. Objectives (`P9-OBJ-*`) are directional and are realized through
the normative requirements. Former product questions (`P9-PQ-*`) are now
resolved; they are retained for history in §28 and are not requirements.

---

## 2. Audience

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-AUD-01 | P9-PO-01 | 6.1 | Audience authorization / portal surfaces | AC-AUD-01, AC-AUD-04 | U, I, E |
| P9-AUD-02 | P9-PO-01 | 6.1 | Audience authorization / portal surfaces | AC-AUD-01, AC-AUD-05 | U, I, E |
| P9-AUD-03 | P9-PO-01 | 6.1 | Authorization Adapter | AC-AUD-02 | U, I, S |
| P9-AUD-04 | P9-PO-01 | 6.1 | Authorization Adapter / query scoping | AC-AUD-03 | U, I |
| P9-AUD-05 | P9-PO-23 | 6.1 | Vendor In-App surface / Channel Registry | AC-AUD-04, AC-OWN-09 | S, M |

## 3. Central engine

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-ENG-01 | P9-PO-02 | 6.2 | Notification Service | AC-ENG-01 | S, U, M |
| P9-ENG-02 | P9-PO-02 | 6.2 | Notification Service | AC-ENG-01 | S, U, M |
| P9-ENG-03 | P9-PO-02 | 6.2 | Notification Service / lifecycle | AC-ENG-02 | U, I |
| P9-ENG-04 | P9-PO-02 | 6.2 | Event Intake API / Extension Registry | AC-ENG-01, AC-ENG-05 | S, U |
| P9-ENG-05 | P9-PO-02 | 6.2 | Channel/Provider Registry | AC-ENG-03 | S, U |
| P9-ENG-06 | P9-PO-02 | 6.2 | Retention Resolver | AC-ENG-04 | U, I |

## 4. Event-driven generation

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-EVT-01 | P9-PO-03 | 6.3 | Event Intake API | AC-EVT-01 | U, I |
| P9-EVT-02 | P9-PO-03 | 6.3 | Event Intake API | AC-EVT-01 | U, I |
| P9-EVT-03 | P9-PO-03 | 6.3 | Event Intake API / no scheduler | AC-EVT-02 | S, M |
| P9-EVT-04 | P9-PO-03 | 6.3 | Event Intake API / Audit Service | AC-EVT-03, AC-EVT-04, AC-EVT-05 | U, I, Q |

## 5. Delivery channels

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-CHN-01 | P9-PO-04 | 6.4 | In-App Channel | AC-CHN-01 | U, I, C |
| P9-CHN-02 | P9-PO-04 | 6.4 | Email Channel | AC-CHN-02 | U, I, Q |
| P9-CHN-03 | P9-PO-04 | 6.4 | Channel Registry | AC-CHN-03, AC-CHN-05 | S, U |
| P9-CHN-04 | P9-PO-04 | 6.4 | Provider Registry | AC-CHN-03 | S, U |
| P9-CHN-05 | P9-PO-04 | 6.4 | Channel/Provider Registry | AC-CHN-03, AC-CHN-04, AC-CHN-05 | S, U |

## 6. Ownership and recipient resolution

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-OWN-01 | P9-PO-05 | 6.5 | Recipient Resolver | AC-OWN-01 | U, I, C |
| P9-OWN-02 | P9-PO-05 | 6.5 | Recipient Resolver | AC-OWN-02 | U, I, C |
| P9-OWN-03 | P9-PO-05 | 6.5 | Recipient Resolver / Principal model | AC-OWN-03, AC-OWN-09, AC-OWN-11 | U, I, S |
| P9-OWN-04 | P9-PO-05 | 6.5 | Authorization Adapter | AC-OWN-03 | U, I |
| P9-OWN-05 | P9-PO-05 | 6.5 | Authorization Adapter | AC-OWN-04, AC-BULK-07 | U, I |
| P9-OWN-06 | P9-PO-05 | 6.5 | Recipient Resolver | AC-OWN-05 | U, I |
| P9-OWN-07 | P9-PO-05 | 6.5 | Authorization Adapter | AC-OWN-06 | U, I, L |
| P9-OWN-08 | P9-PO-05 | 6.5 | Authorization Adapter / query scoping | AC-OWN-07, AC-OWN-10, AC-OWN-11, AC-OWN-12 | U, I |
| P9-OWN-09 | P9-PO-05 | 6.5 | Authorization Adapter | AC-OWN-08 | U, I, L |
| P9-OWN-10 | P9-PO-05 | 6.5 | Principal model / Authorization Adapter | AC-OWN-01, AC-OWN-02, AC-OWN-03, AC-OWN-06, AC-OWN-08 | U, I, S |
| P9-OWN-11 | P9-PO-24 | 6.5 | Recipient Resolver / category authorization | AC-OWN-13, AC-CAT-06 | U, I |
| P9-OWN-12 | P9-PO-25 | 6.5 | Authorization Adapter / snapshot model | AC-OWN-14 | U, I, L |

## 7. Read and unread state

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-RD-01 | P9-PO-06 | 6.6 | Read-state service | AC-RD-01, AC-RD-08 | U, I, C |
| P9-RD-02 | P9-PO-06 | 6.6 | Read-state service | AC-RD-02, AC-RD-06, AC-RD-07 | U, I, C |
| P9-RD-03 | P9-PO-06 | 6.6 | Read-state service | AC-RD-03 | U, I |
| P9-RD-04 | P9-PO-06 | 6.6 | Read-state / delivery state | AC-RD-04 | U, I |
| P9-RD-05 | P9-PO-06 | 6.6 | Read-state / delivery state | AC-RD-04, AC-RD-05 | U, I, M |
| P9-RD-06 | P9-PO-06 | 6.6 | Email Channel / read-state UI | AC-RD-05 | U, I, M |

## 8. Importance levels

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-IMP-01 | P9-PO-07 | 6.7 | Configuration Service | AC-IMP-01 | U, I |
| P9-IMP-02 | P9-PO-07 | 6.7 | Configuration Service | AC-IMP-01 | U, I |
| P9-IMP-03 | P9-PO-07 | 6.7 | Configuration Service | AC-IMP-02, AC-IMP-07 | U, I, C |
| P9-IMP-04 | P9-PO-07 | 6.7 | Configuration Service / renderer | AC-IMP-03 | U, C |
| P9-IMP-05 | P9-PO-07 | 6.7 | Template Renderer | AC-IMP-04 | U, C, M |
| P9-IMP-06 | P9-PO-07 | 6.7 | Notification Service / config | AC-IMP-02, AC-IMP-05 | U, I |
| P9-IMP-07 | P9-PO-07 | 6.7 | Configuration Service / UI | AC-IMP-06 | S, C |

## 9. Categories

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-CAT-01 | P9-PO-08 | 6.8 | Configuration Service | AC-CAT-01, AC-CAT-05 | U, I, C |
| P9-CAT-02 | P9-PO-08 | 6.8 | Configuration Service / preferences | AC-CAT-02 | U, I |
| P9-CAT-03 | P9-PO-08 | 6.8 | Preference service | AC-CAT-03 | U, I, C |
| P9-CAT-04 | P9-PO-08, P9-PO-26 | 6.8 | Configuration Service | AC-CAT-04 | U, I |
| P9-CAT-05 | P9-PO-26 | 6.8 | Configuration Service / seed data | AC-CAT-04 | U, I |
| P9-CAT-06 | P9-PO-26 | 6.8 | Authorization / category access | AC-CAT-06, AC-OWN-13 | U, I, S |

## 10. Impact

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-IMPT-01 | P9-PO-09 | 6.9 | Configuration Service / retention resolver | AC-IMPT-01, AC-IMPT-03, AC-IMPT-04 | U, I |
| P9-IMPT-02 | P9-PO-09 | 6.9 | Classification service | AC-IMPT-02 | U, I |
| P9-IMPT-03 | P9-PO-09 | 6.9 | Classification service | AC-IMPT-02 | U, I |
| P9-IMPT-04 | P9-PO-09 | 6.9 | Configuration Service | AC-IMPT-01 | U, I |
| P9-IMPT-05 | P9-PO-27 | 6.9 | Configuration Service / seed data | AC-IMPT-05 | U, I, C |

## 11. Retention

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-RET-01 | P9-PO-10 | 6.10 | Retention Resolver | AC-RET-02 | U, I |
| P9-RET-02 | P9-PO-10 | 6.10 | Configuration Service / retention | AC-RET-03 | U, I |
| P9-RET-03 | P9-PO-10 | 6.10 | Retention Resolver / persistence | AC-RET-01 | U, I, S |
| P9-RET-04 | P9-PO-10 | 6.10 | Retention Resolver / persistence | AC-RET-01, AC-RET-07 | U, I, S |
| P9-RET-05 | P9-PO-10 | 6.10 | Persistence | AC-RET-01 | U, I |
| P9-RET-06 | P9-PO-10 | 6.10 | Retention Resolver | AC-RET-07 | U, I |
| P9-RET-07 | P9-PO-10 | 6.10 | Configuration Service / retention | AC-RET-04 | U, I |
| P9-RET-08 | P9-PO-10 | 6.10 | Retention expiry worker | AC-RET-05, AC-RET-10 | U, I, Q |
| P9-RET-09 | P9-PO-10 | 6.10 | Retention Resolver | AC-RET-04, AC-RET-09 | U, I |
| P9-RET-10 | P9-PO-10 | 6.10 | Retention Resolver / configuration | AC-RET-06, AC-RET-08 | U, I, S |
| P9-RET-11 | P9-PO-28 | 6.10 | Retention Resolver / expiry worker | AC-RET-11, AC-RET-12, AC-RET-13 | U, I, Q |

## 12. Administration panel

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-ADM-01 | P9-PO-11 | 6.11 | Admin API/UI | AC-ADM-01, AC-ADM-07 | U, I, C |
| P9-ADM-02 | P9-PO-11 | 6.11 | Admin API/UI | AC-ADM-02 | U, I, C |
| P9-ADM-03 | P9-PO-11 | 6.11 | Admin API/UI / delivery state | AC-ADM-03 | U, I, C |
| P9-ADM-04 | P9-PO-11 | 6.11 | Admin API/UI / retry | AC-ADM-04 | U, I |
| P9-ADM-05 | P9-PO-11 | 6.11 | Admin API/UI / configuration | AC-ADM-05 | U, I, C |
| P9-ADM-06 | P9-PO-11 | 6.11 | Admin API/UI / Audit Service | AC-ADM-06 | U, I, C |
| P9-ADM-07 | P9-PO-11 | 6.11 | Admin API/UI scope | AC-ADM-08 | S, M |

## 13. Delivery reliability

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-DLV-01 | P9-PO-12 | 6.12 | Delivery Orchestrator / persistence | AC-DLV-01 | U, I |
| P9-DLV-02 | P9-PO-12 | 6.12 | Delivery Orchestrator | AC-DLV-02 | U, I |
| P9-DLV-03 | P9-PO-12 | 6.12 | Queue / retry | AC-DLV-03, AC-DLV-10 | U, Q |
| P9-DLV-04 | P9-PO-12 | 6.12 | Configuration Service / retry | AC-DLV-04 | U, I, Q |
| P9-DLV-05 | P9-PO-12 | 6.12 | Admin retry / Delivery Orchestrator | AC-DLV-05 | U, I |
| P9-DLV-06 | P9-PO-12 | 6.12 | Idempotency / queue | AC-DLV-06 | U, Q |
| P9-DLV-07 | P9-PO-12 | 6.12 | Delivery Orchestrator | AC-DLV-07 | U, Q |
| P9-DLV-08 | P9-PO-12 | 6.12 | Delivery state model | AC-DLV-08 | U, I, C |
| P9-DLV-09 | P9-PO-12 | 6.12 | Delivery state / UI | AC-DLV-09 | U, I, C |

## 14. Preferences

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-PREF-01 | P9-PO-13 | 6.13 | Preference service | AC-PREF-01 | U, I, C |
| P9-PREF-02 | P9-PO-13 | 6.13 | Preference service / configuration | AC-PREF-01 | U, I, C |
| P9-PREF-03 | P9-PO-13 | 6.13 | Preference service | AC-PREF-02 | U, I, C |
| P9-PREF-04 | P9-PO-13 | 6.13 | Preference service / enforcement | AC-PREF-03 | U, I |
| P9-PREF-05 | P9-PO-13 | 6.13 | Preference service / audit | AC-PREF-04 | U, I, C |

## 15. Interactive actions

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-ACT-01 | P9-PO-14 | 6.14 | Action Service / renderer | AC-ACT-01 | U, C |
| P9-ACT-02 | P9-PO-14 | 6.14 | Action Service | AC-ACT-01, AC-ACT-08 | U, C |
| P9-ACT-03 | P9-PO-14 | 6.14 | Action Service / Authorization Adapter | AC-ACT-02, AC-ACT-04 | U, I |
| P9-ACT-04 | P9-PO-14 | 6.14 | Action Service / Authorization Adapter | AC-ACT-02, AC-ACT-04 | U, I, L |
| P9-ACT-05 | P9-PO-14 | 6.14 | Action Service | AC-ACT-03, AC-OWN-12 | U, I |
| P9-ACT-06 | P9-PO-14 | 6.14 | Audit Service | AC-ACT-05 | U, I |
| P9-ACT-07 | P9-PO-14 | 6.14 | Action Service / idempotency | AC-ACT-06 | U, I |
| P9-ACT-08 | P9-PO-14 | 6.14 | Action Service / module boundary | AC-ACT-07 | S, U |

## 16. Bulk and broadcast

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-BULK-01 | P9-PO-15 | 6.15 | Bulk Campaign Service | AC-BULK-01 | U, I, C |
| P9-BULK-02 | P9-PO-15 | 6.15 | Bulk Campaign Service | AC-BULK-02 | U, I, C |
| P9-BULK-03 | P9-PO-15 | 6.15 | Bulk Campaign Service / renderer | AC-BULK-03 | U, C |
| P9-BULK-04 | P9-PO-15 | 6.15 | Bulk Campaign Service / Audit | AC-BULK-04 | U, I |
| P9-BULK-05 | P9-PO-15 | 6.15 | Notification Service / bulk | AC-BULK-05 | S, U, I |
| P9-BULK-06 | P9-PO-15 | 6.15 | Queue / bulk batching | AC-BULK-05, AC-BULK-06 | U, Q |

## 17. System and security notifications

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-SYS-01 | P9-PO-16 | 6.16 | Event Intake API / Notification Service | AC-SYS-01 | U, I |
| P9-SYS-02 | P9-PO-16 | 6.16 | Event definitions / Notification Service | AC-SYS-01, AC-SYS-02, AC-SYS-04 | U, I, S, M |
| P9-SYS-03 | P9-PO-16 | 6.16 | Template Renderer / privacy | AC-SYS-02 | U, S, M |
| P9-SYS-04 | P9-PO-16 | 6.16 | Recipient Resolver | AC-SYS-03 | U, I |

## 18. Audit trail

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-AUDT-01 | P9-PO-17 | 6.17 | Audit Service | AC-AUDT-01 | U, I |
| P9-AUDT-02 | P9-PO-17 | 6.17 | Audit Service | AC-AUDT-01 | U, I |
| P9-AUDT-03 | P9-PO-17 | 6.17 | Audit Service / persistence | AC-AUDT-03, AC-AUDT-07 | S, U, I, M |
| P9-AUDT-04 | P9-PO-17 | 6.17 | Admin audit UI | AC-AUDT-02 | U, I, C |
| P9-AUDT-05 | P9-PO-17 | 6.17 | Audit Service | AC-AUDT-04 | U, I |
| P9-AUDT-06 | P9-PO-17 | 6.17 | Audit query scoping | AC-AUDT-05 | U, I |
| P9-AUDT-07 | P9-PO-17 | 6.17 | Retention / audit separation | AC-AUDT-06 | U, I |
| P9-AUDT-08 | P9-PO-17 | 6.17 | Audit integrity design | AC-AUDT-07 | U, I, M |

## 19. Analytics and reporting

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-AN-01 | P9-PO-18 | 6.18 | Analytics Service | AC-AN-01, AC-AN-05 | U, I, C |
| P9-AN-02 | P9-PO-18 | 6.18 | Analytics Service | AC-AN-02 | U, I, C |
| P9-AN-03 | P9-PO-18 | 6.18 | Analytics / export | AC-AN-03 | U, I |
| P9-AN-04 | P9-PO-18 | 6.18 | Analytics query scoping | AC-AN-04, AC-AN-06 | U, I |

## 20. Localization

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-I18N-01 | P9-PO-19 | 6.19 | Admin UI / localization | AC-I18N-01 | C, E |
| P9-I18N-02 | P9-PO-19 | 6.19 | Template Renderer | AC-I18N-02 | U, C |
| P9-I18N-03 | P9-PO-19 | 6.19 | UI / renderer | AC-I18N-03 | C, E |
| P9-I18N-04 | P9-PO-19 | 6.19 | Template Renderer | AC-I18N-04 | U, C |
| P9-I18N-05 | P9-PO-19 | 6.19 | Localization formatting | AC-I18N-05 | U, C |
| P9-I18N-06 | P9-PO-19 | 6.19 | Locale resolver | AC-I18N-06 | U, C |
| P9-I18N-07 | P9-PO-19 | 6.19 | Cross-cutting localization | AC-I18N-07 | C, M |

## 21. Scalability and processing

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-SCL-01 | P9-PO-20 | 6.20 | Queue/Worker | AC-SCL-01 | U, Q, S |
| P9-SCL-02 | P9-PO-20 | 6.20 | Event Intake / Queue | AC-SCL-02 | U, Q |
| P9-SCL-03 | P9-PO-20 | 6.20 | Bulk batching / queue | AC-SCL-03 | Q |
| P9-SCL-04 | P9-PO-20 | 6.20 | Failed queue / admin | AC-SCL-04 | Q, I |
| P9-SCL-05 | P9-PO-20 | 6.20 | Recovery/lease | AC-SCL-05 | Q |
| P9-SCL-06 | P9-PO-20 | 6.20 | Idempotency | AC-SCL-06 | U, Q |
| P9-SCL-07 | P9-PO-20 | 6.20 | Delivery Orchestrator | AC-SCL-07 | U, Q |
| P9-SCL-08 | P9-PO-20 | 6.20 | Queue abstraction | AC-SCL-08 | S, Q |
| P9-SCL-09 | P9-PO-20 | 6.20 | Queue adapter boundary | AC-SCL-09 | S, M |

## 22. Module integration API

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-API-01 | P9-PO-21 | 6.21 | Event Intake API | AC-API-01 | U, S |
| P9-API-02 | P9-PO-21 | 6.21 | Event Intake API | AC-API-02 | U |
| P9-API-03 | P9-PO-21 | 6.21 | Public contract boundary | AC-API-01, AC-API-06 | U, S |
| P9-API-04 | P9-PO-21 | 6.21 | Event definitions | AC-API-02, AC-API-04 | U |
| P9-API-05 | P9-PO-21 | 6.21 | Recipient Resolver | AC-API-03 | U, I |
| P9-API-06 | P9-PO-21 | 6.21 | Extension Registry | AC-API-05 | S, U |

## 23. Extension architecture

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-EXT-01 | P9-PO-22 | 6.22 | Channel Registry | AC-EXT-01 | S, U |
| P9-EXT-02 | P9-PO-22 | 6.22 | Provider Registry | AC-EXT-02 | S, U |
| P9-EXT-03 | P9-PO-22 | 6.22 | Extension Registry | AC-EXT-03 | U, S |
| P9-EXT-04 | P9-PO-22 | 6.22 | Processor registry | AC-EXT-04 | U |
| P9-EXT-05 | P9-PO-22 | 6.22 | Validation/compatibility | AC-EXT-05 | U |
| P9-EXT-06 | P9-PO-22 | 6.22 | Extension boundary | AC-EXT-06 | S, U |
| P9-EXT-07 | P9-PO-22 | 6.22 | Extension boundary | AC-EXT-07 | S, M |

## 24. Non-functional requirements

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-NFR-01 | P9-PO-05, P9-PO-14, P9-PO-17 | 7 | Cross-cutting security | AC-NFR-01, AC-OWN-12 | U, I, M |
| P9-NFR-02 | P9-PO-16 | 7 | Privacy / renderer / audit | AC-NFR-02 | U, M |
| P9-NFR-03 | P9-PO-02, P9-PO-12 | 7 | Engine / delivery isolation | AC-NFR-03, AC-ENG-06 | U, Q |
| P9-NFR-04 | P9-PO-17 | 7 | Audit Service | AC-NFR-04 | U, I |
| P9-NFR-05 | P9-PO-20 | 7 | Queue/worker | AC-NFR-05 | Q |
| P9-NFR-06 | P9-PO-21, P9-PO-22 | 7 | Extension architecture | AC-NFR-06 | S, U |
| P9-NFR-07 | P9-PO-05 + P8 decisions | 7 | Portal/Principal boundaries | AC-NFR-07 | U, I, S |
| P9-NFR-08 | P9-PO-12, P9-PO-17, P9-PO-18 | 7 | Delivery/audit/analytics | AC-NFR-08 | U, I, C |
| P9-NFR-09 | P9-PO-12, P9-PO-14, P9-PO-20 | 7 | Idempotency | AC-NFR-09 | U, Q |

## 25. Configuration

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-CFG-01 | P9-PO-07…P9-PO-13 | 8 | Configuration Service | AC-CFG-01 | U, I, C |
| P9-CFG-02 | P9-PO-17 | 8 | Audit Service | AC-CFG-02 | U, I |
| P9-CFG-03 | P9-PO-07, P9-PO-10 | 8 | Configuration / persistence snapshots | AC-CFG-03 | U, I |
| P9-CFG-04 | P9-PO-07, P9-PO-10 | 8 | Configuration validation | AC-CFG-04 | U, I |
| P9-CFG-05 | P9-PO-13 | 8 | Preference service | AC-CFG-05 | U, I |
| P9-CFG-06 | P9-PO-10 | 8 | Retention / snapshots | AC-CFG-06 | U, I |

## 26. Security and privacy

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-SEC-01 | P9-PO-05, P9-PO-18 | 9 | Authorization / query scoping | AC-SEC-01, AC-PREF-05 | U, I, M |
| P9-SEC-02 | P9-PO-05 | 9 | Authorization Adapter | AC-SEC-02 | U, I, L |
| P9-SEC-03 | P9-PO-05 | 9 | Principal association service | AC-SEC-03 | U, I |
| P9-SEC-04 | P9-PO-05 | 9 | Principal context validation | AC-SEC-04 | U, I, L |
| P9-SEC-05 | P9-PO-14 | 9 | Action Service | AC-SEC-05, AC-OWN-12 | U, I |
| P9-SEC-06 | P9-PO-06, P9-PO-14 | 9 | REST mutations | AC-SEC-06 | U, I, S |
| P9-SEC-07 | P9-PO-07, P9-PO-14 | 9 | Template Renderer / UI | AC-SEC-07 | U, S, M |
| P9-SEC-08 | P9-PO-07 | 9 | Renderer / persistence | AC-SEC-08 | U, S |
| P9-SEC-09 | P9-PO-16 + BIZ-D021 | 9 | Privacy / renderer / audit | AC-SEC-09 | U, M |
| P9-SEC-10 | P9-PO-17 | 9 | Audit Service | AC-SEC-10 | U, I, S |
| P9-SEC-11 | P9-PO-18 | 9 | Analytics/export scoping | AC-SEC-11 | U, I |
| P9-SEC-12 | P9-PO-16, P9-PO-17 | 9 | Provider/audit redaction | AC-SEC-12 | S, M |
| P9-SEC-13 | P9-PO-29 | 9 | Template allow-list / authorization | AC-SEC-13 | U, S, M |

## 27. Notification lifecycle

| Requirement | Approved source | Spec § | Architecture component | Acceptance criteria | Test category |
|---|---|---|---|---|---|
| P9-LC-01 | P9-PO-02, P9-PO-03 | 10 | Event Intake API | AC-LC-01 | U, I |
| P9-LC-02 | P9-PO-02 | 10 | Classification service | AC-LC-01 | U, I |
| P9-LC-03 | P9-PO-02, P9-PO-05 | 10 | Recipient Resolver / Authorization | AC-LC-02, AC-OWN-11 | U, I |
| P9-LC-04 | P9-PO-02, P9-PO-09 | 10 | Classification service | AC-LC-03 | U, I |
| P9-LC-05 | P9-PO-02, P9-PO-07 | 10 | Template Renderer | AC-LC-03 | U, I |
| P9-LC-06 | P9-PO-02 | 10 | Persistence | AC-LC-03 | U, I |
| P9-LC-07 | P9-PO-02, P9-PO-10 | 10 | Retention Resolver | AC-LC-03 | U, I |
| P9-LC-08 | P9-PO-02, P9-PO-04 | 10 | Delivery Orchestrator | AC-LC-04 | U, I |
| P9-LC-09 | P9-PO-06 | 10 | Read-state service | AC-LC-04 | U, I |
| P9-LC-10 | P9-PO-14 | 10 | Action Service | AC-LC-04 | U, I |
| P9-LC-11 | P9-PO-12 | 10 | Retry/failure handling | AC-LC-05 | U, Q |
| P9-LC-12 | P9-PO-17 | 10 | Audit Service | AC-LC-06 | U, I |
| P9-LC-13 | P9-PO-02, P9-PO-12 | 10 | Lifecycle state model | AC-LC-07 | U, I, C |

---

## 28. Objectives and open questions

### 28.1 Objectives

Objectives are directional and are realized through the normative
requirements. They are not independently acceptance-gated.

| Objective | Realized by |
|---|---|
| P9-OBJ-01 | P9-ENG-01…P9-ENG-06, P9-API-01…P9-API-06 |
| P9-OBJ-02 | P9-EVT-01…P9-EVT-04, P9-SCL-01…P9-SCL-09 |
| P9-OBJ-03 | P9-OWN-01…P9-OWN-12, P9-SEC-01…P9-SEC-13 |
| P9-OBJ-04 | P9-IMP-01…P9-IMP-07, P9-CAT-01…P9-CAT-06, P9-IMPT-01…P9-IMPT-05, P9-RET-01…P9-RET-11, P9-CFG-01…P9-CFG-06 |
| P9-OBJ-05 | P9-DLV-01…P9-DLV-09, P9-SCL-01…P9-SCL-09 |
| P9-OBJ-06 | P9-I18N-01…P9-I18N-07 |
| P9-OBJ-07 | P9-EXT-01…P9-EXT-07, P9-API-01…P9-API-06 |

### 28.2 Resolved product questions (historical)

These former questions were approved on 2026-12-03. They are no longer open;
the rows are retained for decision history and traceability.

| Question | Related requirements | Approved decision | Status |
|---|---|---|---|
| P9-PQ-01 — Vendor In-App surface | P9-AUD-05, P9-OWN-03, P9-CHN-01 | **P9-PO-23** | **RESOLVED** |
| P9-PQ-02 — Principal/Vendor human recipient mapping | P9-OWN-11, P9-OWN-04, P9-API-05 | **P9-PO-24** | **RESOLVED** |
| P9-PQ-03 — supervisor/Principal change behaviour | P9-OWN-12, P9-OWN-08 | **P9-PO-25** | **RESOLVED** |
| P9-PQ-04a — default category seed list | P9-CAT-05, P9-CAT-04 | **P9-PO-26** | **RESOLVED** |
| P9-PQ-04b — default impact labels/levels | P9-IMPT-05 | **P9-PO-27** | **RESOLVED** |
| P9-PQ-04c — default retention durations + archive/delete default | P9-RET-11 | **P9-PO-28** | **RESOLVED** |
| P9-PQ-04d — per-category field allow-list | P9-SEC-13 | **P9-PO-29** | **RESOLVED** |

**Reclassified — not Product Owner questions:** `P9-PQ-05` (audit protection
level) is engineering-resolvable (`P9-TD-11b`, ER-11b) and must satisfy
`P9-AUDT-03`/`P9-AUDT-08` with documented residual risk; `P9-PQ-06` (Email
read-state UI) is an engineering/UI decision (`P9-TD-04b`, ER-04b) over the
approved `P9-RD-05`/`P9-RD-06` model. `P9-TD-07b` (email provider selection)
remains a deferred operational decision. No open Product Owner question remains.

---

## 29. Coverage summary

| Group | Requirements | Acceptance criteria mapped |
|---|---:|---|
| Audience | 5 | AC-AUD-01…AC-AUD-05 |
| Central engine | 6 | AC-ENG-01…AC-ENG-07 |
| Event-driven | 4 | AC-EVT-01…AC-EVT-05 |
| Channels | 5 | AC-CHN-01…AC-CHN-06 |
| Ownership | 12 | AC-OWN-01…AC-OWN-14 |
| Read state | 6 | AC-RD-01…AC-RD-08 |
| Importance | 7 | AC-IMP-01…AC-IMP-07 |
| Categories | 6 | AC-CAT-01…AC-CAT-06 |
| Impact | 5 | AC-IMPT-01…AC-IMPT-05 |
| Retention | 11 | AC-RET-01…AC-RET-13 |
| Administration | 7 | AC-ADM-01…AC-ADM-08 |
| Delivery | 9 | AC-DLV-01…AC-DLV-11 |
| Preferences | 5 | AC-PREF-01…AC-PREF-06 |
| Interactive actions | 8 | AC-ACT-01…AC-ACT-08 |
| Bulk | 6 | AC-BULK-01…AC-BULK-08 |
| System/security | 4 | AC-SYS-01…AC-SYS-04 |
| Audit | 8 | AC-AUDT-01…AC-AUDT-08 |
| Analytics | 4 | AC-AN-01…AC-AN-06 |
| Localization | 7 | AC-I18N-01…AC-I18N-07 |
| Scalability | 9 | AC-SCL-01…AC-SCL-09 |
| Module API | 6 | AC-API-01…AC-API-06 |
| Extension | 7 | AC-EXT-01…AC-EXT-07 |
| Non-functional | 9 | AC-NFR-01…AC-NFR-09 |
| Configuration | 6 | AC-CFG-01…AC-CFG-06 |
| Security/privacy | 13 | AC-SEC-01…AC-SEC-13 |
| Lifecycle | 13 | AC-LC-01…AC-LC-07 |
| **Total** | **188** | **199 criteria** |

**Coverage result:** all 188 normative requirements are mapped. No product
question remains open. The former questions `P9-PQ-01…04d` are resolved by
`P9-PO-23…29`; `P9-PQ-05` and `P9-PQ-06` are engineering decisions. Their related
requirements remain mapped.

---

## 30. Verification notes

- This matrix is a **documentation artifact**; executed test evidence is in
  [IMPLEMENTATION_REPORT.md](IMPLEMENTATION_REPORT.md).
- Acceptance criteria were implemented on 2026-12-04: **199/199 contracts**
  verified by executed unit/static/component automation; **170/199** additionally
  specify a live integration/E2E/load variant that is **BLOCKED** in this
  environment. The phase is **NOT owner-accepted**.
- T5 and the Phase 4.7 durable-ledger obligation remain visible in
  [DECISIONS.md](DECISIONS.md) §6 and
  [IMPLEMENTATION_READINESS.md](IMPLEMENTATION_READINESS.md) §2.
- No source, test, build or configuration file was modified by the original
  documentation mission; the later implementation is recorded separately.
