<?php
/**
 * Load-time guards for the integration test classes (global namespace).
 *
 * The integration test files declare classes extending the WordPress core
 * test-suite base classes (WP_UnitTestCase / WP_Ajax_UnitTestCase). Those
 * base classes exist ONLY inside a WordPress core test-environment run
 * (tests/integration/README.md). PHP evaluates the `extends` clause when
 * PHPUnit loads the test file, so on a machine without the WP test suite
 * the load itself would be a fatal error before any skip logic could run.
 *
 * This file is required from tests/bootstrap.php AFTER the composer
 * autoloader, and declares the stub bases ONLY when the real suite is
 * absent (class_exists guards). A genuine WordPress test-suite run keeps
 * using the real base classes; these declarations never fire there.
 *
 * The stubs are deliberately minimal: the test classes' setUp() writes a
 * skip (markTestSkipped) before any test body runs, so no inherited API
 * is ever exercised against these stubs.
 *
 * @package SMA\Tests
 * (lives in the global namespace by design — same as WP's test suite)
 */

if ( ! class_exists( 'WP_UnitTestCase' ) ) {
	class WP_UnitTestCase extends \PHPUnit\Framework\TestCase {
		public function setUp(): void {}
		public function tearDown(): void {}
	}
}

if ( ! class_exists( 'WP_Ajax_UnitTestCase' ) ) {
	class WP_Ajax_UnitTestCase extends \PHPUnit\Framework\TestCase {
		public function setUp(): void {}
		public function tearDown(): void {}
	}
}

// The AJAX dispatch helpers throw these; guard them so a `catch` clause
// never references a class that cannot exist in stub mode.
if ( ! class_exists( 'WPAjaxDieContinueException' ) ) {
	class WPAjaxDieContinueException extends \Exception {}
}

if ( ! class_exists( 'WPAjaxDieStopException' ) ) {
	class WPAjaxDieStopException extends \Exception {}
}
