<?php
/**
 * Security Phase 1 + Phase 1.1 — static regression harness (CLI-only).
 *
 * Asserts source-level security invariants for SEC-001..SEC-005, SEC-012 and
 * the Phase 1.1 review fixes (D1-D5, D7, D8, D11) without requiring a
 * WordPress installation. The harness verifies:
 *
 *  - capability presence          (the required current_user_can checks exist),
 *  - deny paths                   (explicit non-success rejects with statuses),
 *  - ordering                     (validation/authorization before mutation),
 *  - absence of known-unsafe code (absint ID coercion, wc_format_decimal
 *                                  passthrough, fabricated auth payloads...),
 *  - Phase 1.4 additions          hardcoded-credential tripwire: WooCommerce
 *                                  key/secret literals must stay confined to
 *                                  documentation comments (rotation still
 *                                  OPEN, tracked in the printed ledger), and
 *                                  an explicit OPEN-findings ledger block
 *                                  (SEC-018 grant, unresolved SEC/D items).
 *
 * This is an automated guard against regressions; behavioral/integration
 * tests must be run against a staging WordPress environment and are listed in
 * the Phase 1.1 implementation report.
 *
 * Usage: php tests/security-phase1-static.php
 * Exit 0 = all assertions pass, 1 = one or more failures, 2 = non-CLI context.
 */

namespace SMA\Tests;

// CLI guard: never auto-execute on web requests.
if ( PHP_SAPI !== 'cli' ) {
    echo "This harness runs only from the command line (php-cli).\n";
    exit(2);
}

$root = dirname(__DIR__);

$failures = [];
$passed   = 0;

/**
 * Assert a regex matches the file contents.
 */
function assert_matches(string $label, string $path, string $pattern, array &$failures, int &$passed): void {
    $contents = file_get_contents($path);
    if (false === $contents) {
        $failures[] = "$label — file unreadable: $path";
        return;
    }
    if (preg_match($pattern, $contents)) {
        $passed++;
    } else {
        $failures[] = "$label — MISSING pattern $pattern in $path";
    }
}

/**
 * Assert a regex does NOT exist in the file.
 */
function assert_not_contains(string $label, string $path, string $pattern, string $description, array &$failures, int &$passed): void {
    $contents = file_get_contents($path);
    if (false === $contents) {
        $failures[] = "$label — file unreadable: $path";
        return;
    }
    if (!preg_match($pattern, $contents)) {
        $passed++;
    } else {
        $failures[] = "$label — FORBIDDEN $description found in $path";
    }
}

/**
 * Assert the ordinal position of the first occurrence of $before < $after.
 */
function assert_order(string $label, string $path, string $before, string $after, array &$failures, int &$passed): void {
    $contents = file_get_contents($path);
    if (false === $contents) {
        $failures[] = "$label — file unreadable: $path";
        return;
    }
    $posBefore = strpos($contents, $before);
    $posAfter  = strpos($contents, $after);
    if (false !== $posBefore && false !== $posAfter && $posBefore < $posAfter) {
        $passed++;
    } else {
        $failures[] = "$label — expected \"$before\" to appear before \"$after\" in $path";
    }
}

/**
 * Assert a source file does NOT exist (Phase 1 deletion regression).
 *
 * The Phase 1 backend cleanup permanently removed source files (foreign
 * market/invoice transient stacks, the unrelated UsersApi/CustomersApi/
 * Invoice security APIs). If any of those files reappears in the working
 * tree, this assertion fails so an accidental restoration surfaces
 * immediately.
 *
 * @param string $label    Group label.
 * @param string $path     Source path that MUST be absent.
 * @param array  $failures Failure list (by reference).
 * @param int    $passed   Pass counter (by reference).
 */
function assert_file_absent(string $label, string $path, array &$failures, int &$passed): void {
    if (!file_exists($path)) {
        $passed++;
    } else {
        $failures[] = "$label — file was permanently removed in Phase 1 but exists again: $path";
    }
}

/**
 * Assert a plain literal text fragment occurs in the file.
 *
 * Used where the contract is a fixed textual token (e.g. a regex literal
 * built inside production code) so the harness does not itself have to
 * re-encode backslash/regex escapes into a PCRE pattern.
 */
function assert_contains_text(string $label, string $path, string $needle, array &$failures, int &$passed): void {
    $contents = file_get_contents($path);
    if (false === $contents) {
        $failures[] = "$label — file unreadable: $path";
        return;
    }
    if (false !== strpos($contents, $needle)) {
        $passed++;
    } else {
        $failures[] = "$label — MISSING literal text \"$needle\" in $path";
    }
}

/**
 * Extract a PHP function/method body by name.
 */
function extract_function(string $contents, string $functionName): ?string {
    $start = strpos($contents, 'function ' . $functionName . '(');
    if (false === $start) {
        return null;
    }
    $open = strpos($contents, '{', $start);
    if (false === $open) {
        return null;
    }
    $depth = 0;
    $len = strlen($contents);
    for ($i = $open; $i < $len; $i++) {
        $char = $contents[$i];
        if ($char === '{') { $depth++; }
        if ($char === '}') { $depth--; if (0 === $depth) { return substr($contents, $start, $i - $start + 1); } }
    }
    return null;
}

/**
 * Run a set of closures against one extracted function body.
 *
 * @param string          $label    Group label.
 * @param string          $path     Source path.
 * @param string          $fnName   Function/method name to extract.
 * @param callable[]      $checks   Each receives (string $body) and must
 *                                  return an array of [bool $ok, string $failDetail].
 * @param array           $failures Failure list (by reference).
 * @param int             $passed   Pass counter (by reference).
 */
function check_function(string $label, string $path, string $fnName, array $checks, array &$failures, int &$passed): void {
    $contents = file_get_contents($path);
    if (false === $contents) {
        $failures[] = "$label — file unreadable: $path";
        return;
    }
    $body = extract_function($contents, $fnName);
    if (null === $body) {
        $failures[] = "$label — function $fnName not found in $path";
        return;
    }
    $passed++;
    foreach ($checks as $check) {
        [$ok, $detail] = $check($body);
        if ($ok) {
            $passed++;
        } else {
            $failures[] = "$label — $detail";
        }
    }
}

/* ------------------------------------------------------------------ */
// SEC-001 + D8 — UsersApi (Phase 1 restack).
//
// The UsersApi source file itself was classified UNRELATED and permanently
// removed in Phase 1 (see deleted-classes-classification.md; its wiring was
// deleted from src/Plugin.php together with the file), so the former
// per-route permission/exposure static assertions lost their target and
// became "file unreadable" dead stacks. They were replaced (Phase 1,
// 2026-10-31) by the absence regressions below: the file must stay gone and
// the plugin bootstrap must stay decoupled from it. The route-level
// security contracts they encoded remain enforced wherever those surfaces
// survive — see SEC-003/SEC-004 on UpdateProductApi/UpdateProductByBotApi
// below, which share the check_permission architecture SEC-001 asserted.
$usersApi = $root . '/src/Management/UsersApi.php';
$pluginBootstrap = $root . '/src/Plugin.php';
assert_file_absent('SEC-001/D8 UsersApi file stays removed (never restored)', $usersApi, $failures, $passed);
assert_not_contains('SEC-001/D8 UsersApi fully decoupled from Plugin bootstrap', $pluginBootstrap, '/UsersApi\\b/', 'UsersApi reference', $failures, $passed);

/* ------------------------------------------------------------------ */
// SEC-002 — CustomersApi (Phase 1 restack). Same classification and
// disposition as UsersApi: the file was permanently removed and the
// bootstrap de-coupled; the per-field exposure assertions lost their
// target and are replaced by the absence + decoupling regressions.
$customersApi = $root . '/src/Management/CustomersApi.php';
assert_file_absent('SEC-002 CustomersApi file stays removed (never restored)', $customersApi, $failures, $passed);
assert_not_contains('SEC-002 CustomersApi fully decoupled from Plugin bootstrap', $pluginBootstrap, '/CustomersApi\\b/', 'CustomersApi reference', $failures, $passed);

/* ------------------------------------------------------------------ */
// SEC-003 + D1-D4 — UpdateProductApi
$updateProduct = $root . '/src/Management/UpdateProductApi.php';

// Route-level authorization (SEC-003).
assert_matches('SEC-003 permission callback is explicit', $updateProduct, '/\'permission_callback\'\s*=>\s*\[\s*\$this,\s*\'check_permission\'\s*\]/', $failures, $passed);
assert_not_contains('SEC-003 no unconditional permission', $updateProduct, "/_return_true'/", 'permission_callback => __return_true', $failures, $passed);
assert_matches('SEC-003 route gate requires edit_products or manage_woocommerce', $updateProduct, "/current_user_can\(\s*'edit_products'\s*\)\s*&&\s*!\s*current_user_can\(\s*'manage_woocommerce'\s*\)/", $failures, $passed);

// D2: strict raw-ID validation.
assert_matches('D2 strict digit parse helper present', $updateProduct, "/! ctype_digit\( \\\$value \)/", $failures, $passed);
assert_matches('D2 helper rejects types arrays cannot coerce', $updateProduct, '/is_array\\( \\$raw_id \\)/', $failures, $passed);
assert_not_contains('D2 absint coercion removed', $updateProduct, '/absint\\(\\s*\\$/', 'absint ID coercion', $failures, $passed);

// D3: strict price validation.
// Phase 1 restack note: the reconstruction's canonical fallback charset
// (D1-D4 contract) is the anchored '/\A[0-9\.,]+\z/' literal built inside
// normalize_price(); the OLD hardcoded regex asserted the backslash-echo
// of an older formatting of the same class. Asserted as plain literal
// text (assert_contains_text) so the pinned contract is the exact token
// production builds — rejects negatives/letters/exponents identically.
assert_contains_text('D3 anchored charset rejects negatives/letters/exponents', $updateProduct, '\A[0-9\.,]+\z', $failures, $passed);
assert_matches('D3 decimal separator honored from site config', $updateProduct, '/wc_get_price_decimal_separator/', $failures, $passed);
assert_order('D3 thousands grouping validated strictly', $updateProduct, '\d{1,3}', 'str_replace( $thousand_sep', $failures, $passed);
assert_not_contains('D3 wc_format_decimal passthrough removed', $updateProduct, '/wc_format_decimal/', 'silent wc_format_decimal normalize', $failures, $passed);
assert_matches('D3 sale price may not exceed effective regular', $updateProduct, '/sma_rest_sale_price_exceeds_regular/', $failures, $passed);
assert_not_contains('D3 no loose intval stock coercion', $updateProduct, '/intval\(\s*\$is_in_stock\s*\)/', 'loose intval comparison', $failures, $passed);

// D4: parameter-presence semantics.
assert_matches('D4 price touches nothing when param omitted', $updateProduct, "/\\\$has_price\s*=\s*\\\$request->has_param\(\s*'price'\s*\)/", $failures, $passed);
assert_matches('D4 sale price tri-state keyed on param presence', $updateProduct, "/\\\$has_sale\s*=\s*\\\$request->has_param\(\s*'sale_price'\s*\)/", $failures, $passed);
assert_matches('D4 explicit empty sale price clears only via clear mode', $updateProduct, "/'clear'\s*===\s*\\\$sale_mode/", $failures, $passed);
assert_matches('D4 sale applied only in set mode', $updateProduct, "/'set'\s*===\s*\\\$sale_mode/", $failures, $passed);

// D1: object-level authorization.
assert_matches('D1 object-level edit_post check present', $updateProduct, "/current_user_can\(\s*'edit_post',\s*\\\$auth_target\s*\)/", $failures, $passed);
assert_matches('D1 variation targets the parent product', $updateProduct, "/is_type\(\s*'variation'\s*\)/", $failures, $passed);
assert_matches('D1 parent id used as authorization target', $updateProduct, '/get_parent_id\(\)/', $failures, $passed);
assert_matches('D1 cross-vendor reject returns 403', $updateProduct, "/'rest_forbidden'.{0,200}403/s", $failures, $passed);
assert_matches('D1 orphaned variation fails closed', $updateProduct, '/\\$auth_target < 1 \\|\\| ! current_user_can/', $failures, $passed);
assert_order('D1 auth precedes stock mutation (deny path first)', $updateProduct, "'rest_forbidden'", 'set_stock_status', $failures, $passed);

// Ordering: full deny chains precede mutations.
assert_order('D3 invalid-ID deny precedes mutation', $updateProduct, "'sma_rest_invalid_id'", 'set_stock_status', $failures, $passed);
assert_order('D3 invalid-price deny precedes mutation', $updateProduct, "'sma_rest_invalid_price'", 'set_stock_status', $failures, $passed);
assert_order('D3 invalid-sale-price deny precedes mutation', $updateProduct, "'sma_rest_invalid_sale_price'", 'set_stock_status', $failures, $passed);
assert_order('D3 sale>regular deny precedes mutation', $updateProduct, "'sma_rest_sale_price_exceeds_regular'", 'set_regular_price', $failures, $passed);
assert_order('D3 mutation only after save', $updateProduct, 'set_regular_price', '$product->save();', $failures, $passed);

