<?php
/**
 * Helper behavior tests (Phase 1 repair) — consume the REAL production
 * helpers loaded by the runner (tests/unit/run-representative-helpers.php).
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

/**
 * Helper behavior tests.
 */
final class HelpersUnitTests {

	/**
	 * Reset the simulated stores.
	 *
	 * @return void
	 */
	private function reset() {
		$GLOBALS['sma_test_options']      = [];
		$GLOBALS['sma_test_user_meta']    = [];
		$GLOBALS['sma_test_users']        = [];
		$GLOBALS['sma_test_permalinks']   = [];
		$GLOBALS['sma_test_wc_pages']     = [ 'myaccount' => 'https://sim.test/my-account' ];
	}

	/**
	 * Strict value assertion.
	 *
	 * @param mixed  $expected Expected.
	 * @param mixed  $actual   Actual.
	 * @param string $message  Message.
	 * @return void
	 */
	private function same( $expected, $actual, $message ) {
		if ( $expected !== $actual ) {
			throw new \RuntimeException(
				sprintf( "%s\n  expected: %s\n  actual  : %s", $message, var_export( $expected, true ), var_export( $actual, true ) )
			);
		}
	}

	/**
	 * synergy_get_option reads field keys from the field-keyed group.
	 */
	public function testGetOptionReadsFieldKeyedGroup() {
		$this->reset();
		$GLOBALS['sma_test_options']['synergy_representative_setting'] = [
			'representative_commission'      => '7.5',
			'representative_commission_type' => 'percentage',
		];
		$this->same( '7.5', synergy_get_option( 'representative_commission', 'synergy_representative_setting', [] ), 'existing key returns its value' );
		$this->same( 'percentage', synergy_get_option( 'representative_commission_type', 'synergy_representative_setting', [] ), 'second key independent of first' );
	}

	/**
	 * Missing key / missing group / non-array group answer the default.
	 */
	public function testGetOptionDefaultsContract() {
		$this->reset();
		$GLOBALS['sma_test_options']['synergy_representative_setting'] = [ 'a' => 'x' ];
		$this->same( [], synergy_get_option( 'missing_key', 'synergy_representative_setting', [] ), 'missing key inside existing group answers default' );
		$this->same( 'fallback', synergy_get_option( 'k', 'unregistered_group', 'fallback' ), 'missing group answers default' );
		$GLOBALS['sma_test_options']['not_an_array'] = 'scalar';
		$this->same( 'd', synergy_get_option( 'k', 'not_an_array', 'd' ), 'non-array group answers default instead of fatal' );
		// Explicit null value stored in the group must NOT be replaced by the
		// default (array_key_exists semantics, not empty()).
		$GLOBALS['sma_test_options']['with_null'] = [ 'k' => null ];
		$this->same( null, synergy_get_option( 'k', 'with_null', 'd' ), 'stored null is a value, not a default' );
	}

	/**
	 * Zero-value settings must survive (financial correctness contract):
	 * '0' is a legitimate commission setting.
	 */
	public function testGetOptionZeroValueNotSwallowed() {
		$this->reset();
		$GLOBALS['sma_test_options']['g'] = [ 'min' => '0' ];
		$this->same( '0', synergy_get_option( 'min', 'g', '9' ), 'stored zero string is a value, not falsy-collapse' );
		$GLOBALS['sma_test_options']['g2'] = [ 'min' => 0 ];
		$this->same( 0, synergy_get_option( 'min', 'g2', 9 ), 'stored zero int is a value' );
	}

	/**
	 * Role membership via the representative role only.
	 */
	public function testIsUserRepresentativeRoleContract() {
		$this->reset();
		$GLOBALS['sma_test_users'] = [
			5 => (object) [ 'roles' => [ 'representative', 'customer' ] ],
			6 => (object) [ 'roles' => [ 'customer' ] ],
			7 => (object) [ 'roles' => [ 'administrator' ] ],
		];
		$this->same( true, synergy_is_user_representative( 5 ), 'representative role holder is a representative' );
		$this->same( false, synergy_is_user_representative( 6 ), 'plain customer is not a representative' );
		$this->same( false, synergy_is_user_representative( 7 ), 'administrator lacks the representative role' );
		$this->same( false, synergy_is_user_representative( 0 ), 'user 0 is never a representative' );
		$this->same( false, synergy_is_user_representative( 999 ), 'unknown user is never a representative' );
	}

