<?php
/**
 * Notification template value object (Phase 4.7).
 *
 * One DESCRIBED notification template a Core component or a module
 * registers with the Core Notification Engine: a stable template id, the
 * owner's full id (bound at registration by the claim surface), and the
 * owner's own fail-closed RENDERER — the only place notification CONTENT
 * exists. The ENGINE never stores, logs or inspects content beyond the
 * structural contract the renderer must satisfy (title/body strings).
 *
 * The engine owns the lifecycle and extension boundary (P4.7 §2.3);
 * the OWNING module owns what its notification says. No business rule,
 * language policy or channel choice is invented here.
 *
 * Id pattern: multi-segment like the P4.4 ModuleId shape
 *   `^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$` (≤96 chars). Ownership prefix
 * enforcement happens at REGISTRATION; the VO only checks shape.
 *
 * Fail-safe: any shape error (bad id, non-callable renderer) raises
 * \InvalidArgumentException — an invalid template can never exist.
 *
 * @package SMA\Core\Notifications
 */

namespace SMA\Core\Notifications;

final class NotificationTemplate {

    const ID_PATTERN = '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/';
    const CORE_PREFIX = 'core.';

    /**
     * @var string
     */
    private $id;

    /**
     * @var callable Renderer( string $eventName, array<string, mixed>
     *                    $payload ): array{title: string, body: string}.
     *                    Fail-closed: wrong shapes refuse (the caller
     *                    surfaces a structured failure, never content).
     */
    private $renderer;

    /**
     * @var string|null
     */
    private $description;

    /**
     * @param string      $id           Multi-segment template id.
     * @param callable    $renderer     Owner-owned render hook (see doc).
     * @param string|null $description  Optional value-free description.
     */
    public function __construct( $id, $renderer, $description = null ) {
        if ( ! is_string( $id ) || $id === '' || strlen( $id ) > 96
            || preg_match( self::ID_PATTERN, $id ) !== 1 ) {
            throw new \InvalidArgumentException( 'notification template id must match the documented segment pattern' );
        }
        if ( ! is_callable( $renderer ) ) {
            throw new \InvalidArgumentException( 'notification template renderer must be callable' );
        }
        if ( $description !== null && ( ! is_string( $description ) || strlen( $description ) > 255 ) ) {
            throw new \InvalidArgumentException( 'notification template description must be a string (max 255 chars)' );
        }

        $this->id          = $id;
        $this->renderer    = $renderer;
        $this->description = $description;
    }

    /**
     * @return string
     */
    public function id() {
        return $this->id;
    }

    /**
     * @return callable
     */
    public function renderer() {
        return $this->renderer;
    }

    /**
     * @return string|null
     */
    public function description() {
        return $this->description;
    }

    /**
     * @return bool
     */
    public function isCoreNamespaced() {
        return strpos( $this->id, self::CORE_PREFIX ) === 0;
    }
}
