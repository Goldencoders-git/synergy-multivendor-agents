<?php
/**
 * PHPUnit port of the unit validation catalogue (Phase 1.2.3).
 *
 * The authoritative unit suite is SMA\Tests\Unit\ValidationUnitTests, driven
 * by the framework-free runner tests/unit/run.php. This adapter brings the
 * SAME catalogue under PHPUnit without copying a single test body: a dynamic
 * data provider reflects over the runner class exactly the way run.php does
 * (every public method starting with "test", declared by that class itself)
 * and executes each method inside a PHPUnit test.
 *
 * Why an adapter instead of a rewrite: one shared test body means the two
 * tracks (run.php and --testsuite unit) can never diverge; the runner stays
 * usable on every PHP runtime without any composer dependency, and PHPUnit
 * finally reports the catalogue truthfully instead of the former empty
 * "No tests executed!" (exit 0) that would have been a silent-zero risk in
 * automation.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * PHPUnit adapter for ValidationUnitTests.
 */
final class ValidationTest extends TestCase {

	/**
	 * Discover the first-party test methods dynamically (same rule as
	 * tests/unit/run.php), so adding a method to ValidationUnitTests
	 * automatically extends BOTH tracks.
	 *
	 * @return array<string, array{0:string}> method name => test set
	 */
	public function providerRunnerCatalogue() {
		$runner = new ValidationUnitTests();
		$ref    = new \ReflectionClass( $runner );
		$data   = array();
		foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
			$name = $method->getName();
			if ( strpos( $name, 'test' ) === 0
				&& $method->getDeclaringClass()->getName() === ValidationUnitTests::class ) {
				$data[ $name ] = array( $name );
			}
		}
		return $data;
	}

	/**
	 * Run one first-party test method of the runner class under PHPUnit.
	 *
	 * @dataProvider providerRunnerCatalogue
	 *
	 * @param string $method Method name of ValidationUnitTests.
	 * @return void
	 */
	public function testValidationCatalogue( $method ) {
		$runner = new ValidationUnitTests();
		try {
			$runner->{$method}();
		} catch ( \Throwable $e ) {
			self::fail( $method . ': ' . $e->getMessage() );
		}
		// Completed without any throwable; register an assertion so the run
		// is never flagged as assertion-free.
		$this->addToAssertionCount( 1 );
	}
}
