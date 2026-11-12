<?php
/**
 * B4 security regression: list-table SQL ORDER BY whitelisting + prefix
 * awareness (Phase 1).
 *
 * Pre-fix defects: every admin list table copied the raw $_GET orderby/order
 * values into SQL (RepresentativeList + RepresentativeWithdrawList into raw
 * $wpdb SQL, RepresentativeVerifyList into WP_User_Query args) with an
 * esc_sql() sanitize that cannot whitelist a SQL identifier, and the
 * hardcoded usermeta capability key 'wp_capabilities' broke on any site
 * whose table prefix is not 'wp_' (both $wpdb raw SQL and meta_query keys).
 *
 * Contract after the fix:
 *   1. Only columns emitted by each table's own get_sortable_columns() are
 *      accepted; injection payloads and non-sortable columns answer the
 *      table's default column with a clean ASC/DESC direction.
 *   2. Default ordering is user_registered DESC (representative/verify
 *      tables) and post_date DESC (withdraw table).
 *   3. The capabilities meta key is built from $wpdb->prefix (wp_sim_ in
 *      this harness) everywhere usermeta capability keys are built.
 *
 * Runs IN PROCESS (no child harnesses): get_table_data()/get_waiting_
 * representatives() return values rather than exit(); the private
 * query builders are invoked via ReflectionMethod and the emitted SQL /
 * WP_User_Query args are captured by the tests/unit/support/
 * listsql-case-stubs.php simulation.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

final class RepresentativeListSqlWhitelistSecurityUnitTests {

	const SIM_PREFIX = 'wp_sim_';

	/**
	 * Fresh simulation state loader.
	 *
	 * @return void
	 */
	private function resetStores() {
		$GLOBALS['sma_test_sql_queries']     = [];
		$GLOBALS['sma_test_user_query_args'] = [];
		$GLOBALS['sma_test_last_user_query'] = null;
		unset( $_GET['orderby'], $_GET['order'], $_REQUEST['s'], $_REQUEST['status'], $_REQUEST['verify'] );
		$GLOBALS['wpdb'] = new \SimWpdb();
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
	 * Invoke a private method through reflection.
	 *
	 * @param object $instance Target instance.
	 * @param string $method   Method name.
	 * @param array  $args     Argument list.
	 * @return mixed
	 */
	private function callPrivate( $instance, $method, array $args = [] ) {
		$ref = new \ReflectionMethod( $instance, $method );
		$ref->setAccessible( true );
		return $ref->invokeArgs( $instance, $args );
	}

	/**
	 * The LAST raw SQL string captured from $wpdb.
	 *
	 * @return string
	 */
	private function lastSql() {
		$queries = $GLOBALS['sma_test_sql_queries'];
		self::assert( ! empty( $queries ), 'expected at least one captured SQL query' );
		return (string) end( $queries );
	}

	/* ------------------------------------------------- RepresentativeList -- */

	/**
	 * RepresentativeList default ordering: user_registered DESC.
	 */
	public function testRepresentativeListDefaultsToUserRegisteredDesc() {
		$this->resetStores();
		$instance       = new \SMA\RepresentativeList();
		$_REQUEST['s']  = '';
		$_REQUEST['status'] = '';
		$this->callPrivate( $instance, 'get_table_data' );
		$sql = $this->lastSql();
		self::assert(
			false !== strpos( $sql, 'ORDER BY user_registered DESC' ),
			"RepresentativeList must default to 'ORDER BY user_registered DESC', got: $sql"
		);
	}

	/**
	 * RepresentativeList accepts its own sortable column + direction.
	 */
	public function testRepresentativeListAllowsSortableColumnAndDirection() {
		$this->resetStores();
		$instance = new \SMA\RepresentativeList();
		$_REQUEST['s'] = '';
		$_REQUEST['status'] = '';
		$_GET['orderby'] = 'user_login';
		$_GET['order']   = 'ASC';
		$this->callPrivate( $instance, 'get_table_data' );
		$sql = $this->lastSql();
		self::assert(
			false !== strpos( $sql, 'ORDER BY user_login ASC' ),
			"RepresentativeList must accept the sortable column 'user_login ASC', got: $sql"
		);
	}

	/**
	 * RepresentativeList rejects SQL injection payloads in sort parameters.
	 */
	public function testRepresentativeListInjectionAttemptsRejected() {
		$payloads = [
			'sleep(5)',
			'1;DROP TABLE users--',
			'BINARY user_login--',
		];
		foreach ( $payloads as $payload ) {
			$this->resetStores();
			$instance = new \SMA\RepresentativeList();
			$_REQUEST['s'] = '';
			$_REQUEST['status'] = '';
			$_GET['orderby'] = $payload;
			$_GET['order']   = 'ASC; DELETE FROM wp_sim_users--';
			$this->callPrivate( $instance, 'get_table_data' );
			$sql = $this->lastSql();
			self::assert(
				false === strpos( $sql, 'sleep(5)' ) && false === stripos( $sql, 'DROP TABLE' ) && false === stripos( $sql, 'BINARY user_login' ) && false === stripos( $sql, 'DELETE FROM' ) && false === strpos( $sql, '--' ),
				"injected payload must NEVER appear in the emitted SQL, got: $sql"
			);
			self::assert(
				false !== strpos( $sql, 'ORDER BY user_registered DESC' ),
				"injection must collapse to the safe default, got: $sql"
			);
		}
	}

	/**
	 * RepresentativeList rejects a real-but-non-sortable column ('ID').
	 */
	public function testRepresentativeListNonSortableColumnRejected() {
		$this->resetStores();
		$instance = new \SMA\RepresentativeList();
		$_REQUEST['s'] = '';
		$_REQUEST['status'] = '';
		$_GET['orderby'] = 'ID';
		$_GET['order']   = 'DESC';
		$this->callPrivate( $instance, 'get_table_data' );
		$sql = $this->lastSql();
		self::assert(
			false === strpos( $sql, 'ORDER BY ID' ),
			"injected payload must NEVER appear in the emitted SQL, got: $sql"
		);
		self::assert(
			false !== strpos( $sql, 'ORDER BY user_registered DESC' ),
			"non-sortable column must collapse to the default, got: $sql"
		);
	}

	/**
	 * RepresentativeList capability meta key respects the table prefix.
	 */
	public function testRepresentativeListCapabilitiesKeyUsesPrefix() {
		$this->resetStores();
		$instance = new \SMA\RepresentativeList();
		$_REQUEST['s'] = '';
		$_REQUEST['status'] = '';
		$this->callPrivate( $instance, 'get_table_data' );
		$sql = $this->lastSql();
		self::assert(
			false !== strpos( $sql, "m.meta_key = '" . self::SIM_PREFIX . "capabilities'" ),
			"capability meta key must use \$wpdb->prefix, got: $sql"
		);
		self::assert(
			false === strpos( $sql, "'wp_capabilities'" ),
			"hardcoded 'wp_capabilities' must be gone, got: $sql"
		);
	}

	/* ------------------------------------------- RepresentativeVerifyList -- */

	/**
	 * VerifyList WP_User_Query args are whitelisted and the capability
	 * meta_query key uses the table prefix.
	 */
	public function testVerifyListWhitelistedQueryAndPrefix() {
		// Default: no params.
		$this->resetStores();
		$instance      = new \SMA\RepresentativeVerifyList();
		$_REQUEST['s'] = '';
		$_REQUEST['status'] = '';
		$_REQUEST['verify'] = '';
		$this->callPrivate( $instance, 'get_table_data' );
		$args = $GLOBALS['sma_test_last_user_query']->args;
		self::assert(
			isset( $args['orderby'] ) && 'user_registered' === $args['orderby'],
			"VerifyList default orderby must be 'user_registered', got: " . var_export( $args['orderby'] ?? null, true )
		);
		self::assert(
			isset( $args['order'] ) && 'DESC' === $args['order'],
			"VerifyList default order must be 'DESC', got: " . var_export( $args['order'] ?? null, true )
		);
		$cap_keys = $this->collectCapabilityKeys( $args['meta_query'] );
		self::assert( ! empty( $cap_keys ), 'VerifyList meta_query must contain a capabilities key' );
		self::assert(
			$cap_keys === [ self::SIM_PREFIX . 'capabilities' ],
			'VerifyList capability key must use the prefix, got: ' . var_export( $cap_keys, true )
		);

		// Injection attempt: collapses to the default.
		$this->resetStores();
		$instance      = new \SMA\RepresentativeVerifyList();
		$_REQUEST['s'] = '';
		$_REQUEST['status'] = '';
		$_REQUEST['verify'] = '';
		$_GET['orderby'] = '1;DROP TABLE users--';
		$_GET['order']   = 'ASC; UPDATE wp_sim_options--';
		$this->callPrivate( $instance, 'get_table_data' );
		$args = $GLOBALS['sma_test_last_user_query']->args;
		self::assert(
			isset( $args['orderby'] ) && 'user_registered' === $args['orderby'] && isset( $args['order'] ) && 'DESC' === $args['order'],
			"VerifyList injection must collapse to the safe default, got: " . var_export( $args, true )
		);

		// Allowed column + direction passes.
		$this->resetStores();
		$instance      = new \SMA\RepresentativeVerifyList();
		$_REQUEST['s'] = '';
		$_REQUEST['status'] = '';
		$_REQUEST['verify'] = '';
		$_GET['orderby'] = 'display_name';
		$_GET['order']   = 'asc';
		$this->callPrivate( $instance, 'get_table_data' );
		$args = $GLOBALS['sma_test_last_user_query']->args;
		self::assert(
			isset( $args['orderby'] ) && 'display_name' === $args['orderby'] && isset( $args['order'] ) && 'ASC' === $args['order'],
			"VerifyList must accept the sortable 'display_name asc', got: " . var_export( $args, true )
		);
	}

	/**
	 * Collect every capability-like meta key from a meta_query tree.
	 *
	 * @param mixed $meta_query Meta query array.
	 * @return array
	 */
	private function collectCapabilityKeys( $meta_query ) {
		$found = [];
		foreach ( (array) $meta_query as $key => $clause ) {
			if ( 'relation' === $key || ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause['key'] ) && false !== strpos( (string) $clause['key'], 'capabilities' ) ) {
				$found[] = (string) $clause['key'];
				continue;
			}
			$found = array_merge( $found, $this->collectCapabilityKeys( $clause ) );
		}
		return $found;
	}

	/* ------------------------------------------ RepresentativeWithdrawList -- */

	/**
	 * WithdrawList default ordering: post_date DESC.
	 */
	public function testWithdrawListDefaultsToPostDateDesc() {
		$this->resetStores();
		$instance      = new \SMA\RepresentativeWithdrawList();
		$_REQUEST['s'] = '';
		$_REQUEST['status'] = '';
		$this->callPrivate( $instance, 'get_table_data', [ 10 ] );
		$sql = $this->lastSql();
		self::assert(
			false !== strpos( $sql, 'ORDER BY post_date DESC' ),
			"WithdrawList must default to 'ORDER BY post_date DESC', got: $sql"
		);
	}

	/**
	 * WithdrawList rejects injection payloads in sort parameters.
	 */
	public function testWithdrawListInjectionAttemptsRejected() {
		$payloads = [
			'sleep(5)',
			'1;DROP TABLE posts--',
			'BINARY post_author--',
		];
		foreach ( $payloads as $payload ) {
			$this->resetStores();
			$instance      = new \SMA\RepresentativeWithdrawList();
			$_REQUEST['s'] = '';
			$_REQUEST['status'] = '';
			$_GET['orderby'] = $payload;
			$_GET['order']   = 'ASC; DELETE FROM wp_sim_posts--';
			$this->callPrivate( $instance, 'get_table_data', [ 10 ] );
			$sql = $this->lastSql();
			self::assert(
				false === strpos( $sql, 'sleep(5)' ) && false === stripos( $sql, 'DROP TABLE' ) && false === stripos( $sql, 'BINARY post_author' ) && false === stripos( $sql, 'DELETE FROM' ) && false === strpos( $sql, '--' ),
				"injected payload must NEVER appear in the emitted SQL, got: $sql"
			);
			self::assert(
				false !== strpos( $sql, 'ORDER BY post_date DESC' ),
				"injection must collapse to the safe default, got: $sql"
			);
		}
	}

	/* ---------------------------------------------------- RepresentativeAdmin */

	/**
	 * get_waiting_representatives() capability meta_query key is
	 * prefix-aware.
	 */
	public function testGetWaitingRepresentativesCapabilitiesKeyUsesPrefix() {
		$this->resetStores();
		$ref      = new \ReflectionClass( \SMA\RepresentativeAdmin::class );
		$instance = $ref->newInstanceWithoutConstructor();
		$this->callPrivate( $instance, 'get_waiting_representatives' );
		$args = $GLOBALS['sma_test_last_user_query']->args;
		$cap_keys = $this->collectCapabilityKeys( $args['meta_query'] ?? [] );
		self::assert( ! empty( $cap_keys ), 'get_waiting_representatives meta_query must contain a capabilities key' );
		self::assert(
			$cap_keys === [ self::SIM_PREFIX . 'capabilities' ],
			'capabilities meta_query key must use the prefix, got: ' . var_export( $cap_keys, true )
		);
	}
}
