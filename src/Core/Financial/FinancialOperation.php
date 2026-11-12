<?php
/**
 * Financial operation registration value object (Phase 4.6).
 *
 * One DESCRIBED financial operation capability a Core component or a
 * module may register with the Core Financial Engine: a stable operation
 * id, the backend capability an actor must hold for execution, the
 * executable handler, and an optional fail-closed pre-validation hook.
 *
 * STRICTLY TECHNICAL infrastructure: this VO carries NO financial policy —
 * no amounts, currencies, balances, commission formulas, settlement or
 * withdrawal semantics. Those are owner decisions that belong to the
 * future commercial modules/phases; any such business rule can only enter
 * through the operation's OWN handler, inside the module that owns it.
 * The Id is the only "financial" thing here, in the same sense the Module
 * Manager never uses the word meaningfully either.
 *
 * Id pattern (same hygiene as ModuleId/ModuleServiceRegistry, but single
 * segment allowed for Core-owned ids such as `core.*`):
 *   `^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$`   multi-segment
 * Ownership prefix enforcement happens at REGISTRATION (the registry);
 * the VO only checks shape.
 *
 * Fail-safe: any shape error (bad id, empty/oversized capability,
 * non-callable handler, non-callable pre-validator, oversized
 * description, unknown handler class) raises \InvalidArgumentException —
 * an invalid operation registration can never exist as an object.
 *
 * @package SMA\Core\Financial
 */

namespace SMA\Core\Financial;

final class FinancialOperation {

    const ID_PATTERN = '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/';

    /**
     * Handler classification (P7.1-A) — drives safe ambiguity handling.
     *
     *   CLASS_NONE      — the handler is PROVABLY side-effect-free (pure
     *                     read). Ambiguous storage outcomes may be safely
     *                     re-evaluated without any external effect risk.
     *   CLASS_EXTERNAL  — the handler MAY reach authoritative external
     *                     systems (TS01) — the fail-safe default: any
     *                     ambiguous outcome is treated as possibly
     *                     effective and is never retried. Handlers that
     *                     only write through the SAME durable layer are
     *                     still classified external unless proven
     *                     otherwise.
     *
     * Explicit DEFAULT is external (uncertainty ⇒ external). The
     * `transactional` class is deliberately DEFERRED out of P7.1-A
     * (no FinancialTransactionPort in this gate) — an unapproved class
     * value is a registration-time failure, never silently mapped.
     */
    const CLASS_NONE     = 'none';
    const CLASS_EXTERNAL = 'external';
    const CLASS_PATTERN  = '/^(none|external)$/';

    /**
     * Owner namespace Core reserves to itself (Phase 4.6 §A). Only the
     * engine's own Core surface may register ids under this prefix.
     */
    const CORE_PREFIX = 'core.';

    /**
     * @var string
     */
    private $id;

    /**
     * @var string
     */
    private $capability;

    /**
     * @var callable Handler: receives FinancialOperationRequest, returns
     *                    an array (its `data` contract) or throws.
     */
    private $executor;

    /**
     * @var callable|null Pre-validator: receives FinancialOperationRequest,
     *                    returns null (accept) or a string error code
     *                    (refuse-with-that-code). Fail-closed: any other
     *                    return type refuses with ERR_INVALID_REQUEST.
     */
    private $preValidator;

    /**
     * @var string|null
     */
    private $description;

    /**
     * @var string Handler classification (CLASS_*; P7.1-A).
     */
    private $handlerClass;

    /**
     * @var callable|null P7.1-B Journal mapper:
     *      journalMapper( array $contextMap, array $dataMap ): ?array —
     *      PURE and side-effect-free (no database operations, no HTTP,
     *      no handler execution, no randomness, no clock-dependent
     *      decisions). Non-null output must carry the approved currency,
     *      memo and lines structure; null means NO Journal entry for the
     *      attempt. The engine validates ALL mapper output before
     *      persistence and only ever posts AFTER successful T3.
     */
    private $journalMapper;

