<?php
/**
 * Framework-free runner for the B3 meta-box / save-hook security suite
 * (Phase 1).
 *
 * Mirrors the project's single-CLI-file test convention: no database, no
 * WordPress, no network. The REAL production meta-box renderers and
 * save_post hooks (RepresentativeProducts + RepresentativeWithdraw) are
 * loaded through the minimal global simulation in
 * tests/unit/support/metabox-case-stubs.php; output is captured with an
 * output buffer and meta writes are read from the simulated store.
 *
 * Coverage:
 *  - every product meta-box value is attribute-escaped (stored XSS through
 *    represetative_* meta can no longer fire in the admin)
 *  - every withdraw meta-box value is attribute-escaped (XSS through
 *    representative_withdraw_* meta, incl. financial fields)
 *  - the feeds box is notice-safe for its array-shaped stored value
 *  - both save hooks store SANITIZED values (tags/attribute-breakers
 *    stripped) from the REAL nested $_POST shape the meta boxes post
 *  - the parent-age branch stores the dashboard-posted 'parent-age' key
 *    (pre-existing dash/underscore typo repaired with the B3 change)
 *
 * Usage:
 *   php tests/unit/run-representative-metabox-security.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_MB_EXIT_ENV );
}

$here = __DIR__;

if ( ! is_file( $here . '/support/metabox-case-stubs.php' ) ) {
	fwrite( STDERR, "missing tests/unit/support/metabox-case-stubs.php\n" );
	exit( SMA_MB_EXIT_ENV );
}

require_once $here . '/support/metabox-case-stubs.php';
require_once $here . '/../bootstrap-wp-stubs.php';

$pluginRoot = dirname( $here, 2 );
require_once $pluginRoot . '/src/RepresentativeProducts.php';
require_once $pluginRoot . '/src/RepresentativeWithdraw.php';

/* ------------------------------------------------------------------ Tests */

/**
 * B3 meta-box / save-hook security tests.
 */
final class RepresentativeMetaBoxSecurityUnitTests {

	/**
	 * Reset the simulated stores.
	 *
	 * @return void
	 */
	private function reset() {
		$GLOBALS['sma_test_mb_meta'] = [];
		$GLOBALS['sma_test_mb_log']  = [];
	}

	/**
	 * Strict assertion.
	 *
	 * @param mixed  $cond    Condition.
	 * @param string $message Message.
	 * @return void
	 */
	private static function assert( $cond, $message ) {
		if ( ! $cond ) {
			throw new \RuntimeException( $message );
		}
	}

	/**
	 * Render one meta box in-process with notices promoted to exceptions.
	 *
	 * @param object $post    Post-like object.
	 * @param string $handler Handler method name.
	 * @param object $instance Production instance.
	 * @return string
	 */
	private function render( $instance, $handler, $post ) {
		self::assert( method_exists( $instance, $handler ), "missing handler $handler" );
		set_error_handler( function ( $severity, $errstr ) {
			throw new \ErrorException( $errstr, 0, $severity );
		}, E_ALL );
		ob_start();
		try {
			$instance->{$handler}( $post );
			$out = (string) ob_get_clean();
		} catch ( \Throwable $e ) {
			ob_end_clean();
			throw $e;
		} finally {
			restore_error_handler();
		}
		return $out;
	}

	/**
	 * Seed meta then render, per box.
	 *
	 * @param object $instance  Production instance.
	 * @param string $handler   Handler method name.
	 * @param mixed  $metaValue Meta value to seed.
	 * @return string Rendered output.
	 */
	private function renderWithMeta( $instance, $handler, $metaValue ) {
		$this->reset();
		$post_id       = 7;
		$GLOBALS['sma_test_mb_meta'][ (string) $post_id ] = [ 'sim_box' => $metaValue ];
		$prod_key      = 'sim_box';
		// Seed directly via update path for exactness.
		update_post_meta( $post_id, 'sim_box', $metaValue );
		unset( $GLOBALS['sma_test_mb_log'] );
		$GLOBALS['sma_test_mb_log'] = [];
		return $this->renderMetaBox( $instance, $handler, $post_id, $prod_key );
	}

	/**
	 * The production boxes read META KEYS, so seeding must happen via the
	 * per-class keys. This helper seeds then renders.
	 *
	 * @param object $instance  Instance.
	 * @param string $handler   Handler.
	 * @param string $meta_key  Production meta key read by the box.
	 * @param mixed  $metaValue Value.
	 * @return string
	 */
	private function renderBoxForKey( $instance, $handler, $meta_key, $metaValue ) {
		$this->reset();
		$post_id = 7;
		$GLOBALS['sma_test_mb_meta'][ (string) $post_id ] = [ $meta_key => $metaValue ];
		return $this->render( $instance, $handler, (object) [ 'ID' => $post_id ] );
	}

