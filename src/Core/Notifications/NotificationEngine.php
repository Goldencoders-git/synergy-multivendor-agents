<?php
/**
 * Core Notification Engine (Phase 4.7).
 *
 * Mandatory Core infrastructure — the notification lifecycle and its
 * extension boundary. The engine decouples "something happened" (P4.3
 * events) from "who should be told, through which provider": modules
 * register TEMPLATES + TRIGGERS + DELIVERY PROVIDERS under the proven
 * claim-bound ownership model; Core owns the funnel, the isolation and
 * the accounting. NO channel, recipient, retry or provider policy is
 * invented here — every concrete delivery decision is owner-owned code
 * invoked inside a failure cage.
 *
 * Hard guarantees (pinned by tests/unit/run-core-notifications.php):
 *
 *  1. INTEGRATION — attach() (exactly once, kernel wiring) binds the
 *     P4.3 dispatcher; inbound consumption is established LAZILY: the
 *     first trigger registered for an event type subscribes the engine's
 *     single internal listener for that exact event name (deterministic,
 *     idempotent via an internal set). Direct process() calls work with
     * or without an attached dispatcher.
 *
 *  2. MATCHING — exact event-name equality only (no globs). Unknown
 *     events produce an empty, structured pass — never an error.
 *
 *  3. ISOLATION — per-TRIGGER and per-HANDLER failure cages: a renderer
 *     that throws/misbehaves fails exactly its own attempt; one handler
 *     failing cannot stop sibling handlers, sibling triggers, or the
 *     engine. Handlers run in deterministic acceptance order. Nothing
 *     re-throws for notification-level problems.
 *
 *  4. BUSINESS DECOUPLING — the engine is CONSUMED by events the way
 *     any P4.3 subscriber is; the dispatcher itself already isolates
 *     subscriber failures, so notification trouble can NEVER downgrade
 *     a committed business/financial operation. NotificationResult is
 *     explicitly NOT a business outcome.
 *
 *  5. SCRUBBED ACCOUNTING — an append-only, CONTENT-FREE ledger records
 *     every processed trigger (ids + deliverability + handler tallies
 *     only: never title/body, never payload, never recipients). Logs
 *     carry ids, statuses and exception CLASS names only. In-process
 *     only: durable persistence is a documented BLOCKED owner decision,
 *     not assumed.
 *
 *  6. OWNERSHIP/LIFECYCLE — templates/triggers/deliveries are immutable
 *     once accepted; `core.` is reserved to Core; owner-exact rollback
 *     (engine-only) supports future governance; an optional availability
 *     probe lets future governance (module lifecycle) mark an owner
 *     unavailable — matched triggers of an unavailable owner are SKIPPED
 *     with a structured `unavailable_module` outcome, never fatal (P4.7
 *     §2.10).
 *
 * Registry noise channel mirrors P4.5/P4.6: refusals throw the typed
 * NotificationDenied with stable NotificationResult error codes, wrapped
 * at construction/claim boundaries (fail-closed wiring errors) or
 * returned as structured outcomes (processing problems).
 *
 * @package SMA\Core\Notifications
 */

namespace SMA\Core\Notifications;

use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventInterface;
use SMA\Core\Logging\Logger;

final class NotificationEngine {

    const REGISTRY_KIND_TEMPLATE = 'template';
    const REGISTRY_KIND_TRIGGER  = 'trigger';
    const REGISTRY_KIND_DELIVERY = 'delivery';

    /**
     * @var NotificationRegistry
     */
    private $registry;

    /**
     * @var EventDispatcherInterface|null Inbound channel; null only
     *                                    under explicitly session-neutral
     *                                    wiring (direct process() calls).
     */
    private $dispatcher;

    /**
     * @var bool attach() happened exactly once?
     */
    private $attached = false;

    /**
     * @var array<string, bool> Event names this engine already subscribes
     *                          to on the attached dispatcher.
     */
    private $inboundEvents = [];

    /**
     * @var NotificationRecordLedger
     */
    private $ledger;

    /**
     * @var Logger|null Own 'core.notifications' channel (scrubbed).
     */
    private $logger;

    /**
     * @var callable|null (string $fullOwnerId ): bool. Optional, future-
     *                       governance hook; when bound, triggers of an
     *                       owner reported unavailable are skipped.
     *                       Unset = no filtering (all owners available).
     */
    private $availabilityProbe = null;

    /**
     * @var callable ( ): int timestamp source (injectable).
     */
    private $clock;