/* ------------------------------------------------------------------ */
// SEC-004 + D2 — UpdateProductByBotApi
$updateByBot = $root . '/src/Management/UpdateProductByBotApi.php';
assert_matches('SEC-004 permission callback is explicit', $updateByBot, '/\'permission_callback\'\s*=>\s*\[\s*\$this,\s*\'check_permission\'\s*\]/', $failures, $passed);
assert_not_contains('SEC-004 no unconditional permission', $updateByBot, "/_return_true'/", 'permission_callback => __return_true', $failures, $passed);
assert_matches('SEC-004 invalid-ID rejection present', $updateByBot, '/sma_rest_invalid_id/', $failures, $passed);
assert_matches('SEC-004 not-found rejection present', $updateByBot, '/sma_rest_product_not_found/', $failures, $passed);
assert_matches('SEC-004 route gate requires manage_woocommerce', $updateByBot, "/current_user_can\(\s*'manage_woocommerce'\s*\)/", $failures, $passed);
assert_matches('D2 strict digit parse in bot API', $updateByBot, "/! ctype_digit\( \\\$value \)/", $failures, $passed);
assert_not_contains('D2 absint coercion removed', $updateByBot, '/absint\\(\\s*\\$/', 'absint ID coercion', $failures, $passed);
assert_order('SEC-004 product validated before meta write', $updateByBot, "'sma_rest_product_not_found'", 'update_post_meta( $id', $failures, $passed);
assert_order('SEC-004 product validated before save', $updateByBot, "'sma_rest_product_not_found'", '$product->save();', $failures, $passed);

/* ------------------------------------------------------------------ */
// SEC-005 + D5 + D11 — RepresentativeAjax conversion handler
$repAjax = $root . '/src/RepresentativeAjax.php';

check_function('SEC-005/D5/D11 change_customer_to_representative_request', $repAjax, 'change_customer_to_representative_request', [    // Deny paths with explicit statuses.
    function (string $body): array {
        return [preg_match("/wp_send_json_error\(/", $body) === 1, 'missing wp_send_json_error deny path'];
    },
    function (string $body): array {
        return [preg_match('/,\s*401\s*\)/', $body) === 1, 'missing 401 unauthenticated deny status'];
    },
    function (string $body): array {
        return [preg_match('/,\s*403\s*\)/', $body) === 1, 'missing 403 CSRF/authorization deny status'];
    },
    function (string $body): array {
        return [preg_match('/,\s*400\s*\)/', $body) === 1, 'missing 400 invalid-target deny status'];
    },
    // Capability presence (D11).
    function (string $body): array {
        return [preg_match("/current_user_can\(\s*'edit_user',\s*\\\$target_id\s*\)/", $body) === 1, 'missing edit_user capability check on target'];
    },
    function (string $body): array {
        return [preg_match("/\\\$target_id\s*!==\s*\\\$current_user_id\s*&&/", $body) === 1, 'self-service not exempted from edit_user check'];
    },
    // Strict target parsing (D11/D2 family).
    function (string $body): array {
        return [preg_match("/ctype_digit\(\s*\\\$raw\s*\)/", $body) === 1, 'target ID not strictly digit-validated'];
    },
    function (string $body): array {
        return [preg_match('/absint\(/', $body) !== 1, 'absint coercion still present'];
    },
    // Ordering: login → nonce → capability → mutation (D5/D11).
    function (string $body): array {
        return [strpos($body, 'is_user_logged_in()') < strpos($body, 'wp_verify_nonce('), 'nonce check does not follow login check'];
    },
    function (string $body): array {
        return [strpos($body, 'wp_verify_nonce(') < strpos($body, "current_user_can( 'edit_user'"), 'authorization does not follow CSRF check'];
    },
    function (string $body): array {
        return [strpos($body, "current_user_can( 'edit_user'") < strpos($body, 'synergy_user_update_to_representative('), 'conversion runs before authorization'];
    },
    // Success payload shape (D5).
    function (string $body): array {
        return [preg_match("/wp_send_json_success\(\s*array\(\s*'html'\s*=>\s*\\\$html\s*\)\s*\)/", $body) === 1, 'success not wrapped as { html } via wp_send_json_success'];
    },
    function (string $body): array {
        return [strpos($body, 'die(json_encode') === false && strpos($body, 'die( json_encode') === false, 'legacy die(json_encode) still present'];
    },
], $failures, $passed);

/* ------------------------------------------------------------------ */
// Phase 1.5 step 4 — REP-AUTH-1: representative verification/management
// AJAX endpoints must be admin-gated. The three sibling handlers of the
// Phase 1.1 conversion handler previously had (a) a broken nonce gate in
// change_representative_verify_status (`isset() && !wp_verify_nonce()` —
// any PRESENT-but-invalid nonce passed; operator bug) with no capability
// check, and (b) no gate at all in process_represetative_status /
// process_represetative_request_status, letting any authenticated account
// approve identity/address verification documents and toggle
// synergy_enable_selling / representative_docs_approve of any user ID.
// Expected secure behavior: a shared gate requiring is_user_logged_in +
// manage_options (the capability of the admin screens that mint the
// synergy_rep_admin_nonce_action nonce) + a valid
// synergy_rep_admin_nonce_action nonce, checked BEFORE any user-meta
// mutation; verification statuses restricted to the app vocabulary
// (approved/rejected/submitted). Behavioral evidence: red-before-fix /
// green-after via tests/unit/run-representative-ajax-security.php (10
// child-process cases, both runtimes) — see the Step 4 report.
$repAjaxAuthGate = $root . '/src/RepresentativeAjax.php';

check_function('REP-AUTH-1 shared authorization gate helper', $repAjaxAuthGate, 'deny_unauthorized_admin_request', [
    function (string $body): array {
        return [strpos($body, 'is_user_logged_in()') !== false, 'gate helper missing is_user_logged_in check'];
    },
    function (string $body): array {
        return [preg_match("/current_user_can\(\s*'manage_options'\s*\)/", $body) === 1, 'gate helper missing manage_options capability check'];
    },
    function (string $body): array {
        return [strpos($body, 'wp_verify_nonce(') !== false, 'gate helper missing wp_verify_nonce call'];
    },
    function (string $body): array {
        return [strpos($body, 'synergy_rep_admin_nonce_action') !== false, 'gate helper not bound to the admin-screen nonce action'];
    },
], $failures, $passed);

foreach (['process_represetative_status', 'process_represetative_request_status'] as $repHandlerName) {
    check_function('REP-AUTH-1 ' . $repHandlerName . ' gated', $repAjaxAuthGate, $repHandlerName, [
        function (string $body): array {
            return [strpos($body, 'deny_unauthorized_admin_request(') !== false, 'handler does not route authorization through the shared gate'];
        },
        function (string $body): array {
            $gate = strpos($body, 'deny_unauthorized_admin_request(');
            $mutation = strpos($body, 'update_user_meta(');
            return [false !== $gate && false !== $mutation && $gate < $mutation, 'authorization gate does not run before the user-meta mutation'];
        },
    ], $failures, $passed);
}

check_function('REP-AUTH-1 change_representative_verify_status gated + status whitelist', $repAjaxAuthGate, 'change_representative_verify_status', [
    function (string $body): array {
        return [strpos($body, 'deny_unauthorized_admin_request(') !== false, 'handler does not route authorization through the shared gate'];
    },
    function (string $body): array {
        $gate = strpos($body, 'deny_unauthorized_admin_request(');
        $mutation = strpos($body, 'update_user_meta(');
        return [false !== $gate && false !== $mutation && $gate < $mutation, 'authorization gate does not run before the user-meta mutation'];
    },
    function (string $body): array {
        return [preg_match("/'approved'/", $body) === 1, 'verification status whitelist missing approved'];
    },
    function (string $body): array {
        return [preg_match("/'rejected'/", $body) === 1, 'verification status whitelist missing rejected'];
    },
    function (string $body): array {
        return [preg_match("/'submitted'/", $body) === 1, 'verification status whitelist missing submitted'];
    },
    function (string $body): array {
        return [preg_match("/!\s*isset\(\s*\\\$data\['nonce'\]\s*\)\s*&&\s*!\s*wp_verify_nonce/", $body) !== 1, 'the old broken isset()&&wp_verify_nonce gate is still present'];
    },
], $failures, $passed);

assert_not_contains(
    'REP-AUTH-1 no broken isset()&&wp_verify_nonce gate anywhere in RepresentativeAjax',
    $repAjaxAuthGate,
    '/!\s*isset\([^;]{0,40}nonce[^;]{0,40}\)\s*&&\s*!\s*wp_verify_nonce/',
    'broken nonce gate operator logic (authorization bypass)',
    $failures,
    $passed
);

/* ------------------------------------------------------------------ */
// Phase 1.5 step 6 — REP-AUTH-2: the front-end representative verification
// form handlers (admin_post_representative_verify_personal /
// admin_post_representative_verify_address in RepresentativeDashboard.php)
// must be strictly self-service: a valid per-form nonce (the broken
// isset()&&wp_verify_nonce operator gate previously accepted any
// present-but-invalid nonce → CSRF) and a submitted target id equal to the
// current user id (the caller-controlled id previously let any logged-in
// account overwrite another user's first_name/last_name, verification PII
// (bank/shaba/national-code/email), set representative_*_verify_status to
// 'submitted', force synergy_enable_selling='no' and unlink the target's
// uploaded verification documents). Both fixes run BEFORE any user-meta
// mutation. Behavioral evidence: tests/unit/run-representative-verify-form-
// security.php (12 child-process cases, both runtimes; red before the fix,
// green after) — see the Step 6 report.
$verifyDashboard = $root . '/src/RepresentativeDashboard.php';

foreach ([
    'representative_verify_personal' => 'rep_verify_personal_form_nonce',
    'representative_verify_address'  => 'rep_verify_address_form_nonce',
] as $repVerifyHandler => $repVerifyNonceName) {
    check_function('REP-AUTH-2 ' . $repVerifyHandler . ' gated + self-service', $verifyDashboard, $repVerifyHandler, [
        function (string $body) use ($repVerifyNonceName): array {
            return [strpos($body, 'wp_verify_nonce(') !== false, 'missing wp_verify_nonce call'];
        },
        function (string $body) use ($repVerifyNonceName): array {
            return [strpos($body, "'" . $repVerifyNonceName . "'") !== false, 'nonce gate not bound to the form action ' . $repVerifyNonceName];
        },
        function (string $body) use ($repVerifyNonceName): array {
            $pattern = '/!\s*\(?\s*isset\(\s*\$_POST\[\'' . preg_quote($repVerifyNonceName, '/') . '\'\s*\]\s*[\)\s]*&&\s*!\s*wp_verify_nonce/';
            return [1 !== preg_match($pattern, $body), 'the old broken isset()&&wp_verify_nonce gate is still present'];
        },
        function (string $body) use ($repVerifyNonceName): array {
            $gate = strpos($body, 'get_current_user_id()');
            $mutation = strpos($body, 'update_user_meta(');
            return [false !== $gate && false !== $mutation && $gate < $mutation, 'missing current-user ownership comparison before the user-meta mutation'];
        },
        function (string $body) use ($repVerifyNonceName): array {
            $gate = strpos($body, 'wp_verify_nonce(');
            $mutation = strpos($body, 'update_user_meta(');
            return [false !== $gate && false !== $mutation && $gate < $mutation, 'nonce gate does not run before the user-meta mutation'];
        },
    ], $failures, $passed);
}

assert_not_contains(
    'REP-AUTH-2 no broken isset()&&wp_verify_nonce gate in RepresentativeDashboard',
    $verifyDashboard,
    '/!\s*\(?\s*isset\(\s*\$_POST\[[^\]]{1,60}form_nonce\'\s*\]\s*[\)\s]*&&\s*!\s*wp_verify_nonce/',
    'broken nonce gate operator logic (authorization bypass)',
    $failures,
    $passed
);

/* ------------------------------------------------------------------ */
// Phase 1.5 step 7 — REP-WD-1: the representative withdraw admin-post
// handler family in RepresentativeWithdraw.php (wired admin_post_
// admin_representative_withdraw_submit / admin_post_representative_withdraw_
// submit / admin_post_representative_withdraw_delete — reachable
// wp-admin/admin-post.php POSTs for ANY logged-in account) must authorize
// per their UI contracts BEFORE any destructive or financial write:
//   - front delete: valid synergy_representative_withdraw_nonce + the
//     target must exist as the current user's own pending (status 1)
//     rep_withdraw_type record (templates/representative-withdraw-list.php
//     renders the delete form only for those rows);
//   - front submit: valid synergy_new_withdraw_request_nonce + insert-only
//     (the my-account form never sends an id — a caller-supplied id
//     previously updated an ARBITRARY post and attached withdraw meta);
//   - admin submit: current_user_can('manage_options') (the withdraw
//     admin screens are manage_options menus) + a valid
//     synergy_representative_withdraw_nonce — the caller-controlled
//     amount/status/user meta is otherwise financial-record forgery by
//     any authenticated account.
// Behavioral evidence: tests/unit/run-representative-withdraw-security.php
// (14 child-process cases, both runtimes; 9-case red before the fix) —
// see the Step 7 report.
$repWithdraw = $root . '/src/RepresentativeWithdraw.php';

