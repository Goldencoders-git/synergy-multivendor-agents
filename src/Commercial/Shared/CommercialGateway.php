<?php
/**
 * Commercial WP boundary gateway (Phase 5).
 *
 * The ONE place across the commercial modules that touches WordPress
 * persistence primitives: post types for agreements/assignments, user meta
 * enrollment/profile records, module-state options, identity probes and
 * the legacy seller-catalogue attribution rule. Every remaining commercial
 * class is WordPress-free (pure domain logic) — which keeps the domain
 * testable against in-memory WP doubles, mirrors the established plugin
 * persistence conventions (WP-native storage ONLY: this plugin uses roles,
 * user meta, options and hidden CPTs; there are NO custom SQL tables and
 * NO migration execution is authorized yet), and keeps the Authorization /
 * validation decisions OUT of the storage layer.
 *
 * Persistence precedent adopted deliberately (P5 §7 step 1–2):
 *  - agreements live in ONE hidden post type `sma_agreement_type`
 *    (meta-based records; legacy `rep_withdraw_type` precedent);
 *  - network product assignments live in hidden `sma_assignment_type`;
 *  - enrollment/profile records stay in user meta under stable keys;
 *  - module enable state and configurable hierarchy metadata stay in
 *    options (the established settings-group convention).
 *
 * Documented LIMITS (never silently approximated; owner-input pending):
 *  - No DB-level unique index exists for "one active assignment per
 *    (network, product)" or "one active agreement per (vendor, party)":
 *    uniqueness is enforced in-process by the owning services. A custom
 *    table + unique index would be a new persistence decision requiring
 *    explicit owner authorization (P5 §7 stop condition).
 *  - WP-native writes are individually atomic but not transactional
 *    across insert + meta writes; services therefore read back the
 *    record after creation and surface a structured internal failure on
 *    inconsistency instead of a false success.
 *
 * @package SMA\Commercial\Shared
 */

namespace SMA\Commercial\Shared;

final class CommercialGateway {

	const AGREEMENT_POST_TYPE   = 'sma_agreement_type';
	const ASSIGNMENT_POST_TYPE  = 'sma_assignment_type';
	const ATTRIBUTION_POST_TYPE = 'sma_attribution_type';
	const COMMISSION_POST_TYPE  = 'sma_commission_type';

	const OPTION_MODULES        = 'sma_commercial_modules';
	const OPTION_HIERARCHY      = 'sma_marketer_hierarchy';
	const OPTION_POOL_DIST      = 'sma_commission_pool_distribution';

	const META_AFFILIATE = 'sma_affiliate_profile';
	const META_MARKETER  = 'sma_marketer_profile';

	const META_CATEGORY = 'sma_agree_category';
	const META_VENDOR   = 'sma_agree_vendor';
	const META_PARTY    = 'sma_agree_party';
	const META_SPONSOR  = 'sma_agree_sponsor';
	const META_SPONSOR_TYPE = 'sma_agree_sponsor_type';
	const META_STATUS   = 'sma_agree_status';
	const META_TERMS    = 'sma_agree_terms';
	const META_VALID_FROM = 'sma_agree_valid_from';
	const META_VALID_TO   = 'sma_agree_valid_to';
	const META_HISTORY  = 'sma_agree_history';

	const META_ROOT        = 'sma_asmt_root';
	const META_OUTSTANDING = 'sma_asmt_outstanding';
	const META_STATUS_ASMT = 'sma_asmt_status';
	const META_ENDED_AT    = 'sma_asmt_ended_at';

	/**
	 * Attribution record meta (Phase 6). Identity keys are ALWAYS numeric
	 * WP ids (order id, product id, participant id) — never names/titles
	 * (the approved P5 §3 rule carried into Phase 6).
	 */
	const ATTR_META_ORDER      = 'sma_attr_order';
	const ATTR_META_PRODUCT    = 'sma_attr_product';
	const ATTR_META_VENDOR     = 'sma_attr_vendor';
	const ATTR_META_KIND       = 'sma_attr_kind';
	const ATTR_META_PARTY      = 'sma_attr_party';
	const ATTR_META_AGREEMENT  = 'sma_attr_agreement';
	const ATTR_META_ASSIGNMENT = 'sma_attr_assignment';
	const ATTR_META_SPONSOR_REP = 'sma_attr_sponsor_rep';
	const ATTR_META_SPONSOR_TYPE = 'sma_attr_sponsor_type';
	const ATTR_META_STATUS     = 'sma_attr_status';
	const ATTR_META_HISTORY    = 'sma_attr_history';
	const ATTR_META_FINGERPRINT = 'sma_attr_fingerprint';

	/**
	 * Commission obligation meta (Phase 6). Every field is traceable and
	 * reproducible: the BASIS map records rule version + all calculation
	 * inputs; amounts are stored WITHOUT rounding (no rounding has been
	 * approved — see the Phase 6 decision table).
	 */
	const COMM_META_ORDER       = 'sma_comm_order';
	const COMM_META_PRODUCT     = 'sma_comm_product';
	const COMM_META_ATTRIBUTION = 'sma_comm_attribution';
	const COMM_META_PARTY       = 'sma_comm_party';
	const COMM_META_LEVEL       = 'sma_comm_level';
	const COMM_META_AGREEMENT   = 'sma_comm_agreement';
	const COMM_META_MODE        = 'sma_comm_mode';
	const COMM_META_TYPE        = 'sma_comm_type';
	const COMM_META_AMOUNT      = 'sma_comm_amount';
	const COMM_META_PAYER       = 'sma_comm_payer';
	const COMM_META_PAYER_VENDOR = 'sma_comm_payer_vendor';
	const COMM_META_PAYER_REP   = 'sma_comm_payer_rep';
	const COMM_META_FUNDING     = 'sma_comm_funding';
	const COMM_META_POOL        = 'sma_comm_pool';
	const COMM_META_STATUS      = 'sma_comm_status';
	const COMM_META_BASIS       = 'sma_comm_basis';
	const COMM_META_HISTORY     = 'sma_comm_history';
	const COMM_META_FIN_SEQ     = 'sma_comm_financial_seq';

	/**
	 * P7.2 refund-allocation traceability (per obligation): append-only
	 * list of refund allocations [ refund => id, amount => exact decimal
	 * string, state => AttributionVocabulary::REFUND_ALLOC_*, extra
	 * allocation context ]. Never a journal posting itself — the posting
	 * always happens through the financial engine's exactly-once path.
	 */
	const COMM_META_REFUND_ALLOC = 'sma_comm_refund_alloc';

	const ADJUSTMENT_POST_TYPE = 'sma_adjustment_type';

	/* P7.3 settlement records (hidden CPTs). */

	const BATCH_POST_TYPE    = 'sma_batch_type';

	const ALLOC_POST_TYPE    = 'sma_alloc_type';

	/**
	 * P7.4 settlement payment record (hidden CPT, same WP-native
	 * persistence precedent). The durable payment intent/attempt/
	 * outcome record: created BEFORE dispatch, append-only history,
	 * redacted provider evidence, replay ledger for callbacks.
	 */
	const PAYMENT_POST_TYPE = 'sma_payment_type';

	/**
	 * P7.2 financial adjustment record meta (hidden CPT, WP-native —
	 * the plugin's established persistence precedent; NO custom SQL
	 * table). Every field is traceable: exact decimal-string amounts,
	 * closed vocabularies for type/direction, ids for identities.
	 */
	const ADJ_META_BENEFICIARY_TYPE = 'sma_adj_beneficiary_type';
	const ADJ_META_BENEFICIARY      = 'sma_adj_beneficiary';
	const ADJ_META_DIRECTION        = 'sma_adj_direction';
	const ADJ_META_AMOUNT           = 'sma_adj_amount';
	const ADJ_META_CURRENCY         = 'sma_adj_currency';
	const ADJ_META_REASON           = 'sma_adj_reason';
	const ADJ_META_SOURCE_KIND      = 'sma_adj_source_kind';
	const ADJ_META_SOURCE_REF       = 'sma_adj_source_ref';
	const ADJ_META_ACTOR            = 'sma_adj_actor';
	const ADJ_META_FIN_SEQ          = 'sma_adj_financial_seq';
	const ADJ_META_KEY              = 'sma_adj_idempotency_key';
	const ADJ_META_CREATED_AT       = 'sma_adj_created_at';
	const ADJ_META_HISTORY          = 'sma_adj_history';

	/* P7.3 settlement batch metas. */
	const BATCH_META_STATUS       = 'sma_batch_status';
	const BATCH_META_BENEFICIARY_TYPE = 'sma_batch_beneficiary_type';
	const BATCH_META_BENEFICIARY  = 'sma_batch_beneficiary';
	const BATCH_META_CURRENCY     = 'sma_batch_currency';
	const BATCH_META_PERIOD_FROM  = 'sma_batch_period_from';
	const BATCH_META_PERIOD_TO    = 'sma_batch_period_to';
	const BATCH_META_TOTALS       = 'sma_batch_totals';
	const BATCH_META_HISTORY      = 'sma_batch_history';
	const BATCH_META_KEY          = 'sma_batch_idempotency_key';
	const BATCH_META_CREATED_AT   = 'sma_batch_created_at';
	const BATCH_META_MEMBERS      = 'sma_batch_members';

	/* P7.4 approval/rejection decision records (durable, written once). */
	const BATCH_META_APPROVAL     = 'sma_batch_approval';
	const BATCH_META_REJECTION    = 'sma_batch_rejection';

