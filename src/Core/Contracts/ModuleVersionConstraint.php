<?php
/**
 * Module compatibility constraint value object (Phase 4.4).
 *
 * DOCUMENTED SYNTAX (single expression per dependency, no lists):
 *   exact      :  `1.4.2`  or `=1.4.2`      (equality)
 *   caret      :  `^1.4.2`                   same-major, >= that version
 *              :  `^0.2.3`                   0-major edge: same major.minor
 *   tilde      :  `~1.4.2`                   same minor, >= that version
 *   comparison :  `>=1.2.0`, `>1.2.0`, `<=1.2.0`, `<1.2.0`, `!=1.2.0`
 *
 * Prerelease tags may appear in the reference version. Matching keeps its
 * explicit deterministic semantics:
 *  - a reference version WITH a tag only matches target versions that are
 *    both within the numeric range AND carry the identical tag,
 *  - a tag-less reference never matches a prerelease target.
 *
 * Fail-safe: invalid syntax raises \InvalidArgumentException at
 * construction.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

final class ModuleVersionConstraint {

    const FORMAT_PATTERN = '/^(?:\^|~|>=|<=|!=|=|<|>)?\d+\.\d+\.\d+(?:\-[A-Za-z0-9.\-]{1,32})?$/';

    /**
     * @var string Original expression (for error messages / display)
     */
    private $expression;

    /**
     * @var string Operator: one of the keys above normalized.
     */
    private $operator;

    /**
     * @var ModuleVersion
     */
    private $reference;

    /**
     * @param string $expression
     */
    public function __construct( $expression ) {
        if ( ! is_string( $expression )
            || preg_match( self::FORMAT_PATTERN, $expression ) !== 1 ) {
            throw new \InvalidArgumentException( 'Invalid version constraint syntax' );
        }

        $this->expression = $expression;

        $operator       = preg_replace( '/(\d+\.\d+\.\d+.*)$/', '', $expression );
        $this->operator = $operator !== '' ? $operator : '=';
        $this->reference = new ModuleVersion( substr( $expression, strlen( $operator ) ) );
    }

    /**
     * @return string
     */
    public function expression() {
        return $this->expression;
    }

    /**
     * @return ModuleVersion
     */
    public function reference() {
        return $this->reference;
    }

    /**
     * Deterministic constraint matching (documented semantics above).
     *
     * @param ModuleVersion $candidate
     * @return bool
     */
    public function matches( ModuleVersion $candidate ) {
        // Guardrails for tag behavior before numeric comparison.
        if ( $candidate->prerelease() !== '' && $this->reference->prerelease() === '' ) {
            return false; // tag-less references never match prereleases
        }
        if ( $this->reference->prerelease() !== ''
            && $candidate->prerelease() !== $this->reference->prerelease() ) {
            return false; // tagged references match ONLY the identical tag
        }

        switch ( $this->operator ) {
            case '=':
                return $candidate->compareTo( $this->reference ) === 0;

            case '!=':
                return $candidate->compareTo( $this->reference ) !== 0;

            case '<':
                return $candidate->compareTo( $this->reference ) < 0;

            case '<=':
                return $candidate->compareTo( $this->reference ) <= 0;

            case '>':
                return $candidate->compareTo( $this->reference ) > 0;

            case '>=':
                return $candidate->compareTo( $this->reference ) >= 0;

            case '^':
                // Same major (or, for 0-major, same major.minor), >= ref.
                if ( $candidate->compareTo( $this->reference ) < 0 ) {
                    return false;
                }
                if ( $this->reference->major() === 0 ) {
                    return $candidate->major() === 0
                        && $candidate->minor() === $this->reference->minor();
                }

                return $candidate->major() === $this->reference->major();

            case '~':
                // Same major AND minor, >= ref.
                return $candidate->compareTo( $this->reference ) >= 0
                    && $candidate->major() === $this->reference->major()
                    && $candidate->minor() === $this->reference->minor();
        }

        // Unratable operator cannot occur (constructor narrowed it), but
        // fail closed anyway.
        return false;
    }
}