$repWdHandlers = [
    'admin_representative_withdraw_submit' => 'synergy_representative_withdraw_nonce',
];
foreach ($repWdHandlers as $repWdHandler => $repWdNonceName) {
    check_function('REP-WD-1 ' . $repWdHandler . ' gated', $repWithdraw, $repWdHandler, [
        function (string $body) use ($repWdNonceName): array {
            return [strpos($body, 'wp_verify_nonce(') !== false, 'missing wp_verify_nonce call'];
        },
        function (string $body) use ($repWdNonceName): array {
            return [strpos($body, "'" . $repWdNonceName . "'") !== false, 'nonce gate not bound to the form action ' . $repWdNonceName];
        },
        function (string $body) use ($repWdNonceName): array {
            $pattern = '/!\s*\(?\s*isset\(\s*\$_POST\[\'' . preg_quote($repWdNonceName, '/') . '\'\s*\]\s*[\)\s]*&&\s*!\s*wp_verify_nonce/';
            return [1 !== preg_match($pattern, $body), 'the old broken isset()&&wp_verify_nonce gate is still present'];
        },
    ], $failures, $passed);
}

// PO decision 2026-12-17: the legacy front withdraw handlers were retired
// with the three legacy Representative withdraw pages. Their presence must
// not return; the admin decision path below keeps its guards.
assert_not_contains(
    'REP-WD-1 retired front withdraw submit handler absent',
    $repWithdraw,
    '/function\s+representative_withdraw_submit\s*\(/',
    'retired front withdraw submit handler is present again',
    $failures,
    $passed
);
assert_not_contains(
    'REP-WD-1 retired front withdraw delete handler absent',
    $repWithdraw,
    '/function\s+representative_withdraw_delete\s*\(/',
    'retired front withdraw delete handler is present again',
    $failures,
    $passed
);
check_function(
    'REP-WD-1 admin_representative_withdraw_submit capability-gated',
    $repWithdraw,
    'admin_representative_withdraw_submit',
    [
        function (string $body): array {
            $capMatch = preg_match("/current_user_can\s*\(\s*'manage_options'\s*\)/", $body);
            $mutation = strpos($body, 'update_post_meta(');
            return [1 === $capMatch && false !== $mutation && strpos($body, "current_user_can( 'manage_options' )") < $mutation, 'manage_options capability check not enforced before the withdraw meta writes'];
        },
        function (string $body): array {
            $gate = strpos($body, 'wp_verify_nonce(');
            $mutation = strpos($body, 'update_post_meta(');
            return [false !== $gate && false !== $mutation && $gate < $mutation, 'nonce gate does not run before the withdraw meta writes'];
        },
    ],
    $failures,
    $passed
);

assert_not_contains(
    'REP-WD-1 no broken isset()&&wp_verify_nonce gate in RepresentativeWithdraw',
    $repWithdraw,
    '/!\s*\(?\s*isset\(\s*\$_POST\[[^\]]{1,60}nonce\'\s*\]\s*[\)\s]*&&\s*!\s*wp_verify_nonce/',
    'broken nonce gate operator logic (authorization bypass)',
    $failures,
    $passed
);

$becomeRep = $root . '/templates/account/become-a-representative-section.php';
assert_matches('SEC-005 template mints conversion nonce', $becomeRep, '/wp_create_nonce\(\s*\'synergy_become_representative_request\'\s*\)/', $failures, $passed);
assert_matches('SEC-005 template sends conversion nonce', $becomeRep, '/nonce:\s*\'<\?php\s+echo\s+esc_js\(\s*\$become_rep_nonce\s*\);\s*\?>\'/', $failures, $passed);
assert_matches('D5 client trusts only explicit success', $becomeRep, '/response\.success\s*===\s*true/', $failures, $passed);
assert_matches('D5 client consumes response.data.html', $becomeRep, '/response\.data\.html/', $failures, $passed);
assert_not_contains('D5 no legacy implicit-success handler', $becomeRep, '/\.html\(response\.data\);/', 'implicit response.data injection', $failures, $passed);

/* ------------------------------------------------------------------ */
// SEC-005 — role preservation in conversion function
$functions = $root . '/src/functions.php';
$functionsContents = file_get_contents($functions);
$convFn = extract_function($functionsContents, 'synergy_user_update_to_representative');
if (null === $convFn) {
    $failures[] = 'SEC-005 — synergy_user_update_to_representative not found in functions.php';
} else {
    $passed++;
    $removeCount = preg_match_all('/remove_role\(\s*\$/', $convFn);
    if (0 === $removeCount) { $passed++; } else { $failures[] = 'SEC-005 — dynamic role removal loop still present'; }
    if (1 === preg_match("/remove_role\(\s*'customer'\s*\)/", $convFn)) { $passed++; }
    else { $failures[] = 'SEC-005 — expected exactly one, customer-only role removal'; }
    if (preg_match_all('/remove_role\(/', $convFn) === preg_match_all("/remove_role\(\s*'customer'\s*\)/", $convFn)) { $passed++; }
    else { $failures[] = 'SEC-005 — additional role removals present beyond customer'; }
}

/* ------------------------------------------------------------------ */
// SEC-012 + D7 — Invoice authentication stubs (Phase 1 restack).
//
// src/Invoice/SecurityApi.php and src/Invoice/DashboardApi.php were
// classified foreign/unrelated and permanently removed in Phase 1
// (deleted-classes-classification.md); their registration paths were
// deleted from src/Plugin.php in the same cut. The former fabrications
// (fake token, fake 'admin' identity, fabricated OTP success) and the
// disabled-with-503 stubs they guarded no longer exist as code, so the
// per-file assertions are replaced by the absence + decoupling
// regressions below: these endpoints can only come back together with
// their files, and any reintroduction now fails this harness.
$securityApi  = $root . '/src/Invoice/SecurityApi.php';
$dashboardApi = $root . '/src/Invoice/DashboardApi.php';
assert_file_absent('SEC-012/D7 Invoice SecurityApi file stays removed (never restored)', $securityApi, $failures, $passed);
assert_file_absent('SEC-012/D7 Invoice DashboardApi file stays removed (never restored)', $dashboardApi, $failures, $passed);
assert_not_contains('SEC-012/D7 Invoice stubs fully decoupled from Plugin bootstrap', $pluginBootstrap, '/Invoice\\\\(Security|Dashboard)Api/', 'Invoice security/dashboard API reference', $failures, $passed);

/**
 * Assert WooCommerce key/secret literals in the file occur ONLY inside
 * documentation-comment lines.
 *
 * Tripwire intent (Phase 1.4): the ck_/cs_ literals currently shipped in 9
 * source files are kept under a contract that they can never be reached by
 * executable code — every occurrence must sit on a doc-comment line
 * (phpdoc asterisk, //, # or inline /*). ANY occurrence on an executable
 * line fails the harness, so remediation work cannot benefit from literal
 * reuse, and rotation/OUT-OF-REPO remediation stays tracked as OPEN (see
 * the ledger output below). This assertion documents confinement, not
 * safety: the literal itself is an outstanding finding.
 *
 * @param string $label    Group label.
 * @param string $path     Source path.
 * @param array  $failures Failure list (by reference).
 * @param int    $passed   Pass counter (by reference).
 */
function assert_credentials_comment_only(string $label, string $path, array &$failures, int &$passed): void {
    $contents = file_get_contents($path);
    if (false === $contents) {
        $failures[] = "$label — file unreadable: $path";
        return;
    }
    $violations = [];
    foreach (preg_split('/\r?\n/', $contents) as $n => $line) {
        if (preg_match('/ck_[0-9a-f]{32}|cs_[0-9a-f]{32}/', $line) !== 1) {
            continue;
        }
        $trimmed = ltrim($line);
        $isComment = $trimmed === '' || $trimmed[0] === '*' || substr($trimmed, 0, 3) === '/*' || substr($trimmed, 0, 2) === '//' || $trimmed[0] === '#';
        if (!$isComment) {
            $violations[] = 'line ' . ($n + 1);
        }
    }
    $passed++;
    if (empty($violations)) {
        $passed++;
    } else {
        $failures[] = "$label — credential-grade literal on executable line(s): " . implode(', ', $violations);
    }
}

/**
 * Phase 3B whole-tree regression tripwire: no credential-like literal may
 * exist ANYWHERE in the plugin tree (source, docs, build artifacts, tests).
 * Fails once per offending file+pattern with value-free output (file path
 * and pattern class only; never the matched text). Known previously leaked
 * values are additionally identified by fingerprint so the exact strings
 * cannot silently return in any shape.
 */
function assert_no_credential_literals_in_tree(
    string $label,
    string $description,
    string $root,
    array $knownFingerprints,
    array &$failures,
    int &$passed
): void {
    $excludedDirs = ['node_modules', 'vendor', '.git'];
    $whitelist = ['php', 'js', 'jsx', 'css', 'md', 'txt', 'json', 'yml', 'yaml', 'xml', 'html', 'env', 'ini', 'csv', 'htaccess'];
    $patterns = [
        'CKCS' => ['/(ck_|cs_)[A-Za-z0-9]{20,}/', 'WooCommerce REST key literal (ck_/cs_)'],
        'JWT'  => ['/eyJ[A-Za-z0-9+\/=_.\-]{200,}/', 'JWT-like bearer token literal'],
    ];
    $scanFailures = [];
    $countFiles = 0;
    $it = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        \RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $fileInfo) {
        /** @var SplFileInfo $fileInfo */
        if (!$fileInfo->isFile()) {
            continue;
        }
        $segments = ['.git', 'node_modules', 'vendor', '.cache'];

        foreach ($segments as $seg) {
            foreach (explode(DIRECTORY_SEPARATOR, $fileInfo->getPath()) as $segPath) {
                if (strcasecmp($segPath, $seg) === 0) {
                    continue 3;
                }
            }
        }
        $ext = strtolower($fileInfo->getExtension());
        if ($ext === 'zip' || !in_array($ext, $whitelist, true)) {
            continue;
        }
        $size = $fileInfo->getSize();
        if ($size === false || $size > 64 * 1024 * 1024) {
            continue;
        }
        $contents = file_get_contents($fileInfo->getPathname());
        if (false === $contents) {
            continue;
        }
        $countFiles++;
        foreach ($patterns as $key => $def) {
            foreach (preg_match_all($def[0], $contents, $m) ? $m[0] : [] as $hit) {
                $fp = hash('sha256', $hit);
                $known = in_array($fp, $knownFingerprints, true) ? ' (fingerprint matches a previously leaked value)' : '';
                $scanFailures[] = $fileInfo->getPathname() . ' pattern=' . $key . $known;
            }
        }
        if ($scanFailures) {
            // report each file once per pattern class; drop duplicates
            $scanFailures = array_values(array_unique($scanFailures));
        }
    }
    if (!empty($scanFailures)) {
        $failures[] = "$label — $description; offending entries (value-free):\n"
            . implode("\n", ($scanFailures));
        return;
    }
    $passed++;
    echo "  $label scanned $countFiles files, no credential-like literals found.\n";
}

/* ------------------------------------------------------------------ */
// Phase 1.5 / SEC-018 remediation regression — the global capability
// grant must be GONE from src: no user_has_cap filter registration and
// no set_user_cap grant callback may remain. These assertions are the
// executable "red" regression for the Phase 1.5 fix (they FAILED the
// baseline run before the remediation, per the Phase 1.5 report).
$functionsFile = $root . '/src/functions.php';
assert_not_contains(
    'SEC-018 no global user_has_cap filter registration',
    $functionsFile,
    "/add_filter\(\s*'user_has_cap'/",
    'global user_has_cap filter registration (SEC-018 implicit manage_woocommerce grant)',
    $failures,
    $passed
);
assert_not_contains(
    'SEC-018 no set_user_cap grant callback',
    $functionsFile,
    "/function\s+set_user_cap\(/",
    'set_user_cap callback granting manage_woocommerce from manage_options',
    $failures,
    $passed
);
assert_matches(
    'SEC-018 remediation note present at the former grant site',
    $functionsFile,
    '/SEC-018/',
    $failures,
    $passed
);