	/* P7.3 settlement allocation metas. */
	const ALLOC_META_BATCH          = 'sma_alloc_batch';
	const ALLOC_META_OBLIGATION     = 'sma_alloc_obligation';
	const ALLOC_META_ORDER          = 'sma_alloc_order';
	const ALLOC_META_PARTY          = 'sma_alloc_party';
	const ALLOC_META_BENEFICIARY_TYPE = 'sma_alloc_beneficiary_type';
	const ALLOC_META_BENEFICIARY   = 'sma_alloc_beneficiary';
	const ALLOC_META_AMOUNT        = 'sma_alloc_amount';
	const ALLOC_META_CURRENCY      = 'sma_alloc_currency';
	const ALLOC_META_STATE         = 'sma_alloc_state';
	const ALLOC_META_KEY           = 'sma_alloc_idempotency_key';
	const ALLOC_META_CREATED_AT    = 'sma_alloc_created_at';

	/* P7.4 settlement payment metas. */
	const PAY_META_BATCH           = 'sma_pay_batch';
	const PAY_META_STATE           = 'sma_pay_state';
	const PAY_META_AMOUNT          = 'sma_pay_amount';
	const PAY_META_CURRENCY        = 'sma_pay_currency';
	const PAY_META_BENEFICIARY_TYPE = 'sma_pay_beneficiary_type';
	const PAY_META_BENEFICIARY     = 'sma_pay_beneficiary';
	const PAY_META_KEY             = 'sma_pay_idempotency_key';
	const PAY_META_PROVIDER        = 'sma_pay_provider';
	const PAY_META_PROVIDER_REF    = 'sma_pay_provider_ref';
	const PAY_META_EVIDENCE        = 'sma_pay_evidence';       // REDACTED provider evidence only.
	const PAY_META_ATTEMPTS        = 'sma_pay_attempts';
	const PAY_META_HISTORY         = 'sma_pay_history';        // append-only attempt/decision log.
	const PAY_META_CALLBACKS       = 'sma_pay_callbacks';      // append-only callback receipts (replay ledger).
	const PAY_META_APPROVAL        = 'sma_pay_approval';       // durable approval snapshot {by, at, seq}.
	const PAY_META_FIN_SEQ         = 'sma_pay_financial_seq';  // the payout posting's ledger sequence.
	const PAY_META_RECONCILIATION  = 'sma_pay_reconciliation'; // latest reconciliation report.
	const PAY_META_CREATED_AT      = 'sma_pay_created_at';
	const PAY_META_UPDATED_AT      = 'sma_pay_updated_at';

	/**
	 * P7.3 — the append-only settlement list of ONE commission
	 * obligation (membership + holds + settlement outcomes). Read as a
	 * SEPARATE method on purpose: the readCommission() returned array
	 * shape is a preserved P6/P7.1 contract and is not extended.
	 */
	const COMM_META_SETTLEMENT = 'sma_comm_settlement';

	/**
	 * Registered-post-type guard (register_post_type must be called once).
	 *
	 * @var bool
	 */
	private static $postTypesRegistered = false;

	/**
	 * @param string[] $capabilityPrefixesIgnored Reserved for future hooks.
	 * @return void
	 */
	public function hookPostTypes() {
		if ( self::$postTypesRegistered ) {
			return;
		}
		self::$postTypesRegistered = true;
		add_action( 'init', [ $this, 'registerPostTypes' ] );
	}

	/**
	 * Hidden post types (public=false, no UI, no REST, no rewrite — same
	 * shape as the legacy rep_withdraw_type registration).
	 *
	 * @return void
	 */
	public function registerPostTypes() {
		if ( ! self::$postTypesRegistered ) {
			self::$postTypesRegistered = true;
		}
		$common = [
			'public'              => false,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'show_in_rest'        => false,
			'rewrite'             => false,
			'query_var'           => false,
			'exclude_from_search' => true,
			'supports'            => [ 'author', 'custom-fields' ],
		];

		register_post_type( self::AGREEMENT_POST_TYPE, array_merge( $common, [
			'labels' => [ 'name' => 'SMA Agreements' ],
		] ) );

		register_post_type( self::ASSIGNMENT_POST_TYPE, array_merge( $common, [
			'labels' => [ 'name' => 'SMA Assignments' ],
		] ) );

		register_post_type( self::ATTRIBUTION_POST_TYPE, array_merge( $common, [
			'labels' => [ 'name' => 'SMA Attribution' ],
		] ) );

		register_post_type( self::COMMISSION_POST_TYPE, array_merge( $common, [
			'labels' => [ 'name' => 'SMA Commissions' ],
		] ) );

		register_post_type( self::ADJUSTMENT_POST_TYPE, array_merge( $common, [
			'labels' => [ 'name' => 'SMA Financial Adjustments' ],
		] ) );

		// P7.3 settlement records: same hidden persistence shape.
		register_post_type( self::BATCH_POST_TYPE, array_merge( $common, [
			'labels' => [ 'name' => 'SMA Settlement Batches' ],
		] ) );

		register_post_type( self::ALLOC_POST_TYPE, array_merge( $common, [
			'labels' => [ 'name' => 'SMA Settlement Allocations' ],
		] ) );

		register_post_type( self::PAYMENT_POST_TYPE, array_merge( $common, [
			'labels' => [ 'name' => 'SMA Settlement Payments' ],
		] ) );
	}

	/* ------------------------------------------------------------------ *
	 * Options (module enable state + configurable hierarchy metadata).    *
	 * ------------------------------------------------------------------ */

	/**
	 * Module enable state: ['representatives'=>bool, 'affiliates'=>bool,
	 * 'marketers'=>bool, 'attribution'=>bool]. Missing/absent = OFF
	 * (conservative default).
	 *
	 * @return array<string, bool>
	 */
	public function moduleState() {
		$raw = get_option( self::OPTION_MODULES, [] );
		if ( ! is_array( $raw ) ) {
			return [ 'representatives' => false, 'affiliates' => false, 'marketers' => false, 'attribution' => false, 'settlements' => false ];
		}

		return [
			'representatives' => isset( $raw['representatives'] ) && $raw['representatives'] === true,
			'affiliates'      => isset( $raw['affiliates'] ) && $raw['affiliates'] === true,
			'marketers'       => isset( $raw['marketers'] ) && $raw['marketers'] === true,
			'attribution'     => isset( $raw['attribution'] ) && $raw['attribution'] === true,
			'settlements'     => isset( $raw['settlements'] ) && $raw['settlements'] === true,
		];
	}

	/**
	 * @param array<string, bool> $state
	 * @return bool
	 */
	public function setModuleState( array $state ) {
		$normalized = [
			'representatives' => isset( $state['representatives'] ) && $state['representatives'] === true,
			'affiliates'      => isset( $state['affiliates'] ) && $state['affiliates'] === true,
			'marketers'       => isset( $state['marketers'] ) && $state['marketers'] === true,
			'attribution'     => isset( $state['attribution'] ) && $state['attribution'] === true,
			'settlements'     => isset( $state['settlements'] ) && $state['settlements'] === true,
		];

		return update_option( self::OPTION_MODULES, $normalized, false );
	}

	/**
	 * Configurable hierarchy metadata for marketer networks:
	 * [ 'max_depth' => int, 'titles' => [ [ 'level' => int, 'title' => string ], ... ] ].
	 * NOTHING is hard-coded: absent config = no titles and a documented
	 * conservative max depth used only for validation (see service).
	 *
	 * @return array<string, mixed>
	 */
	public function hierarchyConfig() {
		$raw = get_option( self::OPTION_HIERARCHY, [] );
		if ( ! is_array( $raw ) ) {
			return [ 'max_depth' => null, 'titles' => [] ];
		}
		$maxDepth = isset( $raw['max_depth'] ) && is_int( $raw['max_depth'] ) && $raw['max_depth'] >= 1 && $raw['max_depth'] <= 8
			? $raw['max_depth'] : null;
		$titles = [];
		if ( isset( $raw['titles'] ) && is_array( $raw['titles'] ) ) {
			foreach ( $raw['titles'] as $entry ) {
				if ( is_array( $entry ) && isset( $entry['level'] ) && is_int( $entry['level'] )
					&& $entry['level'] >= 0 && isset( $entry['title'] )
					&& is_string( $entry['title'] ) && $entry['title'] !== '' ) {
					$titles[ $entry['level'] ] = $entry['title'];
				}
			}
		}
		ksort( $titles );

		return [ 'max_depth' => $maxDepth, 'titles' => $titles ];
	}

	/**
	 * @param array<string, mixed> $config Validated by the owning service.
	 * @return bool
	 */
	public function setHierarchyConfig( array $config ) {
		$titles = [];
		foreach ( $config['titles'] as $level => $title ) {
			$titles[] = [ 'level' => (int) $level, 'title' => (string) $title ];
		}

		return update_option( self::OPTION_HIERARCHY, [
			'max_depth' => $config['max_depth'],
			'titles'    => $titles,
		], false );
	}

