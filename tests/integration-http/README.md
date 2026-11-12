# Integration-HTTP Harness (Phase 1.3.1; expanded in Phase 1.4)

Black-box HTTP contract harness for the **disposable local WordPress install at
`http://projects.test`**. It is the transport-level counterpart of the PHPUnit
integration suite (`tests/integration/`) and covers the 15 contracts that
do NOT require Dokan (12 core + R6/A8/A9 added in Phase 1.4), plus 3
Dokan-gated contracts that are reported as `[SKIP-EXPECTED]` while Dokan
remains inactive. The Phase 1.4 additions are **mock-validated only**
(`--selftest`/`--selftest-fault`/`--dry-run` green on both PHP runtimes);
the live run remains approval-gated.

This directory is **additive test infrastructure only**. It is never loaded by
production code, and it never modifies `src/`, the PHPUnit configuration, or
any pre-existing test.

---

## Why this exists

Phase 1.3 (strategy reassessment) decided to extend TestBench coverage with a
harness that exercises the plugin over real HTTP — the way a browser or a
plain API client would see it — while keeping the running suite's guarantees:

- **Host pinning.** Every request is re-validated to `projects.test`. A base
  URL or request target pointing anywhere else, or to a non-default port, is
  refused. Redirects are NEVER followed; 3xx responses are returned verbatim.
- **State integrity on every denied/invalid write.** Before/after snapshots
  (read-only, through WP-CLI) must be identical or the contract FAILS.
- **Only harness-owned fixtures are touched by state-changing tests.** A5
  (self-service conversion) and A7 (edit_users-holder conversion) intentionally
  change roles — but only on the `sma_it_`-prefixed users created by this
  harness, cleaned up afterwards.
- **No secret is ever printed.** Credentials live in a file outside the
  project (or in environment variables) and are only ever referenced by name.
- **Dokan is never auto-activated.** S1–S3 stay `[SKIP-EXPECTED]` with reasons.

## Files

| File             | Role                                                        |
|------------------|-------------------------------------------------------------|
| `PREFLIGHT.md`   | Stage-A findings: REST/AJAX contract evidence, host checks, source references. |
| `http.php`       | cURL transport, host pinning, `SMA_IT_Response`.            |
| `client.php`     | Real client (cookie logins, nonce scraping, snapshots), `SMA_IT_MockClient` for `--selftest`. |
| `contracts.php`  | Engine + 15 live contracts (R6/A8/A9 since Phase 1.4) + 3 Dokan skip entries. |
| `run.php`        | CLI runner (modes below).                                   |
| `fixtures-wp.php`| WP-CLI `eval-file` payload: `create` / `statecheck` / `teardown`. |
| `README.md`      | This file.                                                  |

## Prerequisites

- Windows (WAMP) with both harness runtimes on disk:
  - `D:\wamp64\bin\php\php8.2.27\php.exe` (PATH `php`)
  - `D:\wamp64\bin\php\php7.4.33\php.exe`
- WP-CLI: `D:\wp-cli\wp.bat` (on `PATH` as `wp`).
- The local site answering at `http://projects.test` (hosts file:
  `127.0.0.1 projects.test`), with WooCommerce and this plugin active, and
  **dokan-lite inactive**.
- A directory **outside this project** for the credentials file, e.g.
  `%USERPROFILE%\.sma-it\` (the runner refuses paths inside the project).

## Fixture credentials lifecycle (approve-first workflow)

Creating fixtures and running the live suite are **explicitly gated** steps —
do NOT run them without approval. When a live run IS approved:

1. **Create fixtures** (mutating; writes credentials file, never stdout):

   ```powershell
   $env:SMA_IT_CREDENTIALS_OUT = "$env:USERPROFILE\.sma-it\projects-test-credentials.txt"
   wp eval-file tests\integration-http\fixtures-wp.php create --url=http://projects.test
   ```

   Creates `sma_it_admin` (administrator), `sma_it_customer1` (customer),
   `sma_it_customer2` (customer + unrelated `editor` role), `sma_it_subscriber`
   (subscriber), `sma_it_listuser` (editor + `list_users` cap), and one orphan
   `product_variation` whose parent post `987654321` does not exist
   (marker meta `sma_it_fixture` on every fixture).

2. **Live run** (reads the credentials file; mutates only harness fixtures):

   ```powershell
   $env:SMA_IT_CREDENTIALS = "$env:USERPROFILE\.sma-it\projects-test-credentials.txt"
   php tests\integration-http\run.php
   ```

   Note A5/A7 change roles (customer2 → representative; customer1 →
   representative). Re-running therefore requires step 3 then step 1 first.

3. **Teardown** (mutating; deletes ONLY marker+prefix-disciplined records,
   refuses anything else, verifies nothing is left):

   ```powershell
   wp eval-file tests\integration-http\fixtures-wp.php teardown --url=http://projects.test
   ```

## Non-mutating modes (safe any time)

```powershell
php tests\integration-http\run.php --preflight     # reads /wp-json/, asserts synergy/v1 namespace
php tests\integration-http\run.php --selftest      # full engine vs canned mock; no network
php tests\integration-http\run.php --selftest-fault# proves a corrupted response is caught
php tests\integration-http\run.php --dry-run       # lists the 15 entries, sends nothing
```

`--preflight` performs exactly one `GET /wp-json/` with no credentials and no
cookies; it is a read.

## Contract map

- **R1** updateproduct route anonymity/role gate denies cleanly (401/403).
- **R2** gettotalusers requires `list_users`; `edit_users` accounts are hidden
  from list-only callers.
- **R3** invoice/get-code is always 503 and never leaks token material.
- **R4** invoice/verify is always 503 and never leaks OTP/token material.
- **R5** updateproduct fails closed on a broken-parent variation (orphan
  fixture); snapshot before/after identical.
- **A1–A3** missing / invalid / foreign-session nonce must deny and convert
  nobody (snapshot-verified).
- **A4** logged-out caller: core `admin-ajax.php` gate answers
  `wp_die('0', 400)` (the action has no `nopriv` handler); snapshot-verified.
  Handler-level 401 wording stays covered by the PHPUnit suite in-process.
- **A5** valid self-service conversion succeeds AND preserves the unrelated
  `editor` role (SEC-005 property).
- **A6** a customer cannot convert another account; target snapshot unchanged.
- **A7** an `edit_users` holder converts a fixture target; unknown target id
  returns 400 and is treated as failure, never fabricated success.
- **R6** (Phase 1.4) updateproductbybot route gates: 401 anonymous /
  403 without `manage_woocommerce`; the mock matches this route BEFORE the
  `updateproduct` branch (`/updateproductbybot` contains the latter string).
- **A8** (Phase 1.4) repeated self conversion answers success again and is
  exactly idempotent — roles converge to exactly one `representative`, no
  duplicates, unrelated roles survive.
- **A9** (Phase 1.4) malformed `data` (garbage / negative / decimal) resolves
  to SELF per the production strict-digit contract: the caller's own
  conversion succeeds; the admin keeps `administrator` and gains
  `representative` — never a fabricated other target.
- **S1–S3** Dokan: skip-expected (needs vendor fixtures + active Dokan).

Environment variables honored by the live runner (all optional except
credentials): `SMA_IT_BASE_URL` (default `http://projects.test`),
`SMA_IT_WP_CLI`, `SMA_IT_WP_ROOT`. Credentials come from
`SMA_IT_CREDENTIALS` (file) or direct `SMA_IT_*` variables — file mode is
strongly preferred because the keys never sit in shell history.

