<?php
/**
 * Notification Engine registry (Phase 4.7).
 *
 * ONE claim-bound registry for the three extension surfaces future
 * modules may contribute — templates, triggers and delivery handlers —
 * under the SAME ownership model the P4.5 Module Manager services and the
 * P4.6 financial operations already established (an accepted project
 * pattern deliberately reused, not reinvented):
 *
 *  - Registration requires an OPEN CLAIM. The claimant is the owner's
 *    full id: `'core'` for the Core surface, the module's FULL module id
 *    for a module surface. Claims are opened/closed exclusively by the
 *    engine (coreRegistrationSurface / moduleRegistrationSurface /
 *    closeRegistration) — no other code path can open one; overriding an
 *    open claim is refused.
 *  - Registered ids must start `<claimant>.` — cross-owner claiming is
 *    impossible by construction.
 *  - The `core.` namespace is PROTECTED: only the exact claimant 'core'
 *    may own ids under it.
 *  - Ids are unique PER NAMESPACE (a template id and a delivery id live
 *    in independent vocabularies). Accepted entries are immutable: no
 *    replacement, no removal, no update.
 *  - Trigger template references must exist under the SAME claimant at
 *    registration time — a trigger can never dangle.
 *  - Containment on rejection: `rollbackOwner()` (engine-only) removes
 *    every still-registered entry of exactly one owner across all three
 *    namespaces so a refused multi-registration can half-commit nothing.
 *
 * Failure shape: every refusal throws NotificationDenied with a stable
 * NotificationResult error code.
 *
 * @package SMA\Core\Notifications
 */

namespace SMA\Core\Notifications;

final class NotificationRegistry {

    /** @var string */
    const PROTECTED_CORE_PREFIX = 'core.';

    /**
     * @var array<string, array<string, array{object: object, owner: string}>> ns => id => entry
     */
    private $entries = [
        'template' => [],
        'trigger'  => [],
        'delivery' => [],
    ];

    /**
     * @var array<string, string[]> ns => accepted ids in acceptance order.
     */
    private $order = [
        'template' => [],
        'trigger'  => [],
        'delivery' => [],
    ];

    /**
     * @var string|null Currently open claimant, null = closed.
     */
    private $claimant = null;