    /**
     * @param EventDispatcherInterface|null $events   Used by attach(); accepted
     *                                      here so the kernel wiring can
     *                                      attach immediately.
     * @param Logger|null                   $logger  'core.notifications' channel.
     * @param NotificationRegistry|null     $registry Injected registry (tests); an internal one by default.
     * @param callable|null                 $clock    ( ): int timestamp source.
     */
    public function __construct(
        EventDispatcherInterface $events = null,
        Logger $logger = null,
        NotificationRegistry $registry = null,
        $clock = null
    ) {
        $this->ledger   = new NotificationRecordLedger();
        $this->registry = $registry !== null ? $registry : new NotificationRegistry();
        $this->logger   = $logger;
        $this->clock    = is_callable( $clock ) ? $clock : static function () {
            return time();
        };
        if ( $events !== null ) {
            $this->attach( $events );
        }
    }

    /**
     * Bind the inbound P4.3 channel. Exactly once — a double attach is a
     * fail-closed WIRING error (never silent, never a second listener).
     *
     * @param EventDispatcherInterface $dispatcher
     * @return void
     * @throws \RuntimeException
     */
    public function attach( EventDispatcherInterface $dispatcher ) {
        if ( $this->attached ) {
            throw new \RuntimeException( 'notification engine: double attach is a wiring error' );
        }
        $this->dispatcher = $dispatcher;
        $this->attached   = true;
    }

    /* ------------------------------------------------------------------
     * Registration surfaces (claim-bound, engine-issued). The ENGINE is
     * the surface: adds route through the registry's open claim AND the
     * engine's trigger hook (inbound subscription). Caller contract: use
     * the add* methods, then closeRegistration() in the same block.
     * ----------------------------------------------------------------- */

    /**
     * Core's own surface ('core-claimed ids under core.').
     *
     * @return NotificationEngine Fluent self.
     */
    public function coreRegistrationSurface() {
        $this->registry->openClaim( 'core' );

        return $this;
    }

    /**
     * A module's surface, claimed under the module's FULL module id.
     * Identifier validation reuses the P4.4 ModuleId rules.
     *
     * @param string $fullModuleId
     * @return NotificationEngine Fluent self.
     * @throws NotificationDenied Invalid module identifier.
     */
    public function moduleRegistrationSurface( $fullModuleId ) {
        try {
            new \SMA\Core\Contracts\ModuleId( (string) $fullModuleId );
        } catch ( \InvalidArgumentException $e ) {
            throw new NotificationDenied( NotificationResult::ERR_REG_INVALID_ENTRY, null );
        }
        $this->registry->openClaim( (string) $fullModuleId );

        return $this;
    }

    /**
     * @return void
     */
    public function closeRegistration() {
        $this->registry->closeClaim();
    }

    /**
     * Register one template (claim open required — enforced below).
     *
     * @param NotificationTemplate $template
     * @return NotificationEngine Fluent.
     */
    public function addTemplate( NotificationTemplate $template ) {
        $this->registry->addTemplate( $template );

        return $this;
    }

    /**
     * Register one trigger + establish the inbound subscription for its
     * event type exactly once (idempotent; never a duplicate listener).
     *
     * @param NotificationTrigger $trigger
     * @return NotificationEngine Fluent.
     */
    public function addTrigger( NotificationTrigger $trigger ) {
        $this->registry->addTrigger( $trigger );
        $this->ensureInboundSubscription( $trigger->eventName() );

        return $this;
    }

    /**
     * Register one delivery provider.
     *
     * @param NotificationDelivery $delivery
     * @return NotificationEngine Fluent.
     */
    public function addDelivery( NotificationDelivery $delivery ) {
        $this->registry->addDelivery( $delivery );

        return $this;
    }

    /**
     * ENGINE-contained recovery (future governance): removes every
     * accepted entry of exactly one owner across all namespaces.
     *
     * Documented limitation: already-established inbound subscriptions
     * for that owner's event names cannot be removed (P4.3 dispatcher
     * has no unsubscribe — the P4.5 limitation, unchanged). Harmless:
     * after rollback the registry simply matches no triggers, so those
     * passes are empty.
     *
     * @param string $fullOwnerId
     * @return array<string, string[]> Removed ids per namespace.
     */
    public function rollbackRegistrationsOf( $fullOwnerId ) {
        return $this->registry->rollbackOwner( $fullOwnerId );
    }

    /**
     * Bind the future-governance availability probe (exactly one, and
     * only BEFORE any processing — a mid-flight change would make behavior
     * non-deterministic).
     *
     * @param callable $probe ( string $fullOwnerId ): bool
     * @return void
     * @throws \RuntimeException
     */
    public function setModuleAvailabilityProbe( $probe ) {
        if ( $this->availabilityProbe !== null ) {
            throw new \RuntimeException( 'notification engine: availability probe may be bound only once' );
        }
        if ( $this->ledger->count() !== 0 ) {
            throw new \RuntimeException( 'notification engine: bind the availability probe before processing' );
        }
        if ( ! is_callable( $probe ) ) {
            throw new \RuntimeException( 'notification engine: availability probe must be callable' );
        }
        $this->availabilityProbe = $probe;
    }