	/**
	 * Activation switch: is_user_representative_active is single-sourced
	 * with the synergy_enable_selling switch (admin toggle semantics).
	 */
	public function testIsUserRepresentativeActiveMirrorsEnableSelling() {
		$this->reset();
		$GLOBALS['sma_test_user_meta'] = [
			11 => [ 'synergy_enable_selling' => 'yes' ],
			12 => [ 'synergy_enable_selling' => 'no' ],
			13 => [],
		];
		$this->same( true, synergy_is_user_representative_active( 11 ), "'yes' switch means active" );
		$this->same( false, synergy_is_user_representative_active( 12 ), "'no' switch means inactive" );
		$this->same( false, synergy_is_user_representative_active( 13 ), 'unset switch means inactive' );
		// Single-sourcing: identical answers from the enabled-helpers pair.
		$this->same(
			synergy_is_representative_enabled( 11 ),
			synergy_is_user_representative_active( 11 ),
			'active semantics single-sourced with is_representative_enabled'
		);
	}

	/**
	 * Role map contract.
	 */
	public function testUserRolesReturnsRoleNameMap() {
		$this->reset();
		$GLOBALS['sma_test_wp_roles'] = new \WP_Roles(
			[
				'administrator'  => 'Administrator',
				'representative' => 'Representative',
			]
		);
		$roles = synergy_user_roles();
		$this->same( 'Representative', $roles['representative'] ?? null, 'role slug maps to readable name' );
		$this->same( 2, count( $roles ), 'full map returned, not a filtered subset' );
	}

	/**
	 * Base URL resolution order: page option → permalink; broken page →
	 * my-account endpoint fallback; missing option → fallback; malformed
	 * option → fallback; empty my-account → home_url fallback.
	 */
	public function testRepresentativeBaseUrlResolutionOrder() {
		$this->reset();
		$GLOBALS['sma_test_options']['synergy_representative_pages'] = [ 'representative' => 77 ];
		$GLOBALS['sma_test_permalinks'][77] = 'https://sim.test/representative-dashboard';
		$this->same(
			'https://sim.test/representative-dashboard',
			synergy_get_representative_base_url( 5 ),
			'configured page permalink wins'
		);

		// Broken permalink on the stored page falls back to my-account.
		$GLOBALS['sma_test_permalinks'][77] = false;
		$this->same(
			'https://sim.test/my-account/representative',
			synergy_get_representative_base_url( 5 ),
			'broken page permalink falls back to my-account endpoint'
		);

		// No page option at all → the same stable fallback.
		$this->reset();
		$this->same(
			'https://sim.test/my-account/representative',
			synergy_get_representative_base_url( 5 ),
			'missing page option falls back to my-account endpoint'
		);

		// Malformed page option (non-array under option name) → fallback.
		$GLOBALS['sma_test_options']['synergy_representative_pages'] = 'garbage';
		$this->same(
			'https://sim.test/my-account/representative',
			synergy_get_representative_base_url( 5 ),
			'non-array page option falls back, never fatals'
		);

		// Empty my-account permalink → ultimate home_url fallback.
		$GLOBALS['sma_test_wc_pages'] = [ 'myaccount' => '' ];
		$this->same(
			'https://sim.test/representative',
			synergy_get_representative_base_url( 5 ),
			'empty my-account URL falls back to home_url endpoint'
		);
	}

	/**
	 * Tarikh factory: returns the production calendar instance with the
	 * fluent method used by all call sites.
	 */
	public function testGetTarikhReturnsProductionCalendar() {
		$tarikh = getTarikh();
		$this->same( 'SMA\Tarikh', get_class( $tarikh ), 'factory returns SMA\Tarikh' );
		if ( ! is_callable( [ $tarikh, 'tarikhshamsi' ] ) ) {
			throw new \RuntimeException( 'getTarikh() instance must expose tarikhshamsi (call sites use it)' );
		}
		// Smoke: the calendar responds to a call with a deterministic input.
		$rendered = $tarikh->tarikhshamsi( 'Y/m/d', 1700000000 );
		if ( ! is_string( $rendered ) || '' === $rendered ) {
			throw new \RuntimeException( 'tarikhshamsi must answer a non-empty date string, got ' . var_export( $rendered, true ) );
		}
	}
}
