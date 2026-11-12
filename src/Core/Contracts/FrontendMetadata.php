<?php
/**
 * Module frontend metadata value object (Phase 4.4, domain E).
 *
 * Metadata ONLY for future module-specific frontend (React) mount points —
 * no module loading, no enqueues, no React changes in this phase.
 * Futures modules declare: a mount point token (`data-sma-module` slot
 * selector), the asset paths under their OWN directory (path-validated,
 * no traversal), and an optional capability requirement for view (an
 * authorization hint, consumed only through P4.2 Access — never an
 * enforcement point here).
 *
 * Fail-safe: invalid mount point, asset path traversal or oversized asset
 * list raise \InvalidArgumentException.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

final class FrontendMetadata {

    /**
     * Mount-point token: lower-case, word/hyphen, no separators — it is
     * rendered into a selector later, unescaped values must be impossible.
     */
    const MOUNT_POINT_PATTERN = '/^[a-z][a-z0-9_\-]{2,64}$/';

    /**
     * Asset path pattern: relative path inside the module's own frontend
     * directory, .js/.css only, shape-checked, no traversal.
     */
    const ASSET_PATTERN = '#^[a-z0-9_\-][a-z0-9_\-/. ]+\.(js|css)$#i';

    const ASSET_PATTERN_FORBIDDEN = '#(^|/)\.\.(/|$)|(^|/)\.(/|$)|^/#';

    const MAX_ASSETS = 24;

    /**
     * @var ModuleId
     */
    private $owner;

    /**
     * @var string Mount-point slot token, e.g. 'reports-overview'.
     */
    private $mountPoint;

    /**
     * @var string[] Pathsafe asset paths (relative, inside the module dir).
     */
    private $assets;

    /**
     * @var bool Whether the mounted screen requires a LOGIN (authentication
     *           hint only; authorization stays with P4.2 Access + consumers).
     */
    private $requiresLogin;

    /**
     * @var string|null Documented capability requirement hint ('' when none).
     */
    private $capability;

    /**
     * @param string|ModuleId $owner
     * @param string          $mountPoint
     * @param string[]        $assets
     * @param bool            $requiresLogin
     * @param string|null     $capability Capability hint (shape-validated word-ish token).
     */
    public function __construct( $owner, $mountPoint, array $assets = [], $requiresLogin = false, $capability = null ) {
        $this->owner = $owner instanceof ModuleId ? $owner : new ModuleId( $owner );

        if ( ! is_string( $mountPoint ) || preg_match( self::MOUNT_POINT_PATTERN, $mountPoint ) !== 1 ) {
            throw new \InvalidArgumentException( 'Invalid frontend mount point token' );
        }

        $this->mountPoint = $mountPoint;
        $this->assets     = [];

        foreach ( $assets as $asset ) {
            if ( ! is_string( $asset )
                || preg_match( self::ASSET_PATTERN, $asset ) !== 1
                || preg_match( self::ASSET_PATTERN_FORBIDDEN, $asset ) === 1
                || strlen( $asset ) > 180 ) {
                throw new \InvalidArgumentException( 'Invalid frontend asset path' );
            }
            $this->assets[] = $asset;
        }
        if ( count( $this->assets ) > self::MAX_ASSETS ) {
            throw new \InvalidArgumentException( 'Too many frontend assets (max ' . self::MAX_ASSETS . ')' );
        }

        $this->requiresLogin = (bool) $requiresLogin;

        $this->capability = $capability !== null ? (string) $capability : '';
        if ( $this->capability !== ''
            && ! preg_match( '/^[a-z][a-z0-9_]*$/', $this->capability ) ) {
            throw new \InvalidArgumentException( 'Invalid capability hint format' );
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
    public function mountPoint() {
        return $this->mountPoint;
    }

    /**
     * @return string[]
     */
    public function assets() {
        return $this->assets;
    }

    /**
     * @return bool
     */
    public function requiresLogin() {
        return $this->requiresLogin;
    }

    /**
     * @return string
     */
    public function capability() {
        return $this->capability;
    }
}