	/**
	 * Phase 6 — OWNER-CONFIGURED shared-pool distribution scheme.
	 *
	 * The within-pool split (how a shared pool is distributed among network
	 * levels) is deliberately NOT hard-coded anywhere. The owner signs off
	 * a scheme by writing this option:
	 *
	 *   [ level(int 0..8) => share(float 0..1), ... ] with Σ shares == 1
	 *
	 * An ABSENT/invalid option returns [] and the distribution is BLOCKED
	 * (owner decision required — never silently split by any invented rule).
	 *
	 * @return array<int, float> Validated map (ascending level) or [].
	 */
	public function poolDistributionConfig() {
		$raw = get_option( self::OPTION_POOL_DIST, [] );
		if ( ! is_array( $raw ) || $raw === [] ) {
			return [];
		}

		$out = [];
		$sum = 0.0;
		foreach ( $raw as $level => $share ) {
			$levelIsInt = is_int( $level ) && $level >= 0 && $level <= 8;
			$levelIsStr = is_string( $level ) && preg_match( '/^\d$/', $level ) === 1;
			if ( ! $levelIsInt && ! $levelIsStr ) {
				return [];
			}
			$levelValue = (int) $level;
			$shareValue = AgreementVocabulary::nonNegativeAmount( $share );
			if ( $shareValue === null || $shareValue > 1.0 ) {
				return [];
			}
			$out[ $levelValue ] = $shareValue;
			$sum += $shareValue;
		}
		if ( abs( $sum - 1.0 ) > 1.0E-9 || $out === [] ) {
			return [];
		}
		ksort( $out );

		return $out;
	}

	/* ------------------------------------------------------------------ *
	 * Identity / seller model                                             *
	 * ------------------------------------------------------------------ */

	/**
	 * @param int $userId
	 * @return bool
	 */
	public function userExists( $userId ) {
		$userId = (int) $userId;
		if ( $userId < 1 ) {
			return false;
		}

		// Fail-closed: WP's get_userdata() signals a missing user with
		// false — and some wrappers with null. Only a REAL user object
		// proves existence; `!== false` would admit the null case.
		return is_object( get_userdata( $userId ) );
	}

	/**
	 * @param int $userId
	 * @return string[]
	 */
	public function userRoles( $userId ) {
		if ( function_exists( 'get_userdata' ) ) {
			$user = get_userdata( (int) $userId );
			if ( $user && isset( $user->roles ) && is_array( $user->roles ) ) {
				return array_values( $user->roles );
			}
		}

		return function_exists( 'synergy_user_roles' ) ? (array) synergy_user_roles( (int) $userId ) : [];
	}

	/**
	 * Capability probe (legacy `user_can` semantics; representatives and
	 * sellers share roles per the P4.1 model — no cap is ever granted here).
	 *
	 * @param int    $userId
	 * @param string $capability
	 * @return bool
	 */
	public function userCan( $userId, $capability ) {
		$userId = (int) $userId;
		if ( $userId < 1 ) {
			return false;
		}

		return user_can( $userId, (string) $capability );
	}

	/**
	 * Representative-role check through the existing legacy helper only.
	 *
	 * @param int $userId
	 * @return bool
	 */
	public function isRepresentative( $userId ) {
		if ( ! function_exists( 'synergy_is_user_representative' ) ) {
			return false;
		}

		return (bool) synergy_is_user_representative( (int) $userId );
	}

	/**
	 * @return int
	 */
	public function currentUserId() {
		return (int) get_current_user_id();
	}

	/**
	 * Seller-role id list from the LEGACY settings (representation of the
	 * existing commission attribution policy — P5 adopts it verbatim; the
	 * catalogue-availability policy itself stays an UNRESOLVED owner
	 * decision and is never re-invented here).
	 *
	 * @return string[]
	 */
	public function permittedSellerRoles() {
		if ( function_exists( 'synergy_get_option' ) ) {
			$roles = synergy_get_option( 'representative_permitted_admin_roles', 'synergy_representative_setting', [] );
			if ( is_array( $roles ) ) {
				$out = [];
				foreach ( $roles as $entry ) {
					if ( is_string( $entry ) && '' !== $entry ) {
						$out[] = $entry;
					} elseif ( is_array( $entry ) && isset( $entry['id'] ) && '' !== (string) $entry['id'] ) {
						$out[] = (string) $entry['id'];
					}
				}

				return array_values( array_unique( $out ) );
			}
		}

		return [];
	}

