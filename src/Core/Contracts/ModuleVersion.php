<?php
/**
 * Semantic module version value object (Phase 4.4, contract foundations).
 *
 * DOCUMENTED SEMANTICS: strict three-part semantic version `X.Y.Z`
 * (optionally followed by a prerelease tag: `-alpha.1`). Compare semantics
 * are the numeric triple only — prerelease strings participate as exact
 * equality (and via ModuleVersionConstraint's distinct-if-tagged rule).
 * Explicit, deterministic: no wildcards, no environment-specific builds.
 *
 * Fail-safe: an invalid version raises \InvalidArgumentException; a
 * version object is never "unknown".
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

final class ModuleVersion {

    const FORMAT_PATTERN = '/^(\d+)\.(\d+)\.(\d+)(?:\-([A-Za-z0-9.\-]{1,32}))?$/';

    /**
     * @var int
     */
    private $major;

    /**
     * @var int
     */
    private $minor;

    /**
     * @var int
     */
    private $patch;

    /**
     * @var string '' when absent.
     */
    private $prerelease;

    /**
     * @param string $version
     */
    public function __construct( $version ) {
        if ( ! is_string( $version )
            || preg_match( self::FORMAT_PATTERN, $version, $m ) !== 1 ) {
            throw new \InvalidArgumentException( 'Invalid module version (expected X.Y.Z with optional -prerelease)' );
        }

        // Leading zeros are ambiguous in semver: refuse them explicitly.
        foreach ( [ $m[1], $m[2], $m[3] ] as $part ) {
            if ( strlen( $part ) > 1 && $part[0] === '0' ) {
                throw new \InvalidArgumentException( 'Invalid module version: leading zeros are not allowed' );
            }
        }

        $this->major      = (int) $m[1];
        $this->minor      = (int) $m[2];
        $this->patch      = (int) $m[3];
        $this->prerelease = isset( $m[4] ) ? $m[4] : '';
    }

    public function major() {
        return $this->major;
    }

    public function minor() {
        return $this->minor;
    }

    public function patch() {
        return $this->patch;
    }

    public function prerelease() {
        return $this->prerelease;
    }

    /**
     * Deterministic three-way compare on the numeric triple.
     *
     * @param ModuleVersion $other
     * @return int -1 | 0 | 1
     */
    public function compareTo( ModuleVersion $other ) {
        foreach ( [ [ $this->major, $other->major() ], [ $this->minor, $other->minor() ], [ $this->patch, $other->patch() ] ] as $pair ) {
            if ( $pair[0] < $pair[1] ) {
                return -1;
            }
            if ( $pair[0] > $pair[1] ) {
                return 1;
            }
        }

        // Numeric triple equal: a prerelease sorts LOWER than the release.
        if ( $this->prerelease !== '' && $other->prerelease() === '' ) {
            return -1;
        }
        if ( $this->prerelease === '' && $other->prerelease() !== '' ) {
            return 1;
        }

        return strcmp( $this->prerelease, $other->prerelease() );
    }

    /**
     * @param string $version
     * @return self
     */
    public static function parse( $version ) {
        return new self( $version );
    }
}
