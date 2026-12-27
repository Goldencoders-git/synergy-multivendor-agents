# Synergy Multivendor Agents

A WordPress / WooCommerce commercial-agents plugin with **optional**
multivendor-provider integration (Dokan is the only initially authorized
provider) that adds commercial "agent" roles — **Representatives**,
**Affiliates** and **Marketers** — with attribution, commission
calculation, a durable financial journal and a settlement engine.

- **Plugin name:** Synergy Multivendor Agents (`synergy-multivendor-agents.php`, header version 1.0.1)
- **Author:** Babak Masroornia — GPL-2.0-or-later
- **Requires:** WordPress ≥ 5.2, WooCommerce; PHP ≥ 7.4 (supported and tested on PHP 7.4.33 and 8.2.27). A multivendor provider is optional — Dokan is the only initially authorized provider and must be reached through a provider adapter.
- **Text domain:** `synergy-ma-trans`

## What it does

1. **Commercial roles & agreements** — enrollment, lifecycle, and
   agreement management for representatives, affiliates and marketers,
   each as an optional, fail-closed module.
2. **Attribution & commission engine** — attributes orders to a commission
   source (active affiliate agreement or active marketer assignment),
   computes commissions (`percent` / `fixed`), and registers commission
   obligations in the financial engine.
3. **Financial engine & settlement** — a durable, append-only financial
   journal with idempotent, claim-bound operations; refund accounting;
   representative funding gates; allocation; approval, payment (bounded,
   idempotent, provider-abstracted) and reconciliation of settlement batches.

## Documentation entry points

| Document | Purpose |
|---|---|
| [ROADMAP.md](./docs/ROADMAP.md) | Approved project phases and the verified status of each |
| [PROJECT_STATUS.md](./docs/PROJECT_STATUS.md) | Current verified status, active mission, blockers, next authorized steps |
| [DECISIONS.md](./docs/decisions/DECISIONS.md) | Index of owner-approved decisions (IDs, dates, links) |
| [ARCHITECTURE.md](./docs/architecture/ARCHITECTURE.md) | Verified architecture, module boundaries, technical contracts |
| [QA_EVIDENCE.md](./docs/testing/QA_EVIDENCE.md) | Test evidence, runtimes, blocked/deferred verification |
| [GOVERNANCE.md](./docs/governance/GOVERNANCE.md) | Rules that govern phase work, decisions and evidence |
| [CHANGELOG.md](./docs/CHANGELOG.md) | History record for documentation and governance milestones |
| [docs/testing/](docs/testing/) | Release gates, test matrix, test architecture (detailed operational docs) |
| [docs/decisions/](docs/decisions/) | Detailed owner-decision records (P7.4, P7.5, Phase 8 scope, Phase 8.2 correction and final proposal, Phase 8 Principal entity, delegation & cardinality, and the project-wide BIZ-D001…BIZ-D027 business decisions); navigation index at [docs/decisions/README.md](docs/decisions/README.md) |
| [docs/domain/](docs/domain/) | Current approved business specifications by domain: Representatives, Marketers, Customer management, Attribution & commissions, Goals & bonuses, Product catalogue, Portal & authorization |

## Repository layout

```
src/
  Core/            Kernel, identity, access, events, contracts, modules,
                   financial engine, notifications, plugin bootstrap, logging
  Commercial/      Representatives, Affiliates, Marketers, Attribution,
                   Settlement, Shared (phase 5–7 business modules)
  Management/      Legacy management surface (product/withdraw/user APIs)
  AdminApp/        Admin REST surface
frontend-admin/    React admin application (MUI + Redux Toolkit + i18next, fa/en, RTL)
assets/src/        Legacy/support front-end sources; build output in build/
templates/         PHP templates
tests/             unit/ (framework-free PHP suites), integration/ (PHPUnit,
                   skips until an isolated WP env exists), integration-http/,
                   js/, cypress/ (component + E2E specs)
docs/              testing/ + decisions/ + domain/ (canonical operational, decision and domain docs)
```

## Development commands

```bash
npm run test:php:static     # static security harness
npm run test:php:unit       # fast unit validation tests
npm run test:php            # static + unit
npm run test:cypress:component  # frontend component battery (approved standard)
npm run test:cypress:e2e    # env-gated E2E (self-skips without SMA_E2E_BASE_URL)
npm run lint                # eslint frontend-admin
npm run build               # webpack production build
```

The full quality bar is defined in
[docs/testing/release-gates.md](docs/testing/release-gates.md); the suite
inventory and change-type mapping live in
[docs/testing/test-matrix.md](docs/testing/test-matrix.md).

## Governance

All phase work is governed by [GOVERNANCE.md](./docs/governance/GOVERNANCE.md): every phase
needs an authorized scope before work begins, phase status is evidence-based,
owner decisions carry stable decision IDs, and proposals are never presented
as approvals. New agents must read the canonical documents above before
planning or changing code.
