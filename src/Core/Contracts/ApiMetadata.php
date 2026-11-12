<?php
/**
 * Module API metadata value object (Phase 4.4, domain E).
 *
 * Metadata ONLY for future module-specific REST surface registration —
 * no routes are implemented here, nothing is registered with WordPress
 * in this phase. Contract: a validating rest namespace (deterministic
 * format, kept collision-free with the existing `sma-admin/v1` and
 * `sma-product-update` because they are Core-owned) and the route path
 * shapes the module intends to expose.
 *
 * Fail-safe: invalid namespace or route path raises
 * \InvalidArgumentException. Route path pattern: `/[a-z0-9_\-/]+`,
 * at least one segment, no wildcard chars, <= 100 chars, maximum 32
 * routes per manifest.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

final class ApiMetadata {

    /**
     * Namespace format `prefix/v<digits>` — the version suffix is REQUIRED
     * so every module route declares one explicitly (same hygiene the Core
     * `sma-admin/v1` uses).
     */
    const NAMESPACE_PATTERN = '/^[a-z][a-z0-9_\-]{1,30}\/v\d+$/';

    /**
     * @var ModuleId The id of the module that owns this API surface.
     */
    private $owner;

    /**
     * @var string Validated rest namespace (`prefix/vN`), globally unique
     *             (uniqueness is enforced by the future Module Manager
     *             during registration; here it is only shape-checked, plus
     *             reserved-prefix refusal).
     */
    private $namespace;

    /**
     * @var string[] Route paths (max 32), shape-validated.
     */
    private $routes;

    /**
     * Reserved namespaces no module may claim (Core-owned surfaces +
     * general prefix hygiene).
     */
    const RESERVED_NAMESPACES = [ 'sma-admin', 'sma-product-update', 'core', 'wp' ];

    const ROUTE_PATH_PATTERN = '#^/[a-z0-9_\-]+(?:/[a-z0-9_\-]+)*$#';

    const MAX_ROUTES = 32;

    /**
     * @param string|ModuleId      $owner
     * @param string               $namespace
     * @param string[]             $routes
     */
    public function __construct( $owner, $namespace, array $routes = [] ) {
        $this->owner = $owner instanceof ModuleId ? $owner : new ModuleId( $owner );

        if ( ! is_string( $namespace )
            || preg_match( self::NAMESPACE_PATTERN, $namespace ) !== 1 ) {
            throw new \InvalidArgumentException( 'Invalid API namespace (expected prefix/vN)' );
        }
        $prefix = explode( '/v', $namespace, 2 )[0];
        if ( in_array( $prefix, self::RESERVED_NAMESPACES, true ) ) {
            throw new \InvalidArgumentException( 'Reserved API namespace prefix' );
        }

        $this->namespace = $namespace;
        $this->routes    = [];

        foreach ( $routes as $route ) {
            if ( ! is_string( $route )
                || preg_match( self::ROUTE_PATH_PATTERN, $route ) !== 1
                || strpos( $route, '//' ) !== false
                || strlen( $route ) > 100 ) {
                throw new \InvalidArgumentException( 'Invalid API route path' );
            }
            $this->routes[] = $route;
        }

        if ( count( $this->routes ) > self::MAX_ROUTES ) {
            throw new \InvalidArgumentException( 'Too many route paths (max ' . self::MAX_ROUTES . ')' );
        }
    }

    /**
     * @return ModuleId
     */
    public function owner() {
        return $this->owner;
    }

    /**
     * @return string
     */
    public function namespace() {
        return $this->namespace;
    }

    /**
     * @return string[]
     */
    public function routes() {
        return $this->routes;
    }
}