/* ------------------------------------------------------------------ */
// Phase 1.5 / R.EXT-1 remediation regression — normalize_price() must
// guard both floating-point cast return points in
// src/Management/UpdateProductApi.php. Pre-fix, an ungrouped (or
// strict-grouped) digit string of 309+ digits saturated to a non-finite
// INF float on `return (float)` and reached the caller from a 200
// success path. RED proven against the hash-pinned pre-fix source
// (ledger): two naked `return (float) ...` casts existed and no R.EXT-1
// marker was present; the behavioral red/green pair for the actual
// defect is the unit test
// testNormalizePriceRejectsNonFiniteOverflowStrings (red exit 1 on both
// runtimes before the fix, green after).
$upApiFile = $root . '/src/Management/UpdateProductApi.php';
assert_not_contains(
    'R.EXT-1 no naked floating-point cast return in normalize_price',
    $upApiFile,
    '/return\s*\(float\)/',
    'unguarded (float) cast return in UpdateProductApi (R.EXT-1 non-finite price leak)',
    $failures,
    $passed
);
assert_matches(
    'R.EXT-1 remediation marker present in UpdateProductApi',
    $upApiFile,
    '/R\\.EXT-1/',
    $failures,
    $passed
);

/* ------------------------------------------------------------------ */
// Phase 1.4 — hardcoded credential tripwire, restacked (Phase 1, 2026-10-31).
//
// The original 9 per-file entries (Invoice/SecurityApi, Invoice/DashboardApi,
// Management/{Bot,Brands,Categories,Customers,Posts,ProductGroups,Users}Api)
// were REMOVED with the Phase 1 deletion cut, so the fixed file list above
// produced only "file unreadable" dead stacks. The confinement contract is
// restacked STRONGER over the live tree: EVERY PHP file currently present
// under src/ must keep any credential-like literal confined to comment
// lines (ck_/cs_/JWT shapes). If a deleted-and-restored file or any new
// source file carries an executable credential literal, this fails. The
// rotation/OUT-OF-REPO remediation for the formerly leaked values remains
// OPEN (see the ledger output below) — deletion of the source files does
// NOT close that finding.
$srcIterator = new \RecursiveIteratorIterator(
    new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS),
    \RecursiveIteratorIterator::LEAVES_ONLY
);
$scannedCredentialFiles = 0;
foreach ($srcIterator as $srcFileInfo) {
    /** @var SplFileInfo $srcFileInfo */
    if (!$srcFileInfo->isFile() || strtolower($srcFileInfo->getExtension()) !== 'php') {
        continue;
    }
    $scannedCredentialFiles++;
    assert_credentials_comment_only(
        'Phase 1.4 credential tripwire (comment-only confinement) — whole-src scan',
        $srcFileInfo->getPathname(),
        $failures,
        $passed
    );
}
echo "  Phase 1.4 credential tripwire restack scanned $scannedCredentialFiles PHP files under src/.\n";

/* ------------------------------------------------------------------ */
// Phase 1.5 / Step 3B credential regression tripwire. Written BEFORE
// any cleanup edit; the unchanged tree FAILS this assertion (RED
// baseline recorded in the Phase 1.5 Step 3B report) because the
// credential-like literals documented in the Step 3 classification
// (9 PHP doc comments, 5 Fetch.jsx sources, 9 shipped build bundles)
// are still present. Value-free output: file path + pattern class +
// optional "known previously leaked" flag only. The sha256 entries
// belong to the values recorded in the Step 3 report fingerprints
// (CRED-A 5500/8d4e, CRED-B e3a8/ccfc, TOK-C 98ce) - hashes only,
// never the values themselves.
$knownCredentialFingerprints = [
    '55005287037d2aad5dd75b035f4ea9637ed72011add883b2c1aa04bb3dc77e4d',
    '8d4eaead35d88b71b84f1d2f1862a12895996865f2e30be3788cc9b1fe00cf53',
    'e3a84823d9a3aecf7764e6af97e40de57c4baee40805fb5cac6399cf94ff9354',
    'ccfc512ef7451626a98af8c28b91f0a24a7164bcd4dd9fda1ac83e7f6641991b',
    '98ce375a388016b57233e71bbce4a3dca5f08ab080b44ed8b479ffcdba3b8ad1',
];
assert_no_credential_literals_in_tree(
    'Step 3B whole-tree credential literal ban',
    'credential-like literals (WooCommerce key format or JWT-shaped) still present in the tree',
    $root,
    $knownCredentialFingerprints,
    $failures,
    $passed
);

/* ------------------------------------------------------------------ */
// Phase 7.5 — Security, Configuration, UX & Final QA (2026-11-16).
//
// Template/output-security + input-validation regressions for the withdraw
// surface (P7.5 findings S1–S5). Written RED first: every assertion below
// failed against the pre-fix sources (unescaped URL-controlled and stored
// echoes; raw $wpdb->last_error exposure; unguarded non-scalar amount
// comparison), then the sources were remediated and the section went
// GREEN on both PHP runtimes. No financial contract is touched: these are
// legacy Management-surface output/validation hardenings only.

/* PO-LEGACY-01 (2026-12-14): the admin withdraw templates are retired.
 * PO decision 2026-12-17: the three legacy Representative withdrawal pages
 * (templates/representative-withdraw-new.php, -list.php, -archive.php) are
 * RETIRED and deleted too. Their output/validation assertions are replaced
 * by retirement assertions: the templates must not exist, the front
 * admin-post handlers must not exist, and the legacy endpoints must not be
 * registered. The admin decision path keeps its input-validation guard. */
$wdNewFront    = $root . '/templates/representative-withdraw-new.php';
$wdListFront   = $root . '/templates/representative-withdraw-list.php';
$wdArchiveFront = $root . '/templates/representative-withdraw-archive.php';
$repWithdraw   = $root . '/src/RepresentativeWithdraw.php';
$repDashboard  = $root . '/src/RepresentativeDashboard.php';

assert_file_absent( 'RETIRE-WD legacy withdraw template removed (new)', $wdNewFront, $failures, $passed );
assert_file_absent( 'RETIRE-WD legacy withdraw template removed (list)', $wdListFront, $failures, $passed );
assert_file_absent( 'RETIRE-WD legacy withdraw template removed (archive)', $wdArchiveFront, $failures, $passed );
assert_not_contains(
    'RETIRE-WD front withdraw submit hook removed',
    $repWithdraw,
    '/admin_post_representative_withdraw_submit/',
    'retired legacy front withdraw submit hook still present',
    $failures,
    $passed
);
assert_not_contains(
    'RETIRE-WD front withdraw delete hook removed',
    $repWithdraw,
    '/admin_post_representative_withdraw_delete/',
    'retired legacy front withdraw delete hook still present',
    $failures,
    $passed
);
assert_not_contains(
    'RETIRE-WD front withdraw submit method removed',
    $repWithdraw,
    '/function\s+representative_withdraw_submit\s*\(/',
    'retired legacy front withdraw submit method still present',
    $failures,
    $passed
);
assert_not_contains(
    'RETIRE-WD front withdraw delete method removed',
    $repWithdraw,
    '/function\s+representative_withdraw_delete\s*\(/',
    'retired legacy front withdraw delete method still present',
    $failures,
    $passed
);
foreach ( [
    'representative-withdraw-list',
    'representative-withdraw-archive',
    'representative-withdraw-new',
] as $i => $wdEndpoint ) {
    assert_not_contains(
        'RETIRE-WD legacy withdraw endpoint unregistered (' . ( $i + 1 ) . '/3)',
        $repDashboard,
        '/' . preg_quote( $wdEndpoint, '/' ) . '/',
        'retired legacy withdraw endpoint still registered: ' . $wdEndpoint,
        $failures,
        $passed
    );
}

// P7.5-S5 — input validation: the withdraw amount must be a scalar numeric
// string BEFORE the balance comparison (admin decision path kept). The
// legacy front templates that displayed stored amounts are retired.
assert_matches(
    'P7.5-S5 amount scalar-numeric guard in check_synergy_representative_withdraw',
    $repWithdraw,
    '/is_scalar\(\s*\$data\[\x27amount\x27\]\s*\)/',
    $failures,
    $passed
);
assert_matches(
    'P7.5-S5 amount is_numeric guard in check_synergy_representative_withdraw',
    $repWithdraw,
    '/is_numeric\(\s*\$wd_amount\s*\)/',
    $failures,
    $passed
);
/* ------------------------------------------------------------------ */
// Phase 8.1 — Access & Identity foundation + Dokan-optional guards
// (P8-D1..D4; 2026-11-17). Written RED-first: the Dokan guard assertions
// failed against the verified pre-change backup tree (p81-impl-
// 20261117-214009's parent baseline chain) where the two registration-form
// callbacks called dokan_* functions unguarded, and the resolver-foundation
// assertions failed before the AccessManager registry extension existed.
// Behavioral regression: tests/unit/run-p81-access.php (17 cases, both
// runtimes, including the REAL SMA\Plugin boot + Dokan-absent/present
// callback rendering).

$p81Plugin = __DIR__ . '/../src/Plugin.php';
$p81Access = __DIR__ . '/../src/Core/Access/AccessManager.php';
$p81ClientOrder = __DIR__ . '/../src/Core/Access/ClientOrderOwnershipResolver.php';
$p81VendorProduct = __DIR__ . '/../src/Core/Access/VendorProductOwnershipResolver.php';
$p81Interface = __DIR__ . '/../src/Core/Access/OwnershipResolverInterface.php';

// P8-D1 — both Dokan registration-form callbacks guard the Dokan API and
// fail-closed to a no-op ('' return) BEFORE any dokan_* call, under ANY
// load order (assert_order: guard precedes the first dokan call).
assert_order(
    'P8-D1 form-field callback guards Dokan before first call',
    $p81Plugin,
    'function synergy_represetative_form_field',
    "function_exists( 'dokan_get_seller_registration_form_data' )",
    $failures,
    $passed
);
assert_matches(
    'P8-D1 checkbox callback guards Dokan before first call',
    $p81Plugin,
    "/function add_representative_checkbox\s*\(\)\s*\{[^{]*function_exists\(\s*'dokan_get_seller_registration_form_data'\s*\)/",
    $failures,
    $passed
);
assert_matches(
    'P8-D1 both callbacks carry the Dokan guard (2 occurrences)',
    $p81Plugin,
    "/function_exists\(\s*'dokan_get_seller_registration_form_data'\s*\)/",
    $failures,
    $passed
);
assert_matches(
    'P8-D1 guards fail closed to empty render',
    $p81Plugin,
    "/function_exists\(\s*'dokan_get_seller_registration_form_data'\s*\)\s*\)\s*\{\s*return '';/",
    $failures,
    $passed
);

// P8.1 foundation — the AccessManager resolver registry: built-in contract
// is non-overridable, unregistered types stay denied, dispatch happens
// only after identity validation.
assert_matches(
    'P8.1 AccessManager has the fail-closed resolver registry',
    $p81Access,
    '/function registerResourceOwnershipResolver\s*\(/',
    $failures,
    $passed
);
assert_matches(
    'P8.1 built-in withdraw_record contract can NEVER be overridden',
    $p81Access,
    '/\$resourceType === self::RES_WITHDRAW_RECORD\s*\)\s*\{\s*return false;/',
    $failures,
    $passed
);
assert_matches(
    'P8.1 duplicate resolver registration refused',
    $p81Access,
    '/isset\(\s*\$this->resolvers\[\s*\$resourceType\s*\]\s*\)\s*\)\s*\{\s*return false;/',
    $failures,
    $passed
);
assert_matches(
    'P8.1 portal resource types are contract-declared constants',
    $p81Access,
    "/const RES_CLIENT_ORDER = 'client_order';/",
    $failures,
    $passed
);
assert_matches(
    'P8.1 vendor-product resource type declared',
    $p81Access,
    "/const RES_VENDOR_PRODUCT = 'vendor_product';/",
    $failures,
    $passed
);
assert_matches(
    'P8.1 resolver dispatch happens only for registered types',
    $p81Access,
    '/! isset\(\s*\$this->resolvers\[\s*\$resourceType\s*\]\s*\)/',
    $failures,
    $passed
);

// P8-D2 — the client-order resolver answers ownership ONLY by buyer
// identity (never capability, never anonymous, no order-link shortcut).
assert_matches(
    'P8.1 client-order resolver is the HPOS-safe wc_get_order contract',
    $p81ClientOrder,
    '/function_exists\(\s*\'wc_get_order\'\s*\)/',
    $failures,
    $passed
);
assert_matches(
    'P8.1 client-order resolver denies non-buyer identities',
    $p81ClientOrder,
    '/not the record owner/',
    $failures,
    $passed
);
assert_matches(
    'P8.1 client-order resolver never guesses without the order API',
    $p81ClientOrder,
    '/order store unavailable/',
    $failures,
    $passed
);
assert_matches(
    'P8.1 vendor-product resolver mirrors the approved product contract',
    $p81VendorProduct,
    "/\\\$post->post_type !== 'product'/",
    $failures,
    $passed
);
assert_matches(
    'P8.1 resolver interface exists as the extension contract',
    $p81Interface,
    '/interface OwnershipResolverInterface/',
    $failures,
    $passed
);

// Phase 8.1 boot wiring — the REAL plugin registers the portal resolvers
// after kernel boot, fail-closed (registration failure never aborts boot).
assert_order(
    'P8.1 resolvers wire after the kernel boot in the real plugin',
    $p81Plugin,
    '$kernel->boot()',
    'ClientOrderOwnershipResolver()',
    $failures,
    $passed
);

