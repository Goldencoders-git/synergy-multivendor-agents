<?php
/**
 * Module identifier value object (Phase 4.4, contract foundations).
 *
 * DOCUMENTED FORMAT: a module id is lower-case and dot-namespaced with at
 * least two segments of WORD characters: `^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$`,
 * length 3..96. Examples: `reports.sales`, `databank.export`. The first
 * segment SHOULD be the owning module's short name; Core reserves no prefix
 * yet except that future Core-owned ids will live under `core.`.
 *
 * Fail-safe: an invalid identifier raises \InvalidArgumentException at
 * construction — an unrenderable module id must never enter contract
 * objects or registries.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

final class ModuleId {

    const FORMAT_PATTERN = '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/';

    /**
     * @var string
     */
    private $value;

    /**
     * @param string $value
     */
    public function __construct( $value ) {
        if ( ! is_string( $value )
            || stripos( $value, "\x00" ) !== false
            || strlen( $value ) < 3 || strlen( $value ) > 96
            || preg_match( self::FORMAT_PATTERN, $value ) !== 1 ) {
            throw new \InvalidArgumentException( 'Invalid module identifier (expected lower-case dot-namespaced word segments)' );
        }

        $this->value = $value;
    }

    /**
     * @return string
     */
    public function value() {
        return $this->value;
    }

    /**
     * The owning module short name (first segment).
     *
     * @return string
     */
    public function owner() {
        $parts = explode( '.', $this->value, 2 );

        return $parts[0];
    }

    /**
     * @param ModuleId $other
     * @return bool
     */
    public function equals( ModuleId $other ) {
        return $this->value === $other->value;
    }
}