	/* ------------------------------------------------------- evil values -- */

	/**
	 * A representative payload exercising script/attribute/url XSS vectors.
	 *
	 * @param string $suffix Case suffix.
	 * @return string
	 */
	private function evil( $suffix = '' ) {
		return '<script>alert("xss")</script>' . $suffix . '"><img src=x onerror=alert(1)>';
	}

	/* --------------------------------------------------- product boxes ---- */

	/**
	 * Every product meta box escapes its stored value (no raw markup).
	 */
	public function testProductMetaBoxesEscapeStoredValues() {
		$instance = new \SMA\RepresentativeProducts();
		$boxes    = [
			'represetative_breed_box_html'           => 'represetative_breed',
			'represetative_name_box_html'            => 'represetative_name',
			'represetative_description_box_html'     => 'represetative_description',
			'represetative_initial_weight_box_html'  => 'represetative_initial_weight',
			'represetative_initial_count_box_html'   => 'represetative_initial_count',
			'represetative_total_feed_weight_box_html' => 'represetative_total_feed_weight',
			'represetative_total_weight_box_html'    => 'represetative_total_weight',
			'represetative_casualties_count_box_html' => 'represetative_casualties_count',
			'represetative_casualties_weight_box_html' => 'represetative_casualties_weight',
			'represetative_last_age_box_html'        => 'represetative_last_age',
			'represetative_parent_age_box_html'      => 'represetative_parent_age',
			'represetative_parent_name_box_html'     => 'represetative_parent_name',
			'represetative_start_date_box_html'      => 'represetative_start_date',
			'represetative_kill_age_box_html'        => 'represetative_kill_age',
			'represetative_status_box_html'          => 'represetative_status',
		];
		$evil = $this->evil();
		foreach ( $boxes as $handler => $meta_key ) {
			$out = $this->renderBoxForKey( $instance, $handler, $meta_key, $evil );
			self::assert(
				false === strpos( $out, '<script' ) && false === strpos( $out, '<img' ),
				"$handler emitted RAW markup for stored meta (stored XSS possible): $out"
			);
			self::assert(
				false !== strpos( $out, '&lt;script&gt;' ) && false !== strpos( $out, '&lt;img' ),
				"$handler must attribute-escape the value: $out"
			);
		}
	}

	/**
	 * The feeds box is notice-safe for its array-shaped stored value.
	 */
	public function testProductFeedsBoxArrayValueNoticeSafe() {
		$instance = new \SMA\RepresentativeProducts();
		$out = $this->renderBoxForKey( $instance, 'represetative_feeds_box_html', 'represetative_feeds', [ 'd' => '2026-01-01', 'w' => '3' ] );
		self::assert( false === strpos( $out, 'Array' ), "feeds box must not leak 'Array': $out" );
		self::assert( '' !== $out, 'feeds box renders' );
	}

	/**
	 * The product url/quote vector cannot break OUT of the value attribute.
	 */
	public function testProductMetaBoxCannotBreakAttribute() {
		$instance = new \SMA\RepresentativeProducts();
		$evil = '"><svg onload=alert(1)>';
		$out  = $this->renderBoxForKey( $instance, 'represetative_breed_box_html', 'represetative_breed', $evil );
		// The escape sequence of the EVIL value must appear as-is.
		self::assert(
			false === strpos( $out, '"><svg' ) && false === strpos( $out, '" onload' ),
			"attribute breakout sequence leaked raw: $out"
		);
		self::assert(
			false !== strpos( $out, '&quot;' ),
			"double quote must be attribute-escaped: $out"
		);
	}

	/* --------------------------------------------------- withdraw boxes ---- */

	/**
	 * Every withdraw meta box escapes its stored value.
	 */
	public function testWithdrawMetaBoxesEscapeStoredValues() {
		$instance = new \SMA\RepresentativeWithdraw();
		$boxes    = [
			'representative_withdraw_amount_box_html'      => 'representative_withdraw_amount',
			'representative_withdraw_status_box_html'      => 'representative_withdraw_status',
			'representative_withdraw_user_box_html'        => 'representative_withdraw_user',
			'representative_withdraw_description_box_html' => 'representative_withdraw_description',
		];
		$evil = $this->evil();
		foreach ( $boxes as $handler => $meta_key ) {
			$out = $this->renderBoxForKey( $instance, $handler, $meta_key, $evil );
			self::assert(
				false === strpos( $out, '<script' ) && false === strpos( $out, '<img' ),
				"$handler emitted RAW markup for stored meta (stored XSS possible in financial screens): $out"
			);
			self::assert(
				false !== strpos( $out, '&lt;script&gt;' ),
				"$handler must attribute-escape the value: $out"
			);
		}
	}