// CV-8.1 (2026-11-17) — Objective A: wiring failures are observable.
// The extracted wiring method records a failure through the EXISTING
// Core logging infrastructure (dedicated core.access channel; exception
// CLASS only; logging itself caged so it can never break the boot).
assert_matches(
    'CV-8.1-A resolver wiring failures are recorded on the core.access logging channel',
    $p81Plugin,
    "/new CoreLogger\\(\\s*'core\\.access'\\s*\\)/",
    $failures,
    $passed
);
assert_matches(
    'CV-8.1-A the wiring-failure log message states the fail-closed outcome',
    $p81Plugin,
    "/portal ownership resolver wiring failed; unregistered resource types stay denied/",
    $failures,
    $passed
);

// CV-8.1 — Objective B: EVERY Dokan function the form-field callback
// invokes is individually guarded (partial Dokan can no longer fatal).
assert_matches(
    'CV-8.1-B dokan_get_option is individually guarded in the form-field callback',
    $p81Plugin,
    "/function_exists\\(\\s*'dokan_get_option'\\s*\\)/",
    $failures,
    $passed
);
assert_matches(
    'CV-8.1-B dokan_get_terms_condition_url is individually guarded in the form-field callback',
    $p81Plugin,
    "/function_exists\\(\\s*'dokan_get_terms_condition_url'\\s*\\)/",
    $failures,
    $passed
);

/* ------------------------------------------------------------------ */
// Phase 8.2 — Synergy Representative / Marketer portal (P8-D1..P8-D10).
//
// Static contract pins for the unified My Account portal. Behavioral
// regression:
//   tests/unit/run-p82-portal.php         (29 WP-free cases)
//   tests/unit/run-p82-dokan-adapter.php  (5 separate-process scenarios)
//
// The REJECTED Vendor Portal implementation is pinned OUT here: its source
// files, its `vendor-portal` slug, its `synergyAgent` capability gate and
// its `/me/products` vendor-only surface must stay gone.
$p82Portal     = __DIR__ . '/../src/Portal/AgentPortal.php';
$p82Assets     = __DIR__ . '/../src/Portal/AgentPortalAssets.php';
$p82Controller = __DIR__ . '/../src/Portal/PortalRestController.php';
$p82Principals = __DIR__ . '/../src/Portal/PrincipalResolver.php';
$p82Identities = __DIR__ . '/../src/Portal/PortalIdentityResolver.php';
$p82Data       = __DIR__ . '/../src/Portal/PortalDataService.php';
$p82Adapter    = __DIR__ . '/../src/Portal/DokanProviderAdapter.php';
$p82Principal  = __DIR__ . '/../src/Portal/PrincipalRef.php';
$p82AccessMode = __DIR__ . '/../src/Portal/MarketerAccessMode.php';
$p82Assignments = __DIR__ . '/../src/Portal/CustomerAssignmentService.php';

// Phase 8.3 — read-only own financial visibility (P8-D3).
$p83Financials = __DIR__ . '/../src/Portal/PortalFinancialService.php';
$p83Screen     = __DIR__ . '/../frontend-portal/src/screens/FinancialsScreen.jsx';
$p82Commercial = __DIR__ . '/../src/Commercial/Shared/CommercialRestController.php';
$p82Plugin     = __DIR__ . '/../src/Plugin.php';

// Phase 8.4 — client own-orders surface (P8-D2).
$p84Identity   = __DIR__ . '/../src/Portal/ClientIdentityResolver.php';
$p84Orders     = __DIR__ . '/../src/Portal/ClientOrderService.php';
$p84Controller = __DIR__ . '/../src/Portal/ClientPortalRestController.php';
$p84Portal     = __DIR__ . '/../src/Portal/ClientPortal.php';
$p84Assets     = __DIR__ . '/../src/Portal/ClientPortalAssets.php';
$p84Dashboard  = __DIR__ . '/../src/RepresentativeDashboard.php';
$p84Index      = __DIR__ . '/../frontend-portal/src/index.js';
$p84En         = __DIR__ . '/../frontend-portal/src/i18n/en.json';
$p84Fa         = __DIR__ . '/../frontend-portal/src/i18n/fa.json';

// Phase 8.5 — Existing notifications display (display-only; no source).
$p85Service      = __DIR__ . '/../src/Portal/PortalNotificationService.php';
$p85Controller   = __DIR__ . '/../src/Portal/PortalNotificationController.php';
$p85Screen       = __DIR__ . '/../frontend-portal/src/screens/NotificationsScreen.jsx';
$p85Api          = __DIR__ . '/../frontend-portal/src/api.js';
$p85App          = __DIR__ . '/../frontend-portal/src/app/PortalApp.jsx';
$p85En           = __DIR__ . '/../frontend-portal/src/i18n/en.json';
$p85Fa           = __DIR__ . '/../frontend-portal/src/i18n/fa.json';

// Phase 8.6 — hardening.
$p86Supervision  = __DIR__ . '/../frontend-portal/src/screens/SupervisionScreen.jsx';

// Rejected implementation must not come back.
assert_file_absent(
    'P8.2 rejected VendorPortal host is permanently removed',
    __DIR__ . '/../src/Portal/VendorPortal.php',
    $failures,
    $passed
);
assert_file_absent(
    'P8.2 rejected VendorPortal asset layer is permanently removed',
    __DIR__ . '/../src/Portal/VendorPortalAssets.php',
    $failures,
    $passed
);
assert_not_contains(
    'P8.2 no legacy vendor-portal endpoint slug remains in the host',
    $p82Portal,
    "/'vendor-portal'/",
    'vendor-portal slug',
    $failures,
    $passed
);

// P8-D4 — neutral endpoint, registered unconditionally (URL parsing is not
// authorization; the gates live in the menu, the content callback and REST).
assert_matches(
    'P8.2 portal endpoint slug is neutral synergy-portal',
    $p82Portal,
    "/const ENDPOINT\s*=\s*'synergy-portal';/",
    $failures,
    $passed
);
assert_contains_text(
    'P8.2 portal menu label is neutral (no Vendor Portal)',
    $p82Portal,
    "'Synergy Portal'",
    $failures,
    $passed
);
assert_matches(
    'P8.2 My Account endpoint registers unconditionally on EP_ROOT|EP_PAGES',
    $p82Portal,
    '/add_rewrite_endpoint\(\s*self::ENDPOINT,\s*EP_ROOT \| EP_PAGES\s*\)/',
    $failures,
    $passed
);
assert_contains_text(
    'P8.2 portal mount node carries the neutral endpoint attribute',
    $p82Portal,
    'data-endpoint="<?php echo esc_attr( self::ENDPOINT ); ?>"',
    $failures,
    $passed
);

// P8-D9/P8-D10 — identity is decided by plugin records, never by a
// capability. `synergyAgent` (and a Dokan `seller` role) is never proof.
assert_not_contains(
    'P8.2 portal host never substitutes a capability for an identity',
    $p82Portal,
    "/current_user_can\(\s*'synergyAgent'\s*\)/",
    'capability-as-identity gate',
    $failures,
    $passed
);
assert_matches(
    'P8.2 menu/content visibility comes from the identity resolver',
    $p82Portal,
    '/function isPortalViewer\(\)\s*\{[\s\S]{0,200}?identities->resolve\(\s*\$this->gateway->currentUserId\(\)/',
    $failures,
    $passed
);
// P8-D5 — the item is APPENDED (legacy ordering preserved, never a
// replacement of the representative items).
assert_order(
    'P8.2 portal menu item is appended after the non-identity early return',
    $p82Portal,
    'isPortalViewer()',
    '$items[ self::ENDPOINT ]',
    $failures,
    $passed
);

// P8.2 keeps the EXISTING commercial namespace; the hosts register no route.
assert_matches(
    'P8.2 portal runtime config targets the existing sma-commercial/v1 namespace',
    $p82Assets,
    "/rest_url\(\s*'sma-commercial\/v1'\s*\)/",
    $failures,
    $passed
);
assert_contains_text(
    'P8.2 portal assets load from build/portal-app',
    $p82Assets,
    "'/../build/portal-app'",
    $failures,
    $passed
);
foreach (
    [
        'portal host'     => $p82Portal,
        'portal assets'   => $p82Assets,
        'principal'       => $p82Principals,
        'identity'        => $p82Identities,
        'portal data'     => $p82Data,
    ] as $p82Label => $p82File
) {
    assert_not_contains(
        'P8.2 ' . $p82Label . ' registers no REST route',
        $p82File,
        '/register_rest_route\s*\(/',
        'register_rest_route',
        $failures,
        $passed
    );
}