	/**
	 * Legacy-adopted catalogue rule: a marketplace product belongs to a
	 * vendor when the product's post author is that vendor AND the
	 * author's role passes the legacy permitted-seller-role filter (the
	 * EXACT rule `get_customer_order_commission()` uses to attribute
	 * vendors). Ownership semantics stay identical to the legacy model.
	 *
	 * @param int $vendorId
	 * @param int $productId Marketplace product id.
	 * @return bool
	 */
	public function vendorOwnsProduct( $vendorId, $productId ) {
		$author = $this->productAuthor( $productId );
		if ( $author === null || $author !== (int) $vendorId ) {
			return false;
		}

		$permitted = $this->permittedSellerRoles();
		if ( $permitted === [] ) {
			return false;
		}

		foreach ( $this->userRoles( $author ) as $role ) {
			if ( in_array( $role, $permitted, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Marketplace product existence by ID (post type 'product'). Never by
	 * title or display name (P5 §3 approved rule).
	 *
	 * @param int $productId
	 * @return bool
	 */
	public function productExists( $productId ) {
		$post = get_post( (int) $productId );
		if ( ! $post || ! is_object( $post ) ) {
			return false;
		}

		return property_exists( $post, 'post_type' ) && $post->post_type === 'product';
	}

	/**
	 * @param int $productId
	 * @return int|null Post author id, or null when not a valid product.
	 */
	public function productAuthor( $productId ) {
		$post = get_post( (int) $productId );
		if ( ! $post || ! is_object( $post ) ) {
			return null;
		}
		if ( ! property_exists( $post, 'post_type' ) || $post->post_type !== 'product' ) {
			return null;
		}

		return (int) $post->post_author;
	}

	/**
	 * READ-ONLY list of the marketplace products owned by ONE vendor
	 * (Phase 8.2 vendor portal).
	 *
	 * Ownership narrowing is SERVER-SIDE by construction: the post query
	 * itself is author-scoped (`author` + post type 'product' + published
	 * status), so no client-supplied filter can widen it — this mirrors
	 * the approved Phase 8.1 `vendor_product` ownership contract
	 * (author == identity) at the LIST level. The attribution-side
	 * catalogue rule (`vendorOwnsProduct`, author + permitted roles)
	 * stays untouched: it governs attribution, not portal ownership.
	 *
	 * The payload carries ONLY catalog fields (id/title/status/date/
	 * permalink) — no financial figures, no computed balances (P8-D3:
	 * financial visibility belongs to 8.3 and stays out of 8.2). No
	 * WooCommerce API is required: plain post fields keep this safe when
	 * WooCommerce/Dokan is absent (P8-D1). Fail-safe: any storage error
	 * yields an empty list, never a fatal.
	 *
	 * @param int $vendorId
	 * @return array<int, array<string,mixed>>
	 */
	public function vendorProducts( $vendorId ) {
		$vendorId = (int) $vendorId;
		if ( $vendorId < 1 ) {
			return [];
		}

		$ids = get_posts( [
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'author'         => $vendorId,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'DESC',
			'posts_per_page' => 200,
		] );
		if ( ! is_array( $ids ) ) {
			return [];
		}

		$items = [];
		foreach ( $ids as $productId ) {
			$post = get_post( (int) $productId );
			if ( ! $post || ! is_object( $post )
				|| ! property_exists( $post, 'post_type' )
				|| $post->post_type !== 'product' ) {
				continue;
			}

			$items[] = [
				'id'         => (int) $post->ID,
				'title'      => isset( $post->post_title ) ? (string) $post->post_title : '',
				'status'     => isset( $post->post_status ) ? (string) $post->post_status : '',
				'date'       => isset( $post->post_date ) ? (string) $post->post_date : '',
				'permalink'  => function_exists( 'get_permalink' )
					? (string) get_permalink( (int) $post->ID )
					: '',
			];
		}

		return $items;
	}

	/* ------------------------------------------------------------------ *
	 * WooCommerce order boundary (Phase 6 — the ONE commercial place      *
	 * that reads order objects; the legacy readers in functions.php stay   *
	 * untouched). Identity keys are ONLY numeric order/product/user ids.  *
	 * ------------------------------------------------------------------ */

	/**
	 * Normalized order item rows for attribution + commission computation.
	 *
	 * Row shape: [ 'product' => int, 'vendor' => int, 'quantity' => int,
	 * 'line_total' => float ]. `vendor` is the product's post author under
	 * the SAME legacy rule the existing surfaces use. Items whose product
	 * is missing/deleted are SKIPPED (the crash-guard pattern of the legacy
	 * order readers), never fatal.
	 *
	 * @param int $orderId WooCommerce order id (post id of the order).
	 * @return array<int, array<string,mixed>>|null Null = order unknown/not readable.
	 */
	public function readOrderItems( $orderId ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$order = wc_get_order( (int) $orderId );
		if ( ! $order || ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
			return null;
		}

		$out = [];
		foreach ( $order->get_items() as $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_product' ) ) {
				continue;
			}
			$product = $item->get_product();
			if ( ! $product || ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
				continue;
			}
			$productId = (int) $product->get_id();
			if ( $productId < 1 || ! $this->productExists( $productId ) ) {
				continue;
			}
			$quantity = method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 0;
			$total    = method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0;
			if ( $quantity < 1 || $total < 0.0 ) {
				continue; // Fail-closed: negative/invalid rows never enter attribution.
			}
			$out[] = [
				'product'    => $productId,
				'vendor'     => (int) ( $this->productAuthor( $productId ) ?? 0 ),
				'quantity'   => $quantity,
				'line_total' => $total,
			];
		}

		return $out;
	}

	/**
	 * Order status (WooCommerce get_status semantics, e.g. 'completed').
	 *
	 * @param int $orderId
	 * @return string|null Null when the order is unknown/unreadable.
	 */
	public function readOrderStatus( $orderId ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$order = wc_get_order( (int) $orderId );
		if ( ! $order || ! is_object( $order ) || ! method_exists( $order, 'get_status' ) ) {
			return null;
		}

		return (string) $order->get_status();
	}

	/**
	 * P7.2 — WooCommerce refund reader (the ONE commercial place that
	 * reads refund objects; the same boundary discipline as
	 * readOrderItems). Shape:
	 *
	 *   [ 'id' => int, 'order' => int, 'amount' => float,
	 *     'reason' => string,
	 *     'items' => [ [ 'product' => int, 'quantity' => int,
	 *                   'line_total' => float ], ... ] ]
	 *
	 * All amounts/quantities are NORMALIZED POSITIVE magnitudes of the
	 * refund (a refund line's underlying sign is host-platform detail —
	 * the financial allocation needs the refunded magnitude). Items whose
	 * product is missing/unreadable are SKIPPED (the established
	 * fail-closed row guard). An amount-only refund (no line items) is a
	 * VALID readable refund with an empty items list — per-product
	 * allocation is then impossible by construction (never guessed).
	 *
	 * @param int $refundId WooCommerce refund id.
	 * @return array<string, mixed>|null Null = refund unknown/unreadable.
	 */
	public function readRefund( $refundId ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$refund = wc_get_order( (int) $refundId );
		if ( ! $refund || ! is_object( $refund ) || ! method_exists( $refund, 'get_amount' )
			|| ! method_exists( $refund, 'get_items' ) || ! method_exists( $refund, 'get_parent_id' ) ) {
			return null;
		}

		$amount = abs( (float) $refund->get_amount() );
		if ( $amount <= 0.0 ) {
			return null; // Fail-closed: a zero/negative refund is never allocatable.
		}

		$out = [
			'id'     => (int) $refundId,
			'order'  => (int) $refund->get_parent_id(),
			'amount' => $amount,
			'reason' => method_exists( $refund, 'get_reason' ) ? (string) $refund->get_reason() : '',
			'items'  => [],
		];

		foreach ( $refund->get_items() as $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_product_id' ) ) {
				continue;
			}
			$productId = (int) $item->get_product_id();
			if ( $productId < 1 || ! $this->productExists( $productId ) ) {
				continue;
			}
			$quantity = method_exists( $item, 'get_quantity' ) ? abs( (int) $item->get_quantity() ) : 0;
			$total    = method_exists( $item, 'get_total' ) ? abs( (float) $item->get_total() ) : 0.0;
			if ( $quantity < 1 || $total <= 0.0 ) {
				continue; // Fail-closed: zero rows carry no allocatable basis.
			}
			$out['items'][] = [
				'product'    => $productId,
				'quantity'   => $quantity,
				'line_total' => $total,
			];
		}

		return $out;
	}

	/* ------------------------------------------------------------------ *
	 * Enrollment profiles (independent commercial identities)             *
	 * ------------------------------------------------------------------ */

	/**
	 * @param int    $userId
	 * @param string $key One of META_AFFILIATE / META_MARKETER.
	 * @return array<string, mixed>|null Null = not enrolled.
	 */
	public function enrollmentProfile( $userId, $key ) {
		$value = get_user_meta( (int) $userId, (string) $key, true );
		if ( ! is_array( $value ) || ! isset( $value['status'] ) ) {
			return null;
		}

		return $value;
	}

	/**
	 * @param int                  $userId
	 * @param string               $key
	 * @param array<string, mixed> $profile
	 * @return bool
	 */
	public function saveEnrollmentProfile( $userId, $key, array $profile ) {
		return (bool) update_user_meta( (int) $userId, (string) $key, $profile );
	}

	/**
	 * Enumerate marketers with enrollment profiles (children-listing
	 * support). WP-native: get_users against the meta key — no custom SQL,
	 * no custom tables.
	 *
	 * @return array<int, array<string, mixed>> user id => marketer profile.
	 */
	public function listMarketerProfiles() {
		$users = get_users( [
			'meta_key' => self::META_MARKETER,
			'fields'   => 'ID',
			'number'   => 500,
		] );

		$out = [];
		foreach ( is_array( $users ) ? $users : [] as $uid ) {
			$profile = $this->enrollmentProfile( (int) $uid, self::META_MARKETER );
			if ( is_array( $profile ) ) {
				$out[ (int) $uid ] = $profile;
			}
		}

		return $out;
	}

	/* ------------------------------------------------------------------ *
	 * Agreement records (hidden CPT sma_agreement_type)                   *
	 * ------------------------------------------------------------------ */

	/**
	 * @param array<string, mixed> $data Validated by the service first:
	 *      category, vendor, party, sponsor, sponsorType, status, terms,
	 *      validFrom, validTo, createdAt, history.
	 * @return int|null Post id or null on failure (refuse > false success).
	 */
	public function insertAgreement( array $data ) {
		$id = wp_insert_post( [
			'post_type'   => self::AGREEMENT_POST_TYPE,
			'post_status' => 'publish',
			'post_author' => (int) $data['vendor'],
			'meta_input'  => [
				self::META_CATEGORY    => (string) $data['category'],
				self::META_VENDOR      => (int) $data['vendor'],
				self::META_PARTY       => (int) $data['party'],
				self::META_SPONSOR     => (int) $data['sponsor'],
				self::META_SPONSOR_TYPE => (string) $data['sponsorType'],
				self::META_STATUS      => (string) $data['status'],
				self::META_TERMS       => $data['terms'],
				self::META_VALID_FROM  => $data['validFrom'] !== null ? (int) $data['validFrom'] : 0,
				self::META_VALID_TO    => $data['validTo'] !== null ? (int) $data['validTo'] : 0,
				self::META_HISTORY     => $data['history'],
			],
		] );

		if ( is_wp_error( $id ) || ! is_int( $id ) || $id < 1 ) {
			return null;
		}

		return $id;
	}

	/**
	 * @param int $id
	 * @return array<string, mixed>|null
	 */
	public function readAgreement( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || ! is_object( $post ) || ! property_exists( $post, 'post_type' )
			|| $post->post_type !== self::AGREEMENT_POST_TYPE ) {
			return null;
		}

		$history = get_post_meta( (int) $id, self::META_HISTORY, true );

		return [
			'id'          => (int) $id,
			'category'    => (string) get_post_meta( (int) $id, self::META_CATEGORY, true ),
			'vendor'      => (int) get_post_meta( (int) $id, self::META_VENDOR, true ),
			'party'       => (int) get_post_meta( (int) $id, self::META_PARTY, true ),
			'sponsor'     => (int) get_post_meta( (int) $id, self::META_SPONSOR, true ),
			'sponsorType' => (string) get_post_meta( (int) $id, self::META_SPONSOR_TYPE, true ),
			'status'      => (string) get_post_meta( (int) $id, self::META_STATUS, true ),
			'terms'       => is_array( get_post_meta( (int) $id, self::META_TERMS, true ) ) ? get_post_meta( (int) $id, self::META_TERMS, true ) : [],
			'validFrom'   => ( get_post_meta( (int) $id, self::META_VALID_FROM, true ) > 0 ) ? (int) get_post_meta( (int) $id, self::META_VALID_FROM, true ) : null,
			'validTo'     => ( get_post_meta( (int) $id, self::META_VALID_TO, true ) > 0 ) ? (int) get_post_meta( (int) $id, self::META_VALID_TO, true ) : null,
			'createdAt'   => (int) strtotime( is_object( $post ) && property_exists( $post, 'post_date' ) ? $post->post_date : '1970-01-01 00:00:00 UTC' ),
			'history'     => is_array( $history ) ? $history : [],
		];
	}

	/**
	 * @param int   $id
	 * @param array $metaKeyValues
	 * @return bool
	 */
	public function updateAgreementMeta( $id, array $metaKeyValues ) {
		$ok = true;
		foreach ( $metaKeyValues as $key => $value ) {
			if ( ! update_post_meta( (int) $id, (string) $key, $value ) && get_post_meta( (int) $id, (string) $key, true ) !== $value ) {
				$ok = false;
			}
		}

		return $ok;
	}

	/**
	 * Meta-filter scan of agreement ids (deterministic ascending order).
	 *
	 * @param array<string, mixed> $filters Subset of: category, vendor,
	 *        party, sponsor, sponsorType, status.
	 * @return int[]
	 */
	public function listAgreementIds( array $filters ) {
		$query = [ 'relation' => 'AND' ];
		$map   = [
			'category'    => self::META_CATEGORY,
			'vendor'      => self::META_VENDOR,
			'party'       => self::META_PARTY,
			'sponsor'     => self::META_SPONSOR,
			'sponsorType' => self::META_SPONSOR_TYPE,
			'status'      => self::META_STATUS,
		];
		foreach ( $map as $filterKey => $metaKey ) {
			if ( isset( $filters[ $filterKey ] ) && $filters[ $filterKey ] !== null ) {
				$query[] = [ 'key' => $metaKey, 'value' => $filters[ $filterKey ] ];
			}
		}

		$args = [
			'post_type'      => self::AGREEMENT_POST_TYPE,
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'posts_per_page' => -1,
		];
		if ( count( $query ) > 1 ) {
			$args['meta_query'] = $query;
		}

		$ids = get_posts( $args );

		return is_array( $ids ) ? array_map( 'intval', $ids ) : [];
	}

	/* ------------------------------------------------------------------ *
	 * Assignment records (hidden CPT sma_assignment_type)                 *
	 * ------------------------------------------------------------------ */

	/**
	 * @param array<string, mixed> $data root, vendor, product, agreement,
	 *      status, outstanding, endedAt, createdAt.
	 * @return int|null
	 */
	public function insertAssignment( array $data ) {
		$id = wp_insert_post( [
			'post_type'   => self::ASSIGNMENT_POST_TYPE,
			'post_status' => 'publish',
			'post_author' => (int) $data['vendor'],
			'meta_input'  => [
				self::META_ROOT        => (int) $data['root'],
				self::META_VENDOR      => (int) $data['vendor'],
				'pid_product'          => (int) $data['product'],
				'pid_agreement'        => (int) $data['agreement'],
				self::META_STATUS_ASMT => (string) $data['status'],
				self::META_OUTSTANDING => (string) $data['outstanding'],
				self::META_ENDED_AT    => $data['endedAt'] !== null ? (int) $data['endedAt'] : 0,
			],
		] );

		if ( is_wp_error( $id ) || ! is_int( $id ) || $id < 1 ) {
			return null;
		}

		return $id;
	}

	/**
	 * @param int $id
	 * @return array<string, mixed>|null
	 */
	public function readAssignment( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || ! is_object( $post ) || ! property_exists( $post, 'post_type' )
			|| $post->post_type !== self::ASSIGNMENT_POST_TYPE ) {
			return null;
		}

		$ended = (int) get_post_meta( (int) $id, self::META_ENDED_AT, true );

		return [
			'id'          => (int) $id,
			'root'        => (int) get_post_meta( (int) $id, self::META_ROOT, true ),
			'vendor'      => (int) get_post_meta( (int) $id, self::META_VENDOR, true ),
			'product'     => (int) get_post_meta( (int) $id, 'pid_product', true ),
			'agreement'   => (int) get_post_meta( (int) $id, 'pid_agreement', true ),
			'status'      => (string) get_post_meta( (int) $id, self::META_STATUS_ASMT, true ),
			'outstanding' => (string) get_post_meta( (int) $id, self::META_OUTSTANDING, true ),
			'endedAt'     => $ended > 0 ? $ended : null,
			'createdAt'   => (int) strtotime( is_object( $post ) && property_exists( $post, 'post_date' ) ? $post->post_date : '1970-01-01 00:00:00 UTC' ),
		];
	}