    /**
     * Engine-only claim control. Opening while another claim is open is
     * refused — a claim surface can never be hijacked mid-flight.
     *
     * @param string $owner 'core' or a full module id.
     * @return void
     */
    public function openClaim( $owner ) {
        $owner = (string) $owner;
        if ( $this->claimant !== null ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_CLAIM_BUSY, null );
        }
        if ( ! self::validOwnerId( $owner ) ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_INVALID_ENTRY, null );
        }
        $this->claimant = $owner;
    }

    /**
     * @return void
     */
    public function closeClaim() {
        $this->claimant = null;
    }

    /**
     * @return string|null
     */
    public function openClaimant() {
        return $this->claimant;
    }

    /**
     * Accept one template under the open claim. Check order is deliberate:
     * claim → protected prefix → owner prefix → duplicate. Fail-closed
     * BEFORE any state movement.
     *
     * @param NotificationTemplate $template
     * @return void
     */
    public function addTemplate( NotificationTemplate $template ) {
        $this->requireClaim( $template->id() );
        if ( $template->isCoreNamespaced() && $this->claimant !== 'core' ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_PROTECTED_PREFIX, $template->id() );
        }
        if ( strpos( $template->id(), $this->claimant . '.' ) !== 0 ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_PREFIX_VIOLATION, $template->id() );
        }
        $id = $template->id();
        if ( isset( $this->entries['template'][ $id ] ) ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_DUPLICATE, $id );
        }
        $this->entries['template'][ $id ] = [ 'object' => $template, 'owner' => $this->claimant ];
        $this->order['template'][]        = $id;
    }

    /**
     * Accept one trigger under the open claim. The referenced template
     * must exist under the SAME claimant (no dangling, no foreign reuse).
     *
     * @param NotificationTrigger $trigger
     * @return void
     */
    public function addTrigger( NotificationTrigger $trigger ) {
        $this->requireClaim( $trigger->id() );
        if ( strpos( $trigger->id(), self::PROTECTED_CORE_PREFIX ) === 0 && $this->claimant !== 'core' ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_PROTECTED_PREFIX, $trigger->id() );
        }
        if ( strpos( $trigger->id(), $this->claimant . '.' ) !== 0 ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_PREFIX_VIOLATION, $trigger->id() );
        }
        $id = $trigger->id();
        if ( isset( $this->entries['trigger'][ $id ] ) ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_DUPLICATE, $id );
        }
        $templateId = $trigger->templateId();
        if ( ! isset( $this->entries['template'][ $templateId ] )
            || $this->entries['template'][ $templateId ]['owner'] !== $this->claimant ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_DANGLING_TEMPLATE, $templateId );
        }
        $this->entries['trigger'][ $id ] = [ 'object' => $trigger, 'owner' => $this->claimant ];
        $this->order['trigger'][]        = $id;
    }

    /**
     * Accept one delivery handler under the open claim.
     *
     * @param NotificationDelivery $delivery
     * @return void
     */
    public function addDelivery( NotificationDelivery $delivery ) {
        $this->requireClaim( $delivery->id() );
        if ( $delivery->isCoreNamespaced() && $this->claimant !== 'core' ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_PROTECTED_PREFIX, $delivery->id() );
        }
        if ( strpos( $delivery->id(), $this->claimant . '.' ) !== 0 ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_PREFIX_VIOLATION, $delivery->id() );
        }
        $id = $delivery->id();
        if ( isset( $this->entries['delivery'][ $id ] ) ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_DUPLICATE, $id );
        }
        $this->entries['delivery'][ $id ] = [ 'object' => $delivery, 'owner' => $this->claimant ];
        $this->order['delivery'][]        = $id;
    }

    /**
     * @param string $subjectId Free-form registration id for attribution.
     * @return void
     */
    private function requireClaim( $subjectId ) {
        if ( $this->claimant === null ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_CLAIM_REQUIRED, $subjectId );
        }
    }

    /* ------------------------------------------------------------------ */

    /**
     * @param string $kind template|trigger|delivery
     * @param string $id
     * @return object|null The registered VO, or null.
     */
    public function objectFor( $kind, $id ) {
        return isset( $this->entries[ $kind ][ $id ] ) ? $this->entries[ $kind ][ $id ]['object'] : null;
    }

    /**
     * @param string $kind template|trigger|delivery
     * @param string $id
     * @return bool
     */
    public function has( $kind, $id ) {
        return isset( $this->entries[ $kind ][ $id ] );
    }

    /**
     * @param string $kind template|trigger|delivery
     * @return string[]
     */
    public function ids( $kind ) {
        return $this->order[ $kind ];
    }

    /**
     * @param string $kind
     * @return int
     */
    public function count( $kind ) {
        return count( $this->order[ $kind ] );
    }

    /**
     * Owner of a registered entry ('core' or full module id).
     *
     * @param string $kind
     * @param string $id
     * @return string|null
     */
    public function ownerOf( $kind, $id ) {
        return isset( $this->entries[ $kind ][ $id ] ) ? $this->entries[ $kind ][ $id ]['owner'] : null;
    }

    /**
     * ENGINE-only read pass: all triggers whose event name matches
     * exactly, in deterministic acceptance order.
     *
     * @param string $eventName
     * @return NotificationTrigger[]
     */
    public function triggersForEvent( $eventName ) {
        $out = [];
        foreach ( $this->order['trigger'] as $id ) {
            $trigger = $this->entries['trigger'][ $id ]['object'];
            if ( $trigger->eventName() === (string) $eventName ) {
                $out[] = $trigger;
            }
        }

        return $out;
    }

    /**
     * ENGINE-only read pass: all registered delivery handlers in
     * deterministic acceptance order.
     *
     * @return NotificationDelivery[]
     */
    public function allDeliveries() {
        $out = [];
        foreach ( $this->order['delivery'] as $id ) {
            $out[] = $this->entries['delivery'][ $id ]['object'];
        }

        return $out;
    }

    /**
     * ENGINE-only rollback: removes every entry owned by exactly one full
     * owner id across all three namespaces. No wildcard, no touching of
     * other owners, ignores the claim state.
     *
     * @param string $fullOwnerId
     * @return array<string, string[]> Removed ids per namespace (acceptance order).
     */
    public function rollbackOwner( $fullOwnerId ) {
        $removed = [ 'template' => [], 'trigger' => [], 'delivery' => [] ];
        foreach ( [ 'template', 'trigger', 'delivery' ] as $kind ) {
            foreach ( $this->order[ $kind ] as $index => $id ) {
                if ( $this->entries[ $kind ][ $id ]['owner'] === (string) $fullOwnerId ) {
                    $removed[ $kind ][] = $id;
                    unset( $this->entries[ $kind ][ $id ], $this->order[ $kind ][ $index ] );
                }
            }
            $this->order[ $kind ] = array_values( $this->order[ $kind ] );
        }

        return $removed;
    }

    /**
     * Owner id validator: 1–96 chars, lower word segments separated by
     * dots, at least one segment ('core' and ModuleId-shaped ids both
     * validate).
     *
     * @param string $owner
     * @return bool
     */
    public static function validOwnerId( $owner ) {
        return is_string( $owner ) && $owner !== '' && strlen( $owner ) <= 96
            && preg_match( '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)*$/', $owner ) === 1;
    }
}