    /* ------------------------------------------------------------------
     * Read-only introspection (no registry internals leak).
     * ----------------------------------------------------------------- */

    /**
     * @param string $kind template|trigger|delivery
     * @return bool
     */
    public function hasKind( $kind, $id ) {
        return $this->registry->has( $kind, $id );
    }

    /**
     * @param string $kind
     * @return string[] In deterministic acceptance order.
     */
    public function registryIds( $kind ) {
        return $this->registry->ids( $kind );
    }

    /**
     * @param string $kind
     * @return int
     */
    public function registryCount( $kind ) {
        return $this->registry->count( $kind );
    }

    /**
     * @param string $kind template|trigger|delivery
     * @param string $id
     * @return string|null
     */
    public function registryOwnerOf( $kind, $id ) {
        return $this->registry->ownerOf( $kind, $id );
    }

    /**
     * Whether the inbound listener for ONE event type is established on
     * the attached dispatcher (test/diagnostic surface).
     *
     * @param string $eventName
     * @return bool
     */
    public function subscribesTo( $eventName ) {
        return isset( $this->inboundEvents[ (string) $eventName ] );
    }

    /**
     * @return bool
     */
    public function isAttached() {
        return $this->attached;
    }

    /**
     * @return NotificationRecordLedger
     */
    public function ledger() {
        return $this->ledger;
    }

    /* ------------------------------------------------------------------
     * Inbound funnel.
     * ----------------------------------------------------------------- */

    /**
     * Process one inbound event: exact-name matching, fail-isolated
     * rendering, fan-out to ALL delivery handlers in deterministic
     * order, structured result, append-only accounting. NEVER throws for
     * notification-level problems; never alters business results.
     *
     * @param EventInterface $event
     * @return NotificationResult
     */
    public function process( EventInterface $event ) {
        $eventName = (string) $event->name();
        $payload   = $event->payload();
        $triggers  = $this->registry->triggersForEvent( $eventName );

        if ( count( $triggers ) === 0 ) {
            return new NotificationResult( $eventName, NotificationResult::STATUS_EMPTY, NotificationResult::OP_EMPTY );
        }

        $attempts = [];
        $anyFailure = false;
        $anyUnavailable = false;

        foreach ( $triggers as $trigger ) {
            $owner      = (string) $this->registry->ownerOf( self::REGISTRY_KIND_TRIGGER, $trigger->id() );
            $templateId = $trigger->templateId();
            $record = [
                'triggerId'    => $trigger->id(),
                'templateId'   => $templateId,
                'owner'        => $owner,
                'deliverability' => NotificationResult::RENDER_OK,
                'handlers_total'  => 0,
                'handlers_ok'     => 0,
                'handlers_failed' => 0,
            ];

            if ( ! $this->ownerAvailable( $owner, $eventName ) ) {
                $record['deliverability'] = NotificationResult::STATUS_UNAVAILABLE;
                $attempts[] = $record;
                $anyUnavailable = true;
                $this->record( $eventName, $record );
                continue;
            }

            $template = $this->registry->objectFor( self::REGISTRY_KIND_TEMPLATE, $templateId );
            $unknown  = false;
            if ( $template === null ) {
                // Registry guarantees claim-local references, so this is a
                // defensive structural guard only — keep it structured.
                $record['deliverability'] = NotificationResult::ERR_UNKNOWN_TEMPLATE;
                $unknown = true;
            } else {
                try {
                    $content = call_user_func( $template->renderer(), $eventName, $payload );
                    if ( ! is_array( $content ) ) {
                        $record['deliverability'] = NotificationResult::RENDER_BAD;
                    } else {
                        $envelope = new NotificationEnvelope(
                            $trigger->id(),
                            $templateId,
                            $owner,
                            $eventName,
                            $payload,
                            isset( $content['title'] ) ? $content['title'] : null,
                            isset( $content['body'] ) ? $content['body'] : null
                        );

                        $deliveries = $this->registry->allDeliveries();
                        $record['handlers_total'] = count( $deliveries );
                        foreach ( $deliveries as $delivery ) {
                            try {
                                call_user_func( $delivery->handler(), $envelope );
                                $record['handlers_ok']++;
                            } catch ( \Throwable $e ) {
                                // One failing provider never stops the others.
                                $record['handlers_failed']++;
                            }
                        }
                    }
                } catch ( \Throwable $e ) {
                    $record['deliverability'] = NotificationResult::RENDER_BAD;
                }
            }

            $attemptFailed = $unknown || $record['deliverability'] === NotificationResult::RENDER_BAD
                || ( $record['handlers_total'] !== 0 && $record['handlers_failed'] === $record['handlers_total'] );
            if ( $unknown || $attemptFailed ) {
                $anyFailure = true;
            }
            $attempts[] = $record;
            $this->record( $eventName, $record );
        }

        $status    = NotificationResult::STATUS_COMPLETED;
        $errorCode = NotificationResult::OP_OK;
        if ( $anyFailure ) {
            // At least one matched trigger could not complete to a
            // structurally-expected state (render misbehavior, unknown
            // template or a wholly-failing delivery) — the pass FAILED.
            $status    = NotificationResult::STATUS_FAILED;
            $errorCode = NotificationResult::ERR_INTERNAL;
        } elseif ( $anyUnavailable ) {
            // Every miss was an unavailable-owner skip (no render/handler
            // failure at all): the documented distinct pass state — module
            // trouble never becomes a notification failure and never a
            // fatal (P4.7 §2.10).
            $status    = NotificationResult::STATUS_UNAVAILABLE;
            $errorCode = NotificationResult::ERR_INTERNAL;
        }

        $this->log(
            $anyFailure ? 'warning' : 'info',
            sprintf( "Notification event '%s' processed (%d matched, %d delivered, %d failed)", $eventName, count( $attempts ), $this->sumFrom( $attempts, 'handlers_ok' ), $this->sumFrom( $attempts, 'handlers_failed' ) ),
            $eventName
        );

        return new NotificationResult( $eventName, $status, $errorCode, $attempts );
    }