	/**
	 * @param int   $id
	 * @param array $metaKeyValues
	 * @return bool
	 */
	public function updateAssignmentMeta( $id, array $metaKeyValues ) {
		$ok = true;
		foreach ( $metaKeyValues as $key => $value ) {
			if ( ! update_post_meta( (int) $id, (string) $key, $value ) && get_post_meta( (int) $id, (string) $key, true ) !== $value ) {
				$ok = false;
			}
		}

		return $ok;
	}

	/**
	 * @param array<string, mixed> $filters root, vendor, product, agreement, status, outstanding.
	 * @return int[]
	 */
	public function listAssignmentIds( array $filters ) {
		$query = [ 'relation' => 'AND' ];
		$map   = [
			'root'        => self::META_ROOT,
			'vendor'      => self::META_VENDOR,
			'product'     => 'pid_product',
			'agreement'   => 'pid_agreement',
			'status'      => self::META_STATUS_ASMT,
			'outstanding' => self::META_OUTSTANDING,
		];
		foreach ( $map as $filterKey => $metaKey ) {
			if ( isset( $filters[ $filterKey ] ) && $filters[ $filterKey ] !== null ) {
				$query[] = [ 'key' => $metaKey, 'value' => $filters[ $filterKey ] ];
			}
		}

		$args = [
			'post_type'      => self::ASSIGNMENT_POST_TYPE,
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'posts_per_page' => -1,
		];
		if ( count( $query ) > 1 ) {
			$args['meta_query'] = $query;
		}

		$ids = get_posts( $args );

		return is_array( $ids ) ? array_map( 'intval', $ids ) : [];
	}

	/* ------------------------------------------------------------------ *
	 * Attribution records (hidden CPT sma_attribution_type) — Phase 6.    *
	 * ------------------------------------------------------------------ */

	/**
	 * @param array<string, mixed> $data order, product, vendor, kind,
	 *      party, agreement, assignment, sponsorRep, sponsorType, status,
	 *      fingerprint, history.
	 * @return int|null
	 */
	public function insertAttribution( array $data ) {
		$id = wp_insert_post( [
			'post_type'   => self::ATTRIBUTION_POST_TYPE,
			'post_status' => 'publish',
			'post_author' => (int) $data['vendor'],
			'meta_input'  => [
				self::ATTR_META_ORDER       => (int) $data['order'],
				self::ATTR_META_PRODUCT     => (int) $data['product'],
				self::ATTR_META_VENDOR      => (int) $data['vendor'],
				self::ATTR_META_KIND        => (string) $data['kind'],
				self::ATTR_META_PARTY       => (int) $data['party'],
				self::ATTR_META_AGREEMENT   => (int) $data['agreement'],
				self::ATTR_META_ASSIGNMENT  => (int) $data['assignment'],
				self::ATTR_META_SPONSOR_REP => (int) $data['sponsorRep'],
				self::ATTR_META_SPONSOR_TYPE => (string) $data['sponsorType'],
				self::ATTR_META_STATUS      => (string) $data['status'],
				self::ATTR_META_FINGERPRINT => (string) $data['fingerprint'],
				self::ATTR_META_HISTORY     => $data['history'],
			],
		] );

		if ( is_wp_error( $id ) || ! is_int( $id ) || $id < 1 ) {
			return null;
		}

		return $id;
	}

	/**
	 * @param int $id
	 * @return array<string, mixed>|null
	 */
	public function readAttribution( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || ! is_object( $post ) || ! property_exists( $post, 'post_type' )
			|| $post->post_type !== self::ATTRIBUTION_POST_TYPE ) {
			return null;
		}

		$history = get_post_meta( (int) $id, self::ATTR_META_HISTORY, true );