	/* ----------------------------------------------------- save hooks ------ */

	/**
	 * The product save hook stores SANITIZED values from the REAL nested
	 * POST shape the meta boxes emit.
	 */
	public function testProductSaveHookStoresSanitizedValues() {
		$this->reset();
		$instance  = new \SMA\RepresentativeProducts();
		$evil_name = $this->evil();
		$_POST     = [
			'synergy-represetative' => [
				'breed'            => $evil_name,
				'name'             => $evil_name,
				'description'      => $evil_name,
				'initial-weight'   => '2',
				'initial-count'    => '10',
				'total-feed-weight'=> '5',
				'total-weight'     => '9',
				'casualties-count' => '1',
				'casualties-weight'=> '0.5',
				'last-age'         => '60',
				'parent-age'       => '-1',
				'parent-name'      => $evil_name,
				'start-date'       => '2026-01-01',
				'kill-age'         => '45',
				'feeds'            => '<b>sim</b>',
				'status'           => '1',
			],
		];
		$instance->save_represetative_meta_data( 501 );

		$expected_keys = [
			'represetative_breed'              => strip_tags( $evil_name ),
			'represetative_name'               => strip_tags( $evil_name ),
			'represetative_description'        => strip_tags( $evil_name ),
			'represetative_initial_weight'     => '2',
			'represetative_initial_count'      => '10',
			'represetative_total_feed_weight'  => '5',
			'represetative_total_weight'       => '9',
			'represetative_casualties_count'   => '1',
			'represetative_casualties_weight'  => '0.5',
			'represetative_last_age'           => '60',
			'represetative_parent_age'         => '-1',
			'represetative_parent_name'        => strip_tags( $evil_name ),
			'represetative_start_date'         => '2026-01-01',
			'represetative_kill_age'           => '45',
			'represetative_feeds'              => 'sim',
			'represetative_status'             => '1',
		];
		$stored = $GLOBALS['sma_test_mb_meta']['501'];
		foreach ( $expected_keys as $key => $want ) {
			self::assert( array_key_exists( $key, $stored ), "save hook did not store $key ( Gson POST shape must match the meta boxes)" );
			self::assert( $want === $stored[ $key ], "$key must be sanitized before storage (want " . var_export( $want, true ) . ', got ' . var_export( $stored[ $key ], true ) . ')' );
		}
		// No raw markup may survive.
		foreach ( $stored as $key => $value ) {
			self::assert(
				false === strpos( (string) $value, '<script' ) && false === strpos( (string) $value, '<svg' ),
				"$key stored UNSANITIZED markup: " . var_export( $value, true )
			);
		}
	}

	/**
	 * The withdraw save hook stores SANITIZED values from the REAL nested
	 * POST shape.
	 */
	public function testWithdrawSaveHookStoresSanitizedValues() {
		$this->reset();
		$instance  = new \SMA\RepresentativeWithdraw();
		$evil      = $this->evil();
		$_POST     = [
			'synergy-representative_withdraw' => [
				'amount'      => $evil,
				'status'      => $evil,
				'user'        => '5',
				'description' => $evil,
			],
		];
		$instance->save_representative_withdraw_meta_data( 502 );

		$stored = $GLOBALS['sma_test_mb_meta']['502'];
		foreach ( [ 'representative_withdraw_amount', 'representative_withdraw_status', 'representative_withdraw_description' ] as $key ) {
			self::assert( array_key_exists( $key, $stored ), "withdraw save hook did not store $key (nested POST shape must match the meta boxes)" );
			$want = strip_tags( $evil );
			self::assert( $want === $stored[ $key ], "$key must be sanitized before storage (got " . var_export( $stored[ $key ], true ) . ')' );
		}
		self::assert( array_key_exists( 'representative_withdraw_user', $stored ), 'user meta stored' );
		self::assert( '5' === $stored['representative_withdraw_user'], 'user meta untouched value' );
	}

	/**
	 * save hooks are inert when the (real-shaped) fields are absent — no
	 * warnings, no writes.
	 */
	public function testSaveHooksInertWithoutFields() {
		$this->reset();
		$instance = new \SMA\RepresentativeProducts();
		set_error_handler( function ( $severity, $errstr ) {
			throw new \ErrorException( $errstr, 0, $severity );
		}, E_ALL );
		try {
			$_POST = [ 'something-unrelated' => 'x' ];
			$instance->save_represetative_meta_data( 503 );
			$withdraw_instance = new \SMA\RepresentativeWithdraw();
			$withdraw_instance->save_representative_withdraw_meta_data( 503 );
		} finally {
			restore_error_handler();
		}
		self::assert( empty( $GLOBALS['sma_test_mb_log'] ), 'no meta writes expected: ' . json_encode( $GLOBALS['sma_test_mb_log'] ) );
	}
}