    /* ------------------------------------------------------------------ */

    /**
     * @param array<int, array<string, scalar|null>> $attempts
     * @param string $key
     * @return int
     */
    private function sumFrom( array $attempts, $key ) {
        $n = 0;
        foreach ( $attempts as $attempt ) {
            $n += (int) $attempt[ $key ];
        }

        return $n;
    }

    /**
     * @param string $eventName
     * @param array<string, scalar|null> $attempt
     * @return void
     */
    private function record( $eventName, array $attempt ) {
        $record = new NotificationRecord(
            $this->ledger->lastSequence() + 1,
            (string) $eventName,
            (string) $attempt['triggerId'],
            (string) $attempt['templateId'],
            (string) $attempt['owner'],
            (string) $attempt['deliverability'],
            (int) $attempt['handlers_total'],
            (int) $attempt['handlers_ok'],
            (int) $attempt['handlers_failed'],
            (int) call_user_func( $this->clock )
        );
        $this->ledger->append( $record );
    }

    /**
     * Fail-closed availability: only a probe answer of exactly true (or an
     * unset probe / the always-available core owner) counts. A probing
     * callable that CRASHES is contained — the owner counts as unavailable
     * and the exception never leaves the pass (a governance bug may never
     * break notification processing).
     *
     * @param string $owner
     * @param string $eventName
     * @return bool
     */
    private function ownerAvailable( $owner, $eventName ) {
        if ( $owner === 'core' ) {
            return true; // Core is always available.
        }
        if ( $this->availabilityProbe === null ) {
            return true; // No governance filter bound yet.
        }
        try {
            $available = call_user_func( $this->availabilityProbe, $owner );
        } catch ( \Throwable $e ) {
            $this->log( 'warning', sprintf( 'Notification availability probe [%s] crashed for owner segment check', get_class( $e ) ), $eventName );

            return false; // Fail-closed: treat as unavailable, never fatal.
        }

        return $available === true; // Anything else is fail-closed unavailable.
    }

    /**
     * Subscribe the engine's inbound listener for an event type exactly
     * once. A listener subscription problem is contained (kept as a
     * log record) — a dispatcher refusal can never crash registration.
     *
     * @param string $eventName
     * @return void
     */
    private function ensureInboundSubscription( $eventName ) {
        $eventName = (string) $eventName;
        if ( isset( $this->inboundEvents[ $eventName ] ) ) {
            return;
        }
        $this->inboundEvents[ $eventName ] = true;
        if ( ! $this->attached ) {
            return; // Session-neutral wiring: nothing to subscribe.
        }
        try {
            $this->dispatcher->subscribe( $eventName, function ( EventInterface $event ) {
                return $this->process( $event );
            } );
        } catch ( \Throwable $e ) {
            $this->log( 'warning', sprintf( 'Notification inbound subscription failed [%s]', get_class( $e ) ), $eventName );
        }
    }

    /**
     * Scrubbed by policy: ids, statuses, exception CLASS names only;
     * NEVER content, payloads, credentials or recipient data.
     *
     * @param string $level
     * @param string $message
     * @param string $eventName
     * @return void
     */
    private function log( $level, $message, $eventName ) {
        if ( $this->logger !== null ) {
            $this->logger->log( $level, $message, [ 'event' => (string) $eventName ] );
        }
    }
}