    /**
     * @param string        $id           Multi-segment operation id.
     * @param string        $capability   Backend capability required to execute.
     * @param callable      $executor     Handler( FinancialOperationRequest [, string $attemptUid] ): array.
     *                                    P7.1-A: the engine ALWAYS passes a
     *                                    second argument — the stable 32-hex
     *                                    attempt identity — which handlers
     *                                    may expose to external providers
     *                                    for correlation. 1-arg callables
     *                                    are unaffected (PHP ignores extra
     *                                    arguments to user callables).
     * @param callable|null $preValidator Optional pre-validation hook (see class doc).
     * @param string|null   $description  Optional value-free description.
     * @param string        $handlerClass Handler classification (P7.1-A):
     *                                    CLASS_NONE only for provably
     *                                    side-effect-free handlers;
     *                                    everything else MUST be declared
     *                                    (or left as) external.
     * @param callable|null $journalMapper Optional P7.1-B Journal mapper
     *                                    (see the property doc). Additive,
     *                                    appended LAST — every existing
     *                                    caller construction is unchanged;
     *                                    null preserves the exact P7.1-A
     *                                    behavior (no Journal entry).
     */
    public function __construct( $id, $capability, $executor, $preValidator = null, $description = null, $handlerClass = self::CLASS_EXTERNAL, $journalMapper = null ) {
        if ( ! is_string( $id ) || $id === '' || strlen( $id ) > 96
            || preg_match( self::ID_PATTERN, $id ) !== 1 ) {
            throw new \InvalidArgumentException( 'financial operation id must match the documented segment pattern' );
        }

        if ( ! is_string( $capability ) || $capability === '' || strlen( $capability ) > 64 ) {
            throw new \InvalidArgumentException( 'financial operation capability must be a non-empty string (max 64 chars)' );
        }

        if ( ! is_callable( $executor ) ) {
            throw new \InvalidArgumentException( 'financial operation executor must be callable' );
        }

        if ( $preValidator !== null && ! is_callable( $preValidator ) ) {
            throw new \InvalidArgumentException( 'financial operation pre-validator must be callable' );
        }

        if ( $description !== null && ( ! is_string( $description ) || strlen( $description ) > 255 ) ) {
            throw new \InvalidArgumentException( 'financial operation description must be a string (max 255 chars)' );
        }

        if ( ! is_string( $handlerClass ) || preg_match( self::CLASS_PATTERN, $handlerClass ) !== 1 ) {
            throw new \InvalidArgumentException( 'financial operation handler class must be none or external' );
        }

        if ( $journalMapper !== null && ! is_callable( $journalMapper ) ) {
            throw new \InvalidArgumentException( 'financial operation journal mapper must be callable or null' );
        }

        $this->id           = $id;
        $this->capability   = $capability;
        $this->executor     = $executor;
        $this->preValidator = $preValidator;
        $this->description  = $description;
        $this->handlerClass = $handlerClass;
        $this->journalMapper = $journalMapper;
    }

    /**
     * @return string
     */
    public function id() {
        return $this->id;
    }

    /**
     * @return string
     */
    public function capability() {
        return $this->capability;
    }

    /**
     * @return callable
     */
    public function executor() {
        return $this->executor;
    }

    /**
     * @return callable|null
     */
    public function preValidator() {
        return $this->preValidator;
    }

    /**
     * @return string|null
     */
    public function description() {
        return $this->description;
    }

    /**
     * Handler classification (P7.1-A): CLASS_NONE | CLASS_EXTERNAL.
     *
     * @return string
     */
    public function handlerClass() {
        return $this->handlerClass;
    }

    /**
     * P7.1-B Journal mapper (may be null — see the property doc). Read
     * through the engine only; the mapper is pure and is NEVER the
     * handler, so exposing it never enables handler re-execution.
     *
     * @return callable|null
     */
    public function journalMapper() {
        return $this->journalMapper;
    }

    /**
     * @return bool
     */
    public function isCoreNamespaced() {
        return strpos( $this->id, self::CORE_PREFIX ) === 0;
    }
}