## Failure handling

- Transport failure, non-2xx where 2xx expected, wrong `data.status`, JSON
  body mismatch, tampered state, or a fixture snapshot that cannot be read
  all produce `[FAIL]` with detail lines; the runner exits `1`.
- Missing/incomplete credentials, non-pinned host, unknown CLI argument:
  exit `2` with a config message (never run, never mutate).
- If teardown's final verification query is not empty, teardown exits non-zero
  and says so — investigate manually before deleting anything.
- The harness refuses to guess: malformed credentials files and non-fixture
  statecheck targets abort with an explicit refusal message.

## Known environment issues discovered while validating (2026-10-27)

These are **pre-existing machine/environment findings**, neither caused by nor
fixable inside this plugin's tree:

1. **Ambient HTTP proxy intercepts `.test` hosts.** The environment exports
   `HTTP_PROXY`/`HTTPS_PROXY`/`ALL_PROXY = http://127.0.0.1:8081` with
   `NO_PROXY` only covering `localhost,127.0.0.1,::1`. Any default
   proxy-respecting client (curl, Python, PHP cURL) therefore re-routes
   `http://projects.test` through that proxy, which returns an empty reply.
   The harness defends itself: `http.php` always sets `CURLOPT_PROXY=''`
   (proxies off for harness traffic regardless of environment).
2. **WordPress PHP requests hang when connecting via the IPv4 loopback.**
   With the proxy disabled, static files on the `projects.test` vhost answer
   in <100 ms over `127.0.0.1`, but any WordPress front-controller request
   (`/`, `/wp-json/`, `wp-login.php`) never completes over `127.0.0.1`, while
   the identical request over **`[::1]`** (same Apache, same vhost) answers
   HTTP 200 in ~2–3 s. The hosts file contains a commented-out
   `# ::1 projects.test` line.
   - **Recommended fix (user-side, one line):** enable `::1 projects.test`
     in `C:\Windows\System32\drivers\etc\hosts` (and reboot/re-resolve) so
     the domain resolves over IPv6 first.
   - **Harness escape hatch (no pinning weakened):** set
     `SMA_IT_CONNECT_HOST=::1`. This rewires only the TCP connection target
     (cURL `CONNECT_TO`); the URL, HTTP Host header, and any TLS SNI remain
     `projects.test`, and only `::1` / `127.x` literals are accepted — the
     target can never leave the loopback. Live runs must NOT proceed until
     one of these two makes `--preflight` green.
3. Note this means `--preflight` currently FAILS on the default config (exit
   1, curl 28 timeout) and SUCCEEDS with `SMA_IT_CONNECT_HOST=::1`
   (HTTP 200, `synergy/v1` present, 22 routes advertised — verified 2026-10-27).

## Safety invariants (as enforced)

1. Base host pinned to `projects.test`; redirects never followed; TLS never
   disabled.
2. `create` refuses to run if harness fixtures already exist (idempotency
   guard); teardown refuses marker records outside the `sma_it_` discipline.
3. Credentials / passwords exist only in the credentials file on disk and are
   never echoed by any mode (`create` prints counts and names only).
4. Only run-created resources are deleted; pre-existing site records are
   never modified outside the two approved role conversions (A5/A7) which act
   on harness-owned users only.
5. Nothing here is runnable from a web request (`run.php` asserts CLI SAPI;
   `fixtures-wp.php` asserts WP-CLI/AbsPath context).