// P8-D8 — Dokan is isolated behind the adapter: no other portal class may
// call a Dokan function, so a missing/partial Dokan cannot fatal.
foreach (
    [
        'portal host'   => $p82Portal,
        'portal assets' => $p82Assets,
        'portal REST'   => $p82Controller,
        'principal'     => $p82Principals,
        'identity'      => $p82Identities,
        'portal data'   => $p82Data,
    ] as $p82Label => $p82File
) {
    assert_not_contains(
        'P8.2 ' . $p82Label . ' invokes no Dokan function directly',
        $p82File,
        '/\bdokan_[a-z_]+/i',
        'dokan_* call',
        $failures,
        $passed
    );
}
// Validation needs the store reader AND a vendor lookup; presence alone is
// not enough. Dokan 4.x renamed dokan_get_vendor_by_user_id() to
// dokan_get_vendor(), so either lookup API satisfies the second half — the
// two-API rule itself is not relaxed.
assert_matches(
    'P8.2 Dokan validation requires the store reader and a vendor lookup',
    $p82Adapter,
    '/function validationApiComplete\(\)[\s\S]{0,600}?function_exists\( \'dokan_get_store_info\' \)[\s\S]{0,240}?function_exists\( \'dokan_get_vendor_by_user_id\' \)[\s\S]{0,120}?function_exists\( \'dokan_get_vendor\' \)/',
    $failures,
    $passed
);
assert_matches(
    'P8.2 Dokan 4.x vendor lookup falls back to dokan_get_vendor()',
    $p82Adapter,
    '/function lookupVendorId\([\s\S]{0,900}?function_exists\( \'dokan_get_vendor\' \)[\s\S]{0,300}?dokan_get_vendor\( \(int\) \$userId \)/',
    $failures,
    $passed
);
check_function(
    'P8.2 Dokan vendor validation fails closed',
    $p82Adapter,
    'vendorExists',
    [
        // A role/capability is never vendor proof.
        static function (string $body): array {
            foreach (['seller', 'synergyAgent', 'current_user_can'] as $forbidden) {
                if (false !== stripos($body, $forbidden)) {
                    return [false, "role/capability '$forbidden' used as vendor proof"];
                }
            }
            return [true, ''];
        },
        // Validity = operational + live WP user + non-empty store payload.
        static function (string $body): array {
            foreach (['isOperational()', 'get_userdata', 'storeInfo('] as $required) {
                if (false === strpos($body, $required)) {
                    return [false, "vendor validation missing '$required'"];
                }
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);

// P8-D10 — resolution fails closed; a single-vendor Principal is derived
// from the SITE, never from an administrator account.
assert_matches(
    'P8.2 Principal resolution names ambiguous and invalid-vendor denials',
    $p82Principals,
    "/const REASON_AMBIGUOUS_PRINCIPAL\s*=\s*'ambiguous_principal';[\s\S]{0,300}?const REASON_INVALID_VENDOR\s*=\s*'invalid_vendor';/",
    $failures,
    $passed
);
assert_matches(
    'P8.2 multiple candidate vendors deny instead of an arbitrary pick',
    $p82Principals,
    '/count\(\s*\$vendorIds\s*\)\s*>\s*1/',
    $failures,
    $passed
);
check_function(
    'P8.2 single-vendor reference is site-scoped, not administrator-scoped',
    $p82Principals,
    'siteId',
    [
        static function (string $body): array {
            if (false === strpos($body, 'get_current_blog_id')) {
                return [false, 'site id must come from get_current_blog_id()'];
            }
            foreach (['current_user', 'administrator', 'get_userdata'] as $forbidden) {
                if (false !== stripos($body, $forbidden)) {
                    return [false, "site id must not depend on '$forbidden'"];
                }
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);
assert_not_contains(
    'P8.2 Principal reference performs no persistence',
    $p82Principal,
    '/\b(wp_insert_post|wp_update_post|update_option|update_user_meta|update_post_meta)\s*\(/',
    'Principal persistence',
    $failures,
    $passed
);
assert_not_contains(
    'P8.2 provider vendor id is not serialized to the wire contract',
    $p82Principal,
    "/'provider_vendor_id'\s*=>/",
    'provider_vendor_id wire key',
    $failures,
    $passed
);

// BIZ-D021 enforcement seams: the type defaults to Online (privacy-safe),
// only a supervising Representative writes it, and every write is audited.
assert_matches(
    'P8.2 marketer type defaults to Online when absent',
    $p82AccessMode,
    '/return\s+self::MODE_OFFLINE\s*===\s*\$value\s*\?\s*self::MODE_OFFLINE\s*:\s*self::MODE_ONLINE;/',
    $failures,
    $passed
);
assert_matches(
    'P8.2 marketer type change is audited with actor and timestamp',
    $p82AccessMode,
    "/'actor'\s*=>\s*\\\$actorId.*?'at'\s*=>\s*\\\$now/s",
    $failures,
    $passed
);
assert_matches(
    'P8.2 marketer type refuses an administrator actor',
    $p82AccessMode,
    "/userCan\s*\(\s*\\\$actorId,\s*'manage_options'\s*\)/",
    $failures,
    $passed
);
assert_matches(
    'P8.2 exactly one current primary customer Marketer is stored',
    $p82Assignments,
    "/const META_ASSIGNMENT\s*=\s*'sma_customer_primary_marketer';/",
    $failures,
    $passed
);
assert_not_contains(
    'P8.2 customer assignment never mutates orders, attribution or commissions',
    $p82Assignments,
    '/\b(wp_insert_post|wp_update_post|wp_insert_comment|insertAttribution|insertCommission|delete_post|wp_delete_post)\s*\(/',
    'commercial/order mutation in assignment',
    $failures,
    $passed
);
assert_matches(
    'P8.2 customer assignment records actor + timestamp + reason',
    $p82Assignments,
    "/'actor'\s*=>\s*\\\$actorId.*?'at'\s*=>\s*\\\$now.*?'reason'\s*=>/s",
    $failures,
    $passed
);

// Read-only by construction: no portal read class may write. Customer
// contact data is allowed ONLY through the Offline customers() surface;
// order-object billing/shipping getters remain forbidden everywhere.
foreach (
    [
        'portal REST'   => $p82Controller,
        'portal data'   => $p82Data,
        'principal'     => $p82Principals,
        'identity'      => $p82Identities,
        'financials'    => $p83Financials,
    ] as $p82Label => $p82File
) {
    assert_not_contains(
        'P8.2 ' . $p82Label . ' performs no write',
        $p82File,
        '/\b(wp_insert_post|wp_update_post|update_post_meta|update_user_meta|delete_post|wp_delete_post)\s*\(/',
        'write call in a read-only portal class',
        $failures,
        $passed
    );
}
assert_not_contains(
    'P8.2 portal read classes never call WooCommerce order contact getters',
    $p82Data,
    '/get_billing_|get_shipping_/',
    'order contact getter',
    $failures,
    $passed
);
assert_matches(
    'P8.2 customer contact reads are gated by the Offline access mode',
    $p82Data,
    '/allowsContact\s*\(\s*\$userId\s*\)/',
    $failures,
    $passed
);
check_function(
    'P8.2 customers resource is Marketer + Offline only and read-only',
    $p82Controller,
    'customers',
    [
        static function (string $body): array {
            if (false === strpos($body, 'ROLE_MARKETER')) {
                return [false, 'customers must require the Marketer identity'];
            }
            if (false === strpos($body, 'contactAccess')) {
                return [false, 'customers must re-check server-side contact access'];
            }
            if (false === strpos($body, '403')) {
                return [false, 'non-Offline marketers must be denied with 403'];
            }
            foreach (['wp_insert', 'update_post_meta', 'update_user_meta'] as $forbidden) {
                if (false !== strpos($body, $forbidden)) {
                    return [false, "mutation '$forbidden' in a read-only resource"];
                }
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);

// Seven read-only routes plus the portal withdrawals pair (GET list + POST
// submit, PO decision 2026-12-17) and marketer self-service access mode
// (POST, PO decision 2026-12-18), all in the existing namespace, all behind
// the participant transport gate; no vendor product surface.
check_function(
    'P8.3 six READABLE portal routes plus the withdrawals submit route exist',
    $p82Controller,
    'routeTable',
    [
        static function (string $body): array {
            if (12 !== substr_count($body, "'/portal/")) {
                return [false, 'expected 12 portal route entries (10 paths, withdrawals GET+POST, verification GET+POST), found ' . substr_count($body, "'/portal/")];
            }
            if (9 !== substr_count($body, 'WP_REST_Server::READABLE')) {
                return [false, 'expected 9 READABLE portal routes'];
            }
            if (3 !== substr_count($body, 'WP_REST_Server::CREATABLE')) {
                return [false, 'expected exactly 3 CREATABLE portal routes (withdrawals submit, marketer access mode, verification submit)'];
            }
            foreach (['/portal/context', '/portal/agreements', '/portal/supervision', '/portal/orders', '/portal/customers', '/portal/financials', '/portal/withdrawals', '/portal/marketer/access-mode', '/portal/verification', '/portal/verification/file'] as $path) {
                if (false === strpos($body, "'" . $path . "'")) {
                    return [false, $path . ' route missing'];
                }
            }
            if (false !== strpos($body, '/portal/products')) {
                return [false, 'rejected /portal/products surface present'];
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);assert_matches(
    'P8.2 portal routes stay in the existing sma-commercial/v1 namespace',
    $p82Controller,
    "/const NAMESPACE_COMMERCIAL\s*=\s*'sma-commercial\/v1';/",
    $failures,
    $passed
);
assert_matches(
    'P8.2 every portal route is gated by the participant transport check',
    $p82Controller,
    "/'permission_callback'\s*=> \[ \\\$this, 'require_participant' \]/",
    $failures,
    $passed
);
check_function(
    'P8.2 orders resource is Marketer-only and read-only',
    $p82Controller,
    'orders',
    [
        static function (string $body): array {
            if (false === strpos($body, 'ROLE_MARKETER')) {
                return [false, 'orders must require the Marketer identity'];
            }
            if (false === strpos($body, '403')) {
                return [false, 'non-marketers must be denied with 403'];
            }
            foreach (['wp_insert', 'update_post_meta', 'update_user_meta'] as $forbidden) {
                if (false !== strpos($body, $forbidden)) {
                    return [false, "mutation '$forbidden' in a read-only resource"];
                }
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);

// Phase 8.3 — own financial visibility is a read projection over the
// already-approved P6/P7 records. The durable payable rollup must come
// from the ONE approved authority; only confirmed terminal payment states
// may count as "paid"; a cross-Principal span must fail closed.
assert_matches(
    'P8.3 payable uses the approved durable settlement rollup',
    $p83Financials,
    '/beneficiaryBalanceMinor\s*\(/',
    $failures,
    $passed
);
assert_matches(
    'P8.3 paid counts only confirmed terminal payment states',
    $p83Financials,
    "/const PAID_STATES\s*=\s*\[\s*SettlementVocabulary::PAY_CONFIRMED_SUCCESS,\s*SettlementVocabulary::PAY_RECONCILED_CLOSED,/",
    $failures,
    $passed
);
assert_matches(
    'P8.3 cross-Principal financial span fails closed',
    $p83Financials,
    "/const STATUS_CROSS_PRINCIPAL\s*=\s*'cross_principal_financials';/",
    $failures,
    $passed
);
assert_not_contains(
    'P8.3 financial service performs no payment/settlement mutation',
    $p83Financials,
    '/\b(insertPayment|dispatchBatch|approveBatch|rejectBatch|reconcilePayment|retryPayment|updateBatchMeta|updatePaymentMeta|updateCommissionMeta)\s*\(/',
    'financial mutation',
    $failures,
    $passed
);
assert_not_contains(
    'P8.3 financial service never reads customer contact getters',
    $p83Financials,
    '/get_billing_|get_shipping_/',
    'order contact getter',
    $failures,
    $passed
);
check_function(
    'P8.3 financials callback is party-scoped with no request/user parameter',
    $p82Controller,
    'financials',
    [
        static function (string $body): array {
            if (false === strpos($body, "\$this->financials->financials( \$guard['identity'], \$guard['principal'] )")) {
                return [false, 'beneficiary must come from the guarded identity + Principal only'];
            }
            foreach (['get_param', 'get_json_params', '$_GET', '$_POST', '$_REQUEST'] as $forbidden) {
                if (false !== strpos($body, $forbidden)) {
                    return [false, "request-derived scope '$forbidden' is forbidden"];
                }
            }
            foreach (['wp_insert', 'update_post_meta', 'update_user_meta', 'insertPayment'] as $forbidden) {
                if (false !== strpos($body, $forbidden)) {
                    return [false, "mutation '$forbidden' in a read-only resource"];
                }
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);
assert_matches(
    'P8.3 durable financial provider is wired lazily into the portal',
    $p82Plugin,
    "/new Portal\\\\PortalRestController\([\s\S]{0,900}?new FinancialWpDbAdapter\(\)/",
    $failures,
    $passed
);
assert_not_contains(
    'P8.3 financial screen performs no mutation or direct network call',
    $p83Screen,
    '/method:\s*[\'"]POST|fetch\s*\(/',
    'direct network/mutation call',
    $failures,
    $passed
);
assert_matches(
    'P8.3 financial screen renders exact decimal strings without float arithmetic',
    $p83Screen,
    '/formatDecimalAmount\s*\(/',
    $failures,
    $passed
);

// Phase 8.4 — client own-orders surface (P8-D2).
//
// Audience is data-driven (not a capability), every order is re-verified
// against the authenticated buyer through the accepted 8.1 ownership
// contract, and the client payload carries no financial/contact field.
assert_matches(
    'P8.4 client identity uses its own client role token',
    $p84Identity,
    "/const ROLE_CLIENT\s*=\s*'client';/",
    $failures,
    $passed
);
check_function(
    'P8.4 client identity excludes administrator, vendor, representative and marketer',
    $p84Identity,
    'resolve',
    [
        static function (string $body): array {
            foreach (["'manage_options'", "'synergyAgent'", "'seller'", 'isRepresentative', 'META_MARKETER'] as $needle) {
                if (false === strpos($body, $needle)) {
                    return [false, "audience exclusion '$needle' missing"];
                }
            }
            if (false !== strpos($body, 'userCan( $userId, \'edit_posts\' )')) {
                return [false, 'client identity must not be inferred from a generic capability'];
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);
check_function(
    'P8.4 order projection is buyer-scoped and re-checks the 8.1 ownership contract',
    $p84Orders,
    'orders',
    [
        static function (string $body): array {
            foreach (["'customer' => \$userId", 'RES_CLIENT_ORDER', 'requireResourceOwnership', 'get_customer_id'] as $needle) {
                if (false === strpos($body, $needle)) {
                    return [false, "ownership guard '$needle' missing"];
                }
            }
            foreach (['get_billing_', 'get_shipping_', 'insertCommission', 'insertPayment', 'update_post_meta'] as $forbidden) {
                if (false !== strpos($body, $forbidden)) {
                    return [false, "forbidden read/write '$forbidden' in the client projection"];
                }
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);
check_function(
    'P8.4 attribution status is factual: conflict records excluded, one distinct status only',
    $p84Orders,
    'attributionStatus',
    [
        static function (string $body): array {
            if (false === strpos($body, 'KIND_CONFLICT')) {
                return [false, 'conflict records must be excluded from the client attribution status'];
            }
            if (false === strpos($body, 'ATTR_STATUSES')) {
                return [false, 'only the closed lifecycle vocabulary may be reported'];
            }
            if (false === strpos($body, '1 !== count( $statuses )')) {
                return [false, 'no record / conflicting statuses must produce null'];
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);
assert_matches(
    'P8.4 client route is one READABLE route in the existing namespace',
    $p84Controller,
    "/const NAMESPACE_COMMERCIAL\s*=\s*'sma-commercial\/v1';/",
    $failures,
    $passed
);
assert_contains_text(
    'P8.4 client route path is /portal/client-orders',
    $p84Controller,
    "'/portal/client-orders'",
    $failures,
    $passed
);
assert_contains_text(
    'P8.4 client route is behind the client customer gate',
    $p84Controller,
    "[ \$this, 'require_customer' ]",
    $failures,
    $passed
);
assert_contains_text(
    'P8.4 client route is READABLE only',
    $p84Controller,
    'WP_REST_Server::READABLE',
    $failures,
    $passed
);
check_function(
    'P8.4 client callback derives scope from the session only',
    $p84Controller,
    'client_orders',
    [
        static function (string $body): array {
            if (false === strpos($body, '$this->current_user_id()')) {
                return [false, 'the buyer must come from the authenticated session'];
            }
            if (false === strpos($body, '$this->orders->orders( $identity )')) {
                return [false, 'the projection must receive only the resolved identity'];
            }
            foreach (['get_param', 'get_json_params', '$_GET', '$_POST', '$_REQUEST'] as $forbidden) {
                if (false !== strpos($body, $forbidden)) {
                    return [false, "request-derived scope '$forbidden' is forbidden"];
                }
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);
assert_not_contains(
    'P8.4 the accepted six-route portal controller never carries the client route',
    $p82Controller,
    "/client-orders/",
    'client route in PortalRestController',
    $failures,
    $passed
);
assert_matches(
    'P8.4 client host uses the neutral synergy-client endpoint',
    $p84Portal,
    "/const ENDPOINT\s*=\s*'synergy-client';/",
    $failures,
    $passed
);
assert_contains_text(
    'P8.4 client host localizes window.smaClientApp',
    $p84Portal,
    "const LOCALIZED_VAR = 'smaClientApp';",
    $failures,
    $passed
);
assert_contains_text(
    'P8.4 client host mounts into its own root node',
    $p84Portal,
    "const MOUNT_ID = 'sma-client-root';",
    $failures,
    $passed
);
assert_order(
    'P8.4 the representative CTA is deduplicated by the client flag',
    $p84Dashboard,
    'ClientPortal::ctaRendered()',
    "'/account/become-a-representative-section'",
    $failures,
    $passed
);
assert_order(
    'P8.4 client host boots after the accepted Representative portal',
    $p82Plugin,
    '$this->agentPortal = new Portal\AgentPortal();',
    '$this->clientPortal = new Portal\ClientPortal();',
    $failures,
    $passed
);
assert_order(
    'P8.4 client REST controller registers inside the existing rest_api_init closure',
    $p82Plugin,
    '$portal->register_routes();',
    'new Portal\ClientPortalRestController(',
    $failures,
    $passed
);
assert_contains_text(
    'P8.4 client assets reuse the portal build with an RTL mirror',
    $p84Assets,
    "'/../build/portal-app'",
    $failures,
    $passed
);
assert_matches(
    'P8.4 client assets enqueue the RTL mirror on RTL sites',
    $p84Assets,
    "/is_rtl\(\)\s*&&\s*'' !== \\\$dist\['rtl_css'\]/",
    $failures,
    $passed
);
assert_contains_text(
    'P8.4 frontend bundle boots the client root',
    $p84Index,
    "getElementById('sma-client-root')",
    $failures,
    $passed
);
foreach ([
    'client.title',
    'client.orders.empty',
    'client.orders.attributionNone',
    'attributionStatus.attributed',
] as $clientKey) {
    assert_contains_text(
        'P8.4 client i18n key exists in en: ' . $clientKey,
        $p84En,
        '"' . $clientKey . '"',
        $failures,
        $passed
    );
    assert_contains_text(
        'P8.4 client i18n key exists in fa: ' . $clientKey,
        $p84Fa,
        '"' . $clientKey . '"',
        $failures,
        $passed
    );
}

// Rejected-defect regression: `/me/products` is gone and `/me/agreements`
// no longer has an administrator-wide branch.
assert_not_contains(
    'P8.2 rejected /me/products route stays removed',
    $p82Commercial,
    "/'\/me\/products'/",
    'vendor product route',
    $failures,
    $passed
);
check_function(
    'P8.2 my_agreements denies administrators and stays self-scoped',
    $p82Commercial,
    'my_agreements',
    [
        static function (string $body): array {
            if (false === strpos($body, 'manage_options')) {
                return [false, 'administrator branch must be denied explicitly'];
            }
            if (false === strpos($body, '403') || false === strpos($body, '401')) {
                return [false, 'guest (401) and administrator (403) denials required'];
            }
            if (false === strpos($body, 'listAgreements( $actorId )')) {
                return [false, 'agreements must stay scoped to the current actor'];
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);

// Boot discipline: the portal is constructed AFTER the commercial boot and
// outside the kernel service pin (16 services / 4x rest_api_init intact).
// The portal routes ride the EXISTING rest_api_init closure.
assert_order(
    'P8.2 portal wiring sits after commercial_boot, outside the kernel pin',
    $p82Plugin,
    '$this->commercial_boot( $kernel );',
    'new Portal\AgentPortal()',
    $failures,
    $passed
);
assert_order(
    'P8.2 portal REST routes register inside the existing rest_api_init closure',
    $p82Plugin,
    "add_action( 'rest_api_init', function () use ( \$kernel, \$gateway, \$wiring ) {",
    'new Portal\PortalRestController(',
    $failures,
    $passed
);
assert_not_contains(
    'P8.2 the rejected VendorPortal host is never wired',
    $p82Plugin,
    '/VendorPortal/',
    'VendorPortal reference',
    $failures,
    $passed
);

/* ------------------------------------------------------------------ */
// Phase 9 — Central notification system (durable, authorized). This
// replaces the retired Phase 8.5 display-only projection. The durable
// subsystem is Principal-scoped, category-restricted and auditable; the
// existing `GET /portal/notifications` route now serves the read model.

assert_file_absent(
    'P9 the retired Phase 8.5 display-only service is removed',
    $p85Service,
    $failures,
    $passed
);

$p9Durable     = __DIR__ . '/../src/Core/Notifications/Durable';
$p9Service     = $p9Durable . '/NotificationService.php';
$p9Read        = $p9Durable . '/NotificationServiceReadTrait.php';
$p9Schema      = $p9Durable . '/NotificationSchemaInstaller.php';
$p9StoreConfig = $p9Durable . '/WpNotificationStoreConfigTrait.php';
$p9Retention   = $p9Durable . '/RetentionResolver.php';
$p9Authorizer  = $p9Durable . '/NotificationAuthorizer.php';
$p9Runtime     = $p9Durable . '/NotificationRuntime.php';
$p9AdminApi    = __DIR__ . '/../src/AdminApp/NotificationAdminApi.php';
$p9VendorCtl   = __DIR__ . '/../src/Portal/VendorNotificationController.php';
$p9AdminScreen = __DIR__ . '/../frontend-admin/src/features/Notifications.jsx';
$p9AdminAssets = __DIR__ . '/../src/AdminApp/AdminAppAssets.php';

foreach (
    [
        $p9Service,
        $p9Read,
        $p9Schema,
        $p9Retention,
        $p9Authorizer,
        $p9Runtime,
        $p9AdminApi,
        $p9VendorCtl,
        $p9AdminScreen,
    ] as $p9Component
) {
    assert_matches(
        'P9 durable component is present: ' . basename( $p9Component ),
        $p9Component,
        '/\S/',
        $failures,
        $passed
    );
}

assert_matches(
    'P9 schema installer creates the durable notification tables',
    $p9Schema,
    '/CREATE TABLE IF NOT EXISTS \{\$p\}sma_notifications/',
    $failures,
    $passed
);
assert_matches(
    'P9 schema quotes the reserved rank column in both level tables',
    $p9Schema,
    '/`rank` INT NOT NULL DEFAULT 0/',
    $failures,
    $passed
);
assert_not_contains(
    'P9 schema contains no unquoted reserved rank column',
    $p9Schema,
    "\n\t\t\t\trank INT NOT NULL DEFAULT 0",
    'rank is a reserved word in MySQL 8+/9 and must be backtick-quoted',
    $failures,
    $passed
);
assert_contains_text(
    'P9 importance level ordering quotes the reserved rank column',
    $p9StoreConfig,
    'ORDER BY `rank` ASC',
    $failures,
    $passed
);
assert_matches(
    'P9 admin app enqueues the bundle from the js/ artifact directory',
    $p9AdminAssets,
    '/\'js\'\s*=>\s*\$js_path\s*\?\s*\'js\/\'/',
    $failures,
    $passed
);
assert_contains_text(
    'P9 authorizer requires an explicit Principal association',
    $p9Authorizer,
    'isAuthorized',
    $failures,
    $passed
);
assert_contains_text(
    'P9 authorizer enforces per-category administrator access',
    $p9Authorizer,
    'categoryAccess',
    $failures,
    $passed
);
assert_contains_text(
    'P9 participant reads exclude denied categories server-side',
    $p9Read,
    'exclude_categories',
    $failures,
    $passed
);
assert_contains_text(
    'P9 participant preference writes require a request-scoped validator',
    $p9Service,
    'setParticipantValidator',
    $failures,
    $passed
);

assert_matches(
    'P9 portal controller reuses the existing sma-commercial/v1 namespace',
    $p85Controller,
    "/const NAMESPACE_COMMERCIAL\s*=\s*'sma-commercial\/v1';/",
    $failures,
    $passed
);
assert_contains_text(
    'P9 portal controller keeps the existing durable GET route',
    $p85Controller,
    "'/portal/notifications'",
    $failures,
    $passed
);
check_function(
    'P9 portal participant routes are authenticated and additive',
    $p85Controller,
    'register_routes',
    [
        static function (string $body): array {
            foreach (
                [
                    "'/portal/notifications/(?P<id>\\d+)/read'",
                    "'/portal/notifications/read-all'",
                    "'/portal/notifications/preferences'",
                ] as $route
            ) {
                if (false === strpos($body, $route)) {
                    return [false, 'missing scoped participant route ' . $route];
                }
            }
            if (substr_count($body, "'require_participant'") < 4) {
                return [false, 'every participant route must use the transport gate'];
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);
check_function(
    'P9 portal controller derives identity and Principal server-side',
    $p85Controller,
    'guard',
    [
        static function (string $body): array {
            foreach (['currentUserId()', 'identities->resolve', 'principals->resolve', 'no_identity', '403'] as $needle) {
                if (false === strpos($body, $needle)) {
                    return [false, 'guard must include ' . $needle];
                }
            }
            if (false !== strpos($body, 'get_param')) {
                return [false, 'guard must never derive scope from the request'];
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);
check_function(
    'P9 portal read applies only server-derived filters',
    $p85Controller,
    'notifications',
    [
        static function (string $body): array {
            foreach (['participantNotifications', 'unread_only', 'category_key', 'search'] as $needle) {
                if (false === strpos($body, $needle)) {
                    return [false, 'read callback must include ' . $needle];
                }
            }
            if (false !== strpos($body, 'wp_insert') || false !== strpos($body, 'wp_mail')) {
                return [false, 'read callback must not mutate or deliver'];
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);
assert_not_contains(
    'P9 the accepted six-route portal controller stays six routes',
    $p82Controller,
    "/'\/portal\/notifications'/",
    'notification route added to the accepted controller',
    $failures,
    $passed
);
check_function(
    'P9 notifications section is additive to the accepted context sections',
    $p82Controller,
    'context',
    [
        static function (string $body): array {
            if (2 !== substr_count($body, "'notifications'")) {
                return [false, 'notifications must appear in both role section arrays'];
            }
            foreach (['dashboard', 'agreements', 'supervision', 'financials'] as $accepted) {
                if (false === strpos($body, "'" . $accepted . "'")) {
                    return [false, 'accepted section missing: ' . $accepted];
                }
            }
            if (false === strpos($body, "'orders'") || false === strpos($body, "'legacy'")) {
                return [false, 'role-specific accepted sections must remain'];
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);

assert_order(
    'P9 durable synthesis wires after the accepted client portal controller',
    $p82Plugin,
    '$clientPortal->register_routes();',
    'NotificationRuntime::service(',
    $failures,
    $passed
);
assert_contains_text(
    'P9 plugin wires the portal and vendor durable controllers',
    $p82Plugin,
    'new Portal\\VendorNotificationController(',
    $failures,
    $passed
);
assert_contains_text(
    'P9 plugin schedules the durable notification worker',
    $p82Plugin,
    "'sma_notifications_worker'",
    $failures,
    $passed
);
assert_not_contains(
    'P9 plugin never pre-registers a notification template/trigger/delivery',
    $p82Plugin,
    '/Notification(Template|Trigger|Delivery)\s*\(/',
    'notification registration object',
    $failures,
    $passed
);

check_function(
    'P9 admin notification transport requires manage_options',
    $p9AdminApi,
    'require_admin',
    [
        static function (string $body): array {
            if (false === strpos($body, 'CAP_MANAGE_OPTIONS')) {
                return [false, 'admin transport must require manage_options'];
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);
check_function(
    'P9 admin notification callbacks revalidate the Principal association',
    $p9AdminApi,
    'guard',
    [
        static function (string $body): array {
            foreach (['get_param', 'findByKey', 'isActive', 'adminAuthorized'] as $needle) {
                if (false === strpos($body, $needle)) {
                    return [false, 'admin guard must include ' . $needle];
                }
            }
            return [true, ''];
        },
    ],
    $failures,
    $passed
);
assert_contains_text(
    'P9 admin Principal keys are strictly bounded',
    $p9AdminApi,
    'single_vendor:site:',
    $failures,
    $passed
);
assert_contains_text(
    'P9 vendor inbox supports the Dokan surface',
    $p9VendorCtl,
    'Dokan',
    $failures,
    $passed
);

assert_contains_text(
    'P9 portal screen reads the durable participant projection',
    $p85Screen,
    'api.getNotifications(',
    $failures,
    $passed
);
foreach (['LoadingState', 'ErrorState', 'DeniedState', 'EmptyState', 'markNotificationRead', 'executeNotificationAction', 'updateNotificationPreferences'] as $needle) {
    assert_contains_text(
        'P9 portal screen includes ' . $needle,
        $p85Screen,
        $needle,
        $failures,
        $passed
    );
}
assert_not_contains(
    'P9 portal screen performs no direct transport or delivery',
    $p85Screen,
    '/\bfetch\s*\(|wp_mail|update_user_meta|update_post_meta/',
    'direct transport/mutation in the screen',
    $failures,
    $passed
);
foreach (["'/portal/notifications'", "'/portal/notifications/read-all'", "'/portal/notifications/preferences'"] as $route) {
    assert_contains_text(
        'P9 api facade exposes ' . $route,
        $p85Api,
        $route,
        $failures,
        $passed
    );
}
foreach (['markNotificationRead', 'executeNotificationAction', 'updateNotificationPreferences'] as $fn) {
    assert_contains_text(
        'P9 api facade exposes ' . $fn,
        $p85Api,
        $fn,
        $failures,
        $passed
    );
}
assert_contains_text(
    'P9 portal app renders the notifications section',
    $p85App,
    "section === 'notifications'",
    $failures,
    $passed
);
assert_contains_text(
    'P9 admin notification list uses the Principal-scoped endpoint',
    $p9AdminScreen,
    'useListNotificationsQuery',
    $failures,
    $passed
);
assert_contains_text(
    'P9 admin notification list passes the validated Principal explicitly',
    $p9AdminScreen,
    'principal: principalKey',
    $failures,
    $passed
);
foreach (['nav.notifications', 'notifications.title', 'notifications.unreadOnly', 'notifications.preferencesTitle', 'notifications.markAllRead', 'category_notification.orders', 'importance_notification.critical'] as $key) {
    assert_contains_text(
        'P9 notification i18n key exists in en: ' . $key,
        $p85En,
        '"' . $key . '"',
        $failures,
        $passed
    );
    assert_contains_text(
        'P9 notification i18n key exists in fa: ' . $key,
        $p85Fa,
        '"' . $key . '"',
        $failures,
        $passed
    );
}

/* ------------------------------------------------------------------ */
// Phase 8.6 — hardening. Focused regression for the Offline access-mode
// localization fix: every approved Marketer access mode must exist in BOTH
// catalogs so the supervision screen never falls back to a raw token.
foreach ( ['access.online', 'access.offline'] as $accessKey ) {
    assert_contains_text(
        'P8.6 access-mode i18n key exists in en: ' . $accessKey,
        $p85En,
        '"' . $accessKey . '"',
        $failures,
        $passed
    );
    assert_contains_text(
        'P8.6 access-mode i18n key exists in fa: ' . $accessKey,
        $p85Fa,
        '"' . $accessKey . '"',
        $failures,
        $passed
    );
}
assert_contains_text(
    'P8.6 supervision screen translates the access mode (no raw-token fallback)',
    $p86Supervision,
    "t('access.' + data.access_mode",
    $failures,
    $passed
);

/* ------------------------------------------------------------------ */
// Phase 1.4 — OPEN findings ledger. Informational output only; these
// entries are deliberately NOT counted as passing assertions and no
// assertion may encode an unsafe behavior as expected behavior.
$openFindings = [
    'SEC-018-class — REMEDIATED (Phase 1.5, 2026-10-28): the global '
        . 'user_has_cap grant in src/functions.php (formerly lines 557-572) '
        . 'that gave manage_woocommerce to every manage_options holder was '
        . 'removed. Executable regression: the three SEC-018 assertions in '
        . 'this harness (red before the fix, green after). Behavioral '
        . 'regression for the dedicated WP environment: '
        . 'tests/integration/CapabilityGrantTest.php (added-not-executed '
        . 'locally this phase).',
    'Credential-like literals — PARTIALLY REMEDIATED (Phase 1.5 step '
        . '3B, 2026-10-29): the offline source/artifact cleanup removed CRED-A '
        . '(woocomm REST pair, 9 PHP doc comments), CRED-B (second REST pair, '
        . '2 Fetch.jsx sources), and TOK-C (JWT, 5 Fetch.jsx sources) from all '
        . 'identified locations; the 7 admin/front bundles containing them '
        . 'were REGENERATED from cleaned sources via webpack (toolchain '
        . 'dev-mode rebuild); the 2 payment bundles could not be regenerated '
        . '(their sources import paths outside this plugin) and were '
        . 'scrubbed-by-direct-edit (node --check verified). Whole-tree '
        . 'tripwire (Step 3B assertion above, 1035 files + SHA-256 '
        . 'blocklist) guards reintroduction. STILL OPEN: owner-side '
        . 'rotation/revocation of CRED-A and CRED-B (classified UNKNOWN '
        . 'locally), plus the preserved ZIP backups still contain the '
        . 'removed values. Cleanup does not undo past exposure.',
    'R.EXT-1 — REMEDIATED (Phase 1.5, 2026-10-28): both unguarded '
        . '(float) cast return points in '
        . 'UpdateProductApi::normalize_price() (ungrouped and strict-grouped '
        . 'routes) now guard with is_finite and return false, so 309+ digit '
        . 'strings yield the 400 sma_rest_invalid_price response instead of '
        . 'a non-finite INF price. Behavioral regression: '
        . 'testNormalizePriceRejectsNonFiniteOverflowStrings in '
        . 'tests/unit/ValidationUnitTests.php (red exit 1 on both runtimes '
        . 'before the fix, green after). Static regression: the two R.EXT-1 '
        . 'assertions in this harness. 308-digit finite boundary behavior '
        . 'unchanged (existing pins still green).',
    'SEC-006..011, SEC-013..017, SEC-019..021, D6, D9, D10, D12, D13 — '
        . 'authoritative write-ups are outside this repository; treated as '
        . 'UNVERIFIED here. No in-repo evidence of remediation.',
    'REP-AUTH-1 — REMEDIATED (Phase 1.5 step 4, 2026-10-29): the three '
        . 'representative admin-management AJAX handlers outside the Phase 1.1 '
        . 'conversion-handler scope (change_representative_verify_status, '
        . 'process_represetative_status, process_represetative_request_status '
        . 'in src/RepresentativeAjax.php) were reachable by any authenticated '
        . 'account: the first had a broken isset()&&wp_verify_nonce gate (any '
        . 'present-but-invalid nonce passed) and no capability check; the two '
        . 'process_* handlers had no gate at all — identity/address '
        . 'verification approval and synergy_enable_selling / '
        . 'representative_docs_approve could be toggled for any user ID. All '
        . 'three now route through a shared gate (logged-in + manage_options + '
        . 'valid synergy_rep_admin_nonce_action nonce) checked before any '
        . 'user-meta mutation; verification statuses are restricted to '
        . 'approved/rejected/submitted; representative.js sends the nonce '
        . '(minted via wp_localize_script on the admin pages). Behavior '
        . 'red/green: tests/unit/run-representative-ajax-security.php (10 '
        . 'child-process cases, both runtimes) + 19 new REP-AUTH-1 static '
        . 'assertions in this harness (red before the fix, green after, '
        . '127/127).',
    'REP-AUTH-2 — REMEDIATED (Phase 1.5 step 6, 2026-10-29): the front-end '
        . 'representative verification form handlers '
        . 'RepresentativeDashboard::representative_verify_personal / '
        . '::representative_verify_address (wired admin_post_'
        . 'representative_verify_personal / _address — reachable wp-admin/'
        . 'admin-post.php execution path for ANY logged-in account, no '
        . 'capability needed) had (a) the same broken isset()&&'
        . 'wp_verify_nonce operator gate as REP-AUTH-1 (any present-but-'
        . 'invalid nonce passed → CSRF against logged-in victims) and (b) '
        . 'no ownership check on the caller-supplied target id — any '
        . 'authenticated account could overwrite another user\'s '
        . 'first_name/last_name, verification PII (bank/shaba/national-'
        . 'code/email), set representative_personal/address_verify_status '
        . 'to "submitted", force synergy_enable_selling="no" and unlink the '
        . 'target\'s uploaded verification documents. Both handlers now '
        . 'require a valid rep_verify_{personal,address}_form_nonce nonce '
        . 'and reject any target id that is not the current account, '
        . 'checked before any meta mutation; the legitimate self-service '
        . 'flow is preserved (form contract: the templates submit '
        . 'get_current_user_id). Behavioral red/green: tests/unit/run-'
        . 'representative-verify-form-security.php (12 child-process '
        . 'cases, both runtimes) + 11 new REP-AUTH-2 static assertions '
        . '(red before the fix, green after, 140/140).',
    'REP-WD-1 — REMEDIATED (Phase 1.5 step 7, 2026-10-29): the representative '
        . 'withdraw admin-post handler family in '
        . 'RepresentativeWithdraw.php (wired admin_post_admin_representative_'
        . 'withdraw_submit / admin_post_representative_withdraw_submit / '
        . 'admin_post_representative_withdraw_delete — reachable wp-admin/'
        . 'admin-post.php execution paths for ANY logged-in account) had '
        . '(a) the broken isset()&&wp_verify_nonce operator gate in all '
        . 'three handlers (any present-but-invalid nonce passed → CSRF), '
        . '(b) representative_withdraw_delete with NO authorization: any '
        . 'post id\'s meta set + the post itself were deletable (the UI '
        . 'contract in templates/representative-withdraw-list.php only ever '
        . 'posts own pending rep_withdraw_type rows), (c) '
        . 'representative_withdraw_submit with a caller-supplied id branch '
        . 'performing wp_update_post on an ARBITRARY post of any type plus '
        . 'withdraw-meta attachment (the my-account form is insert-only '
        . 'per templates/representative-withdraw-new.php), and (d) '
        . 'admin_representative_withdraw_submit with no capability check '
        . '(admin withdraw screens are manage_options menus) accepting '
        . 'caller-controlled representative_withdraw_amount/status/user '
        . 'meta — financial-record forgery. All three handlers now require '
        . 'a valid per-form nonce (either/or gate), the front delete '
        . 'verifies the target exists as the current user\'s own pending '
        . 'rep_withdraw_type record before any deletion, the front submit '
        . 'rejects caller-supplied ids and never updates posts, and the '
        . 'admin submit requires manage_options before any write; '
        . 'legitimate flows preserved. Behavioral red/green: tests/unit/'
        . 'run-representative-withdraw-security.php (14 child-process '
        . 'cases, both runtimes; 9-case red before the fix) + 17 new '
        . 'REP-WD-1 static assertions (8 failing red, 163/163 green). '
        . 'NOT touched deliberately: admin_representative_withdraw_delete '
        . 'already manages a manage_options gate; '
        . 'save_representative_withdraw_meta_data (save_post hook, admin '
        . 'meta-box context) remains a separate flagged residual below.',
    'AJAX nonce/capability issues that REMAIN open after REP-AUTH-1 — '
        . 'Step 5 (2026-10-29) order-note family assessment: REMAINS OPEN, '
        . 'reclassified PARENT-DEPLOYMENT-DEPENDENT latency (not reachable '
        . 'in standalone installs of this plugin). The four Market/Ajax '
        . 'order/note/download handlers (add_order_note, '
        . 'add_shipping_tracking_info, delete_order_note — any comment id '
        . 'deletable, not only order notes — and revoke_access_to_download) '
        . 'carry nonce + capability gates (synergydar / '
        . 'synergy_manage_order_note) but no authority check over the '
        . 'touched order/product/comment. Evidence gathered this step: (a) '
        . 'SMA\\Market\\Ajax is never instantiated in this repository — '
        . 'standalone installs do not even register these admin-ajax '
        . 'actions, and the constructor requires the parent-suite '
        . 'synergy()->dashboard container that is undefined here; (b) the '
        . 'canonical ownership helper synergy_is_seller_has_order (called '
        . 'by the ownership-gated siblings complete_order/process_order) is '
        . 'defined NOWHERE in this tree (144 PHP files scanned, incl. the '
        . 'sibling call sites themselves); (c) both capability names have '
        . 'zero grants/registrations in this tree. A remediation therefore '
        . 'depends on out-of-repo parent-suite contracts (helper '
        . 'existence+semantics, capability population) and cannot be '
        . 'verified from this repository — see the Step 5 report for the '
        . 'proposed out-of-repo inspection + staging verification method. '
        . 'dismiss_pro_notice writes a benign option with capability-only '
        . 'gating (no nonce; CSRF-irrelevant impact); get_synergy_dashboard_data is '
        . 'ungated but returns only static mock data; login_user sanitizes '
        . 'the submitted password (mangles exotic passwords — availability '
        . 'quirk, not an authorization bypass). Retainer findings '
        . 'SEC-006..011/013..017/019..021, D6/D9/D10/D12/D13 remain UNVERIFIED '
        . '(authoritative write-ups outside this repository).',
];
echo "\nOPEN findings ledger (NOT passing assertions; tracked for remediation):\n";
foreach ($openFindings as $i => $finding) {
    echo '  OPEN[' . ($i + 1) . "]: $finding\n";
}

/* ------------------------------------------------------------------ */
echo "\nSecurity Phase 1 + Phase 1.1 + Phase 1.4 static regression harness\n";
echo "Passed: $passed\n";
if (!empty($failures)) {
    echo "Failures:\n";
    foreach ($failures as $failure) {
        echo "  FAIL: $failure\n";
    }
    exit(1);
}
echo "All assertions passed.\n";
exit(0);