		return [
			'id'          => (int) $id,
			'order'       => (int) get_post_meta( (int) $id, self::ATTR_META_ORDER, true ),
			'product'     => (int) get_post_meta( (int) $id, self::ATTR_META_PRODUCT, true ),
			'vendor'      => (int) get_post_meta( (int) $id, self::ATTR_META_VENDOR, true ),
			'kind'        => (string) get_post_meta( (int) $id, self::ATTR_META_KIND, true ),
			'party'       => (int) get_post_meta( (int) $id, self::ATTR_META_PARTY, true ),
			'agreement'   => (int) get_post_meta( (int) $id, self::ATTR_META_AGREEMENT, true ),
			'assignment'  => (int) get_post_meta( (int) $id, self::ATTR_META_ASSIGNMENT, true ),
			'sponsorRep'  => (int) get_post_meta( (int) $id, self::ATTR_META_SPONSOR_REP, true ),
			'sponsorType' => (string) get_post_meta( (int) $id, self::ATTR_META_SPONSOR_TYPE, true ),
			'status'      => (string) get_post_meta( (int) $id, self::ATTR_META_STATUS, true ),
			'fingerprint' => (string) get_post_meta( (int) $id, self::ATTR_META_FINGERPRINT, true ),
			'createdAt'   => (int) strtotime( is_object( $post ) && property_exists( $post, 'post_date' ) ? $post->post_date : '1970-01-01 00:00:00 UTC' ),
			'history'     => is_array( $history ) ? $history : [],
		];
	}

	/**
	 * @param int   $id
	 * @param array $metaKeyValues
	 * @return bool
	 */
	public function updateAttributionMeta( $id, array $metaKeyValues ) {
		$ok = true;
		foreach ( $metaKeyValues as $key => $value ) {
			if ( ! update_post_meta( (int) $id, (string) $key, $value ) && get_post_meta( (int) $id, (string) $key, true ) !== $value ) {
				$ok = false;
			}
		}

		return $ok;
	}

	/**
	 * Meta-filter scan of attribution ids (deterministic ascending order).
	 *
	 * @param array<string, mixed> $filters Subset of: order, product,
	 *        vendor, kind, party, status, fingerprint.
	 * @return int[]
	 */
	public function listAttributionIds( array $filters ) {
		return $this->filterPostIds( self::ATTRIBUTION_POST_TYPE, $filters, [
			'order'       => self::ATTR_META_ORDER,
			'product'     => self::ATTR_META_PRODUCT,
			'vendor'      => self::ATTR_META_VENDOR,
			'kind'        => self::ATTR_META_KIND,
			'party'       => self::ATTR_META_PARTY,
			'status'      => self::ATTR_META_STATUS,
			'fingerprint' => self::ATTR_META_FINGERPRINT,
		] );
	}

	/* ------------------------------------------------------------------ *
	 * Commission obligation records (hidden CPT sma_commission_type).     *
	 * ------------------------------------------------------------------ */

	/**
	 * @param array<string, mixed> $data order, product, attribution, party,
	 *      level, agreement, mode, type, amount, payer, payerVendor,
	 *      payerRep, funding, pool, status, basis, history.
	 * @return int|null
	 */
	public function insertCommission( array $data ) {
		$id = wp_insert_post( [
			'post_type'   => self::COMMISSION_POST_TYPE,
			'post_status' => 'publish',
			'post_author' => (int) $data['party'],
			'meta_input'  => [
				self::COMM_META_ORDER       => (int) $data['order'],
				self::COMM_META_PRODUCT     => (int) $data['product'],
				self::COMM_META_ATTRIBUTION => (int) $data['attribution'],
				self::COMM_META_PARTY       => (int) $data['party'],
				self::COMM_META_LEVEL       => (int) $data['level'],
				self::COMM_META_AGREEMENT   => (int) $data['agreement'],
				self::COMM_META_MODE        => (string) $data['mode'],
				self::COMM_META_TYPE        => (string) $data['type'],
				self::COMM_META_AMOUNT      => (float) $data['amount'],
				self::COMM_META_PAYER       => (string) $data['payer'],
				self::COMM_META_PAYER_VENDOR => (int) $data['payerVendor'],
				self::COMM_META_PAYER_REP   => (int) $data['payerRep'],
				self::COMM_META_FUNDING     => (string) $data['funding'],
				self::COMM_META_POOL        => (float) $data['pool'],
				self::COMM_META_STATUS      => (string) $data['status'],
				self::COMM_META_BASIS       => $data['basis'],
				self::COMM_META_HISTORY     => $data['history'],
			],
		] );

		if ( is_wp_error( $id ) || ! is_int( $id ) || $id < 1 ) {
			return null;
		}

		return $id;
	}

	/**
	 * @param int $id
	 * @return array<string, mixed>|null
	 */
	public function readCommission( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || ! is_object( $post ) || ! property_exists( $post, 'post_type' )
			|| $post->post_type !== self::COMMISSION_POST_TYPE ) {
			return null;
		}

		$history = get_post_meta( (int) $id, self::COMM_META_HISTORY, true );

		return [
			'id'          => (int) $id,
			'order'       => (int) get_post_meta( (int) $id, self::COMM_META_ORDER, true ),
			'product'     => (int) get_post_meta( (int) $id, self::COMM_META_PRODUCT, true ),
			'attribution' => (int) get_post_meta( (int) $id, self::COMM_META_ATTRIBUTION, true ),
			'party'       => (int) get_post_meta( (int) $id, self::COMM_META_PARTY, true ),
			'level'       => (int) get_post_meta( (int) $id, self::COMM_META_LEVEL, true ),
			'agreement'   => (int) get_post_meta( (int) $id, self::COMM_META_AGREEMENT, true ),
			'mode'        => (string) get_post_meta( (int) $id, self::COMM_META_MODE, true ),
			'type'        => (string) get_post_meta( (int) $id, self::COMM_META_TYPE, true ),
			'amount'      => (float) get_post_meta( (int) $id, self::COMM_META_AMOUNT, true ),
			'payer'       => (string) get_post_meta( (int) $id, self::COMM_META_PAYER, true ),
			'payerVendor' => (int) get_post_meta( (int) $id, self::COMM_META_PAYER_VENDOR, true ),
			'payerRep'    => (int) get_post_meta( (int) $id, self::COMM_META_PAYER_REP, true ),
			'funding'     => (string) get_post_meta( (int) $id, self::COMM_META_FUNDING, true ),
			'pool'        => (float) get_post_meta( (int) $id, self::COMM_META_POOL, true ),
			'status'      => (string) get_post_meta( (int) $id, self::COMM_META_STATUS, true ),
			'basis'       => is_array( get_post_meta( (int) $id, self::COMM_META_BASIS, true ) ) ? get_post_meta( (int) $id, self::COMM_META_BASIS, true ) : [],
			'financialSeq' => (int) get_post_meta( (int) $id, self::COMM_META_FIN_SEQ, true ),
			'createdAt'   => (int) strtotime( is_object( $post ) && property_exists( $post, 'post_date' ) ? $post->post_date : '1970-01-01 00:00:00 UTC' ),
			'history'     => is_array( $history ) ? $history : [],
		];
	}

	/**
	 * @param int   $id
	 * @param array $metaKeyValues
	 * @return bool
	 */
	public function updateCommissionMeta( $id, array $metaKeyValues ) {
		$ok = true;
		foreach ( $metaKeyValues as $key => $value ) {
			if ( ! update_post_meta( (int) $id, (string) $key, $value ) && get_post_meta( (int) $id, (string) $key, true ) !== $value ) {
				$ok = false;
			}
		}

		return $ok;
	}

	/**
	 * Meta-filter scan of commission obligation ids (deterministic
	 * ascending order).
	 *
	 * @param array<string, mixed> $filters Subset of: order, product,
	 *        attribution, party, level, agreement, status, funding, mode.
	 * @return int[]
	 */
	public function listCommissionIds( array $filters ) {
		return $this->filterPostIds( self::COMMISSION_POST_TYPE, $filters, [
			'order'       => self::COMM_META_ORDER,
			'product'     => self::COMM_META_PRODUCT,
			'attribution' => self::COMM_META_ATTRIBUTION,
			'party'       => self::COMM_META_PARTY,
			'level'       => self::COMM_META_LEVEL,
			'agreement'   => self::COMM_META_AGREEMENT,
			'status'      => self::COMM_META_STATUS,
			'funding'     => self::COMM_META_FUNDING,
			'mode'        => self::COMM_META_MODE,
		] );
	}

	/* ------------------------------------------------------------------ *
	 * P7.2 financial adjustment records (hidden CPT sma_adjustment_type). *
	 * ------------------------------------------------------------------ */

	/**
	 * @param array<string, mixed> $data beneficiaryType, beneficiary,
	 *      direction, amount (exact decimal string), currency, reason,
	 *      sourceKind, sourceRef, actor, financialSeq, idempotencyKey,
	 *      createdAt, history.
	 * @return int|null
	 */
	public function insertAdjustment( array $data ) {
		$id = wp_insert_post( [
			'post_type'   => self::ADJUSTMENT_POST_TYPE,
			'post_status' => 'publish',
			'post_author' => (int) $data['actor'],
			'meta_input'  => [
				self::ADJ_META_BENEFICIARY_TYPE => (string) $data['beneficiaryType'],
				self::ADJ_META_BENEFICIARY      => (int) $data['beneficiary'],
				self::ADJ_META_DIRECTION        => (string) $data['direction'],
				self::ADJ_META_AMOUNT           => (string) $data['amount'],
				self::ADJ_META_CURRENCY         => (string) $data['currency'],
				self::ADJ_META_REASON           => (string) $data['reason'],
				self::ADJ_META_SOURCE_KIND      => (string) $data['sourceKind'],
				self::ADJ_META_SOURCE_REF       => (string) $data['sourceRef'],
				self::ADJ_META_ACTOR            => (int) $data['actor'],
				self::ADJ_META_FIN_SEQ          => (int) $data['financialSeq'],
				self::ADJ_META_KEY              => (string) $data['idempotencyKey'],
				self::ADJ_META_CREATED_AT       => (int) $data['createdAt'],
				self::ADJ_META_HISTORY          => $data['history'],
			],
		] );

		if ( is_wp_error( $id ) || ! is_int( $id ) || $id < 1 ) {
			return null;
		}

		return $id;
	}

	/**
	 * @param int $id
	 * @return array<string, mixed>|null
	 */
	public function readAdjustment( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || ! is_object( $post ) || ! property_exists( $post, 'post_type' )
			|| $post->post_type !== self::ADJUSTMENT_POST_TYPE ) {
			return null;
		}

		$history = get_post_meta( (int) $id, self::ADJ_META_HISTORY, true );

		return [
			'id'            => (int) $id,
			'beneficiaryType' => (string) get_post_meta( (int) $id, self::ADJ_META_BENEFICIARY_TYPE, true ),
			'beneficiary'   => (int) get_post_meta( (int) $id, self::ADJ_META_BENEFICIARY, true ),
			'direction'     => (string) get_post_meta( (int) $id, self::ADJ_META_DIRECTION, true ),
			'amount'        => (string) get_post_meta( (int) $id, self::ADJ_META_AMOUNT, true ),
			'currency'      => (string) get_post_meta( (int) $id, self::ADJ_META_CURRENCY, true ),
			'reason'        => (string) get_post_meta( (int) $id, self::ADJ_META_REASON, true ),
			'sourceKind'    => (string) get_post_meta( (int) $id, self::ADJ_META_SOURCE_KIND, true ),
			'sourceRef'     => (string) get_post_meta( (int) $id, self::ADJ_META_SOURCE_REF, true ),
			'actor'         => (int) get_post_meta( (int) $id, self::ADJ_META_ACTOR, true ),
			'financialSeq'  => (int) get_post_meta( (int) $id, self::ADJ_META_FIN_SEQ, true ),
			'idempotencyKey' => (string) get_post_meta( (int) $id, self::ADJ_META_KEY, true ),
			'createdAt'     => (int) get_post_meta( (int) $id, self::ADJ_META_CREATED_AT, true ),
			'history'       => is_array( $history ) ? $history : [],
		];
	}

	/**
	 * P7.2 — the append-only refund-allocation list of ONE commission
	 * obligation (traceability for refund processing outcomes; read as
	 * a SEPARATE method on purpose: the readCommission() returned array
	 * shape is a preserved P6/P7.1 contract and is not extended).
	 *
	 * @param int $id
	 * @return array<int, array<string, mixed>> Empty list when unset.
	 */
	public function readCommissionRefundAlloc( $id ) {
		$list = get_post_meta( (int) $id, self::COMM_META_REFUND_ALLOC, true );

		return is_array( $list ) ? $list : [];
	}

	/**
	 * Meta-filter scan of adjustment record ids (deterministic ascending
	 * order).
	 *
	 * @param array<string, mixed> $filters Subset of: beneficiaryType,
	 *        beneficiary, actor, currency, sourceKind, sourceRef,
	 *        idempotencyKey.
	 * @return int[]
	 */
	public function listAdjustmentIds( array $filters ) {
		return $this->filterPostIds( self::ADJUSTMENT_POST_TYPE, $filters, [
			'beneficiaryType' => self::ADJ_META_BENEFICIARY_TYPE,
			'beneficiary'     => self::ADJ_META_BENEFICIARY,
			'actor'           => self::ADJ_META_ACTOR,
			'currency'        => self::ADJ_META_CURRENCY,
			'sourceKind'      => self::ADJ_META_SOURCE_KIND,
			'sourceRef'       => self::ADJ_META_SOURCE_REF,
			'idempotencyKey'  => self::ADJ_META_KEY,
		] );
	}

	/**
	 * Shared deterministic meta-filter scan (the P5 listAgreementIds /
	 * listAssignmentIds shape, generalized for the Phase 6 record types).
	 *
	 * @param string               $postType
	 * @param array<string, mixed> $filters
	 * @param array<string, string> $metaMap filter key => meta key
	 * @return int[]
	 */
	private function filterPostIds( $postType, array $filters, array $metaMap ) {
		$query = [ 'relation' => 'AND' ];
		foreach ( $metaMap as $filterKey => $metaKey ) {
			if ( isset( $filters[ $filterKey ] ) && $filters[ $filterKey ] !== null ) {
				$query[] = [ 'key' => $metaKey, 'value' => $filters[ $filterKey ] ];
			}
		}

		$args = [
			'post_type'      => $postType,
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'posts_per_page' => -1,
		];
		if ( count( $query ) > 1 ) {
			$args['meta_query'] = $query;
		}

		$ids = get_posts( $args );

		return is_array( $ids ) ? array_map( 'intval', $ids ) : [];
	}

	/* ------------------------------------------------------------------ *
	 * P7.3 settlement records (hidden CPTs sma_batch_type,                *
	 * sma_alloc_type) + the obligation settlement list.                   *
	 * ------------------------------------------------------------------ */

	/**
	 * @param array<string, mixed> $data status, beneficiaryType,
	 *      beneficiary, currency, periodFrom, periodTo, totals,
	 *      idempotencyKey, actor, createdAt, history.
	 * @return int|null
	 */
	public function insertBatch( array $data ) {
		$id = wp_insert_post( [
			'post_type'   => self::BATCH_POST_TYPE,
			'post_status' => 'publish',
			'post_author' => (int) $data['actor'],
			'meta_input'  => [
				self::BATCH_META_STATUS          => (string) $data['status'],
				self::BATCH_META_BENEFICIARY_TYPE => (string) $data['beneficiaryType'],
				self::BATCH_META_BENEFICIARY     => (int) $data['beneficiary'],
				self::BATCH_META_CURRENCY        => (string) $data['currency'],
				self::BATCH_META_PERIOD_FROM     => (int) $data['periodFrom'],
				self::BATCH_META_PERIOD_TO       => (int) $data['periodTo'],
				self::BATCH_META_TOTALS          => $data['totals'],
				self::BATCH_META_KEY             => (string) $data['idempotencyKey'],
				self::BATCH_META_CREATED_AT      => (int) $data['createdAt'],
				self::BATCH_META_MEMBERS         => isset( $data['members'] ) && is_array( $data['members'] ) ? array_map( 'intval', $data['members'] ) : [],
				self::BATCH_META_HISTORY         => $data['history'],
			],
		] );

		if ( is_wp_error( $id ) || ! is_int( $id ) || $id < 1 ) {
			return null;
		}

		return $id;
	}

	/**
	 * @param int $id
	 * @return array<string, mixed>|null
	 */
	public function readBatch( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || ! is_object( $post ) || ! property_exists( $post, 'post_type' )
			|| $post->post_type !== self::BATCH_POST_TYPE ) {
			return null;
		}

		$history = get_post_meta( (int) $id, self::BATCH_META_HISTORY, true );
		$totals  = get_post_meta( (int) $id, self::BATCH_META_TOTALS, true );
		$members = get_post_meta( (int) $id, self::BATCH_META_MEMBERS, true );
		$approval = get_post_meta( (int) $id, self::BATCH_META_APPROVAL, true );
		$rejection = get_post_meta( (int) $id, self::BATCH_META_REJECTION, true );

		return [
			'id'             => (int) $id,
			'status'         => (string) get_post_meta( (int) $id, self::BATCH_META_STATUS, true ),
			'beneficiaryType' => (string) get_post_meta( (int) $id, self::BATCH_META_BENEFICIARY_TYPE, true ),
			'beneficiary'    => (int) get_post_meta( (int) $id, self::BATCH_META_BENEFICIARY, true ),
			'currency'       => (string) get_post_meta( (int) $id, self::BATCH_META_CURRENCY, true ),
			'periodFrom'     => (int) get_post_meta( (int) $id, self::BATCH_META_PERIOD_FROM, true ),
			'periodTo'       => (int) get_post_meta( (int) $id, self::BATCH_META_PERIOD_TO, true ),
			'totals'         => is_array( $totals ) ? $totals : [],
			'members'        => is_array( $members ) ? array_map( 'intval', $members ) : [],
			'idempotencyKey' => (string) get_post_meta( (int) $id, self::BATCH_META_KEY, true ),
			'actor'          => (int) ( is_object( $post ) && property_exists( $post, 'post_author' ) ? $post->post_author : 0 ),
			'createdAt'      => (int) get_post_meta( (int) $id, self::BATCH_META_CREATED_AT, true ),
			'history'        => is_array( $history ) ? $history : [],
			'approval'       => is_array( $approval ) ? $approval : [],
			'rejection'      => is_array( $rejection ) ? $rejection : [],
		];
	}

	/**
	 * @param int   $id
	 * @param array $metaKeyValues
	 * @return bool
	 */
	public function updateBatchMeta( $id, array $metaKeyValues ) {
		$ok = true;
		foreach ( $metaKeyValues as $key => $value ) {
			if ( ! update_post_meta( (int) $id, (string) $key, $value ) && get_post_meta( (int) $id, (string) $key, true ) !== $value ) {
				$ok = false;
			}
		}

		return $ok;
	}

	/**
	 * Meta-filter scan of settlement batch ids (deterministic ascending
	 * order).
	 *
	 * @param array<string, mixed> $filters Subset of: status,
	 *        beneficiaryType, beneficiary, currency, idempotencyKey.
	 * @return int[]
	 */
	public function listBatchIds( array $filters ) {
		return $this->filterPostIds( self::BATCH_POST_TYPE, $filters, [
			'status'         => self::BATCH_META_STATUS,
			'beneficiaryType' => self::BATCH_META_BENEFICIARY_TYPE,
			'beneficiary'    => self::BATCH_META_BENEFICIARY,
			'currency'       => self::BATCH_META_CURRENCY,
			'idempotencyKey' => self::BATCH_META_KEY,
		] );
	}

	/**
	 * @param array<string, mixed> $data batch, obligation, order, party,
	 *      beneficiaryType, beneficiary, amount (exact decimal string),
	 *      currency, state, idempotencyKey, createdAt.
	 * @return int|null
	 */
	public function insertAllocation( array $data ) {
		$id = wp_insert_post( [
			'post_type'   => self::ALLOC_POST_TYPE,
			'post_status' => 'publish',
			'post_author' => (int) $data['beneficiary'],
			'meta_input'  => [
				self::ALLOC_META_BATCH          => (int) $data['batch'],
				self::ALLOC_META_OBLIGATION     => (int) $data['obligation'],
				self::ALLOC_META_ORDER          => (int) $data['order'],
				self::ALLOC_META_PARTY          => (int) $data['party'],
				self::ALLOC_META_BENEFICIARY_TYPE => (string) $data['beneficiaryType'],
				self::ALLOC_META_BENEFICIARY    => (int) $data['beneficiary'],
				self::ALLOC_META_AMOUNT         => (string) $data['amount'],
				self::ALLOC_META_CURRENCY       => (string) $data['currency'],
				self::ALLOC_META_STATE          => (string) $data['state'],
				self::ALLOC_META_KEY            => (string) $data['idempotencyKey'],
				self::ALLOC_META_CREATED_AT     => (int) $data['createdAt'],
			],
		] );

		if ( is_wp_error( $id ) || ! is_int( $id ) || $id < 1 ) {
			return null;
		}

		return $id;
	}

	/**
	 * @param int $id
	 * @return array<string, mixed>|null
	 */
	public function readAllocation( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || ! is_object( $post ) || ! property_exists( $post, 'post_type' )
			|| $post->post_type !== self::ALLOC_POST_TYPE ) {
			return null;
		}

		return [
			'id'             => (int) $id,
			'batch'          => (int) get_post_meta( (int) $id, self::ALLOC_META_BATCH, true ),
			'obligation'     => (int) get_post_meta( (int) $id, self::ALLOC_META_OBLIGATION, true ),
			'order'          => (int) get_post_meta( (int) $id, self::ALLOC_META_ORDER, true ),
			'party'          => (int) get_post_meta( (int) $id, self::ALLOC_META_PARTY, true ),
			'beneficiaryType' => (string) get_post_meta( (int) $id, self::ALLOC_META_BENEFICIARY_TYPE, true ),
			'beneficiary'    => (int) get_post_meta( (int) $id, self::ALLOC_META_BENEFICIARY, true ),
			'amount'         => (string) get_post_meta( (int) $id, self::ALLOC_META_AMOUNT, true ),
			'currency'       => (string) get_post_meta( (int) $id, self::ALLOC_META_CURRENCY, true ),
			'state'          => (string) get_post_meta( (int) $id, self::ALLOC_META_STATE, true ),
			'idempotencyKey' => (string) get_post_meta( (int) $id, self::ALLOC_META_KEY, true ),
			'createdAt'      => (int) get_post_meta( (int) $id, self::ALLOC_META_CREATED_AT, true ),
		];
	}

	/**
	 * @param int   $id
	 * @param array $metaKeyValues
	 * @return bool
	 */
	public function updateAllocationMeta( $id, array $metaKeyValues ) {
		$ok = true;
		foreach ( $metaKeyValues as $key => $value ) {
			if ( ! update_post_meta( (int) $id, (string) $key, $value ) && get_post_meta( (int) $id, (string) $key, true ) !== $value ) {
				$ok = false;
			}
		}

		return $ok;
	}

	/**
	 * Meta-filter scan of settlement allocation ids (deterministic
	 * ascending order).
	 *
	 * @param array<string, mixed> $filters Subset of: batch,
	 *        obligation, party, beneficiaryType, beneficiary, state,
	 *        idempotencyKey.
	 * @return int[]
	 */
	public function listAllocationIds( array $filters ) {
		return $this->filterPostIds( self::ALLOC_POST_TYPE, $filters, [
			'batch'          => self::ALLOC_META_BATCH,
			'obligation'     => self::ALLOC_META_OBLIGATION,
			'party'          => self::ALLOC_META_PARTY,
			'beneficiaryType' => self::ALLOC_META_BENEFICIARY_TYPE,
			'beneficiary'    => self::ALLOC_META_BENEFICIARY,
			'state'          => self::ALLOC_META_STATE,
			'idempotencyKey' => self::ALLOC_META_KEY,
		] );
	}

	/**
	 * P7.3 — the append-only settlement list of ONE commission
	 * obligation (membership entries + hold/release markers; never a
	 * status rewrite).
	 *
	 * @param int $id
	 * @return array<int, array<string, mixed>> Empty list when unset.
	 */
	public function readCommissionSettlement( $id ) {
		$list = get_post_meta( (int) $id, self::COMM_META_SETTLEMENT, true );

		return is_array( $list ) ? $list : [];
	}

	/**
	 * Replace the stored settlement list (the SERVICE owns the
	 * append-only discipline; this is the persistence primitive the
	 * refund-alloc list already uses).
	 *
	 * @param int   $id
	 * @param array $list
	 * @return bool
	 */
	public function writeCommissionSettlement( $id, array $list ) {
		return update_post_meta( (int) $id, self::COMM_META_SETTLEMENT, $list )
			|| get_post_meta( (int) $id, self::COMM_META_SETTLEMENT, true ) === $list;
	}

	/* ------------------------------------------------------------------ *
	 * P7.4 settlement payment records (hidden CPT sma_payment_type).      *
	 * ------------------------------------------------------------------ */

	/**
	 * @param array<string, mixed> $data batch, state, amount (exact
	 *      decimal string), currency, beneficiaryType, beneficiary,
	 *      idempotencyKey, provider, providerRef, evidence (redacted),
	 *      attempts, history, callbacks, approval, createdAt.
	 * @return int|null
	 */
	public function insertPayment( array $data ) {
		$id = wp_insert_post( [
			'post_type'   => self::PAYMENT_POST_TYPE,
			'post_status' => 'publish',
			'post_author' => (int) $data['beneficiary'],
			'meta_input'  => [
				self::PAY_META_BATCH            => (int) $data['batch'],
				self::PAY_META_STATE            => (string) $data['state'],
				self::PAY_META_AMOUNT           => (string) $data['amount'],
				self::PAY_META_CURRENCY         => (string) $data['currency'],
				self::PAY_META_BENEFICIARY_TYPE => (string) $data['beneficiaryType'],
				self::PAY_META_BENEFICIARY      => (int) $data['beneficiary'],
				self::PAY_META_KEY              => (string) $data['idempotencyKey'],
				self::PAY_META_PROVIDER         => isset( $data['provider'] ) ? (string) $data['provider'] : '',
				self::PAY_META_PROVIDER_REF     => isset( $data['providerRef'] ) ? (string) $data['providerRef'] : '',
				self::PAY_META_EVIDENCE         => isset( $data['evidence'] ) && is_array( $data['evidence'] ) ? $data['evidence'] : [],
				self::PAY_META_ATTEMPTS         => (int) ( isset( $data['attempts'] ) ? $data['attempts'] : 0 ),
				self::PAY_META_HISTORY          => isset( $data['history'] ) && is_array( $data['history'] ) ? $data['history'] : [],
				self::PAY_META_CALLBACKS        => isset( $data['callbacks'] ) && is_array( $data['callbacks'] ) ? $data['callbacks'] : [],
				self::PAY_META_APPROVAL         => isset( $data['approval'] ) && is_array( $data['approval'] ) ? $data['approval'] : [],
				self::PAY_META_CREATED_AT       => (int) $data['createdAt'],
				self::PAY_META_UPDATED_AT       => (int) $data['createdAt'],
			],
		] );

		if ( is_wp_error( $id ) || ! is_int( $id ) || $id < 1 ) {
			return null;
		}

		return $id;
	}

	/**
	 * @param int $id
	 * @return array<string, mixed>|null
	 */
	public function readPayment( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || ! is_object( $post ) || ! property_exists( $post, 'post_type' )
			|| $post->post_type !== self::PAYMENT_POST_TYPE ) {
			return null;
		}

		$pid = (int) $id;

		return [
			'id'             => $pid,
			'batch'          => (int) get_post_meta( $pid, self::PAY_META_BATCH, true ),
			'state'          => (string) get_post_meta( $pid, self::PAY_META_STATE, true ),
			'amount'         => (string) get_post_meta( $pid, self::PAY_META_AMOUNT, true ),
			'currency'       => (string) get_post_meta( $pid, self::PAY_META_CURRENCY, true ),
			'beneficiaryType' => (string) get_post_meta( $pid, self::PAY_META_BENEFICIARY_TYPE, true ),
			'beneficiary'    => (int) get_post_meta( $pid, self::PAY_META_BENEFICIARY, true ),
			'idempotencyKey' => (string) get_post_meta( $pid, self::PAY_META_KEY, true ),
			'provider'       => (string) get_post_meta( $pid, self::PAY_META_PROVIDER, true ),
			'providerRef'    => (string) get_post_meta( $pid, self::PAY_META_PROVIDER_REF, true ),
			'evidence'       => (array) get_post_meta( $pid, self::PAY_META_EVIDENCE, true ),
			'attempts'       => (int) get_post_meta( $pid, self::PAY_META_ATTEMPTS, true ),
			'history'        => (array) get_post_meta( $pid, self::PAY_META_HISTORY, true ),
			'callbacks'      => (array) get_post_meta( $pid, self::PAY_META_CALLBACKS, true ),
			'approval'       => (array) get_post_meta( $pid, self::PAY_META_APPROVAL, true ),
			'financialSeq'   => (int) get_post_meta( $pid, self::PAY_META_FIN_SEQ, true ),
			'reconciliation' => (array) get_post_meta( $pid, self::PAY_META_RECONCILIATION, true ),
			'createdAt'      => (int) get_post_meta( $pid, self::PAY_META_CREATED_AT, true ),
			'updatedAt'      => (int) get_post_meta( $pid, self::PAY_META_UPDATED_AT, true ),
		];
	}

	/**
	 * @param int   $id
	 * @param array $metaKeyValues
	 * @return bool
	 */
	public function updatePaymentMeta( $id, array $metaKeyValues ) {
		$ok = true;
		foreach ( $metaKeyValues as $key => $value ) {
			if ( ! update_post_meta( (int) $id, (string) $key, $value ) && get_post_meta( (int) $id, (string) $key, true ) !== $value ) {
				$ok = false;
			}
		}
		if ( $ok ) {
			update_post_meta( (int) $id, self::PAY_META_UPDATED_AT, $this->currentTime() );
		}

		return $ok;
	}

	/**
	 * @param string $idempotencyKey
	 * @return array<string, mixed>|null
	 */
	public function readPaymentByKey( $idempotencyKey ) {
		$ids = $this->listPaymentIds( [ 'idempotencyKey' => (string) $idempotencyKey ] );
		if ( count( $ids ) === 0 ) {
			return null;
		}

		return $this->readPayment( (int) $ids[0] );
	}

	/**
	 * Meta-filter scan of settlement payment ids (deterministic
	 * ascending order).
	 *
	 * @param array<string, mixed> $filters Subset of: state, batch,
	 *        beneficiaryType, beneficiary, idempotencyKey, providerRef.
	 * @return int[]
	 */
	public function listPaymentIds( array $filters ) {
		return $this->filterPostIds( self::PAYMENT_POST_TYPE, $filters, [			'state'          => self::PAY_META_STATE,
			'batch'          => self::PAY_META_BATCH,
			'beneficiaryType' => self::PAY_META_BENEFICIARY_TYPE,
			'beneficiary'    => self::PAY_META_BENEFICIARY,
			'idempotencyKey' => self::PAY_META_KEY,
			'providerRef'    => self::PAY_META_PROVIDER_REF,
		] );
	}

	/* ------------------------------------------------------------------ *
	 * Clock                                                               *
	 * ------------------------------------------------------------------ */

	/**
	 * @return int
	 */
	public function currentTime() {
		return (int) time();
	}
}
