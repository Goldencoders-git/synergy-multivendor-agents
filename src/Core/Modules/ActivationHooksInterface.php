<?php
/**
 * Runtime activation hooks contract (Phase 4.5, Module Manager runtime).
 *
 * ADDITIVE to the P4.4 contracts (nothing there changed): an OPTIONAL
 * runtime-side interface a module may provide so the Module Manager has
 * controlled hooks for its activation/deactivation work. Passing these
 * hooks to ModuleManager::register() is EXPLICIT per module; a module
 * without hooks is metadata-only and still gets a full lifecycle.
 *
 * Semantics the manager enforces: hooks run ONLY through manager
 * operations (never at registration/discovery); a module becomes ACTIVE
 * only after activate() returns cleanly; an activate() failure leaves the
 * module FAILED (existing contract state, no new vocabulary); an
 * deactivate() failure leaves the module ACTIVE (accurate state, no false
 * success). Hooks must themselves fail closed and never trust module-
 * provided claims as authorization.
 *
 * @package SMA\Core\Modules
 */

namespace SMA\Core\Modules;

interface ActivationHooksInterface {

    /**
     * Activation work. Any \Throwable aborts the module's activation
     * (manager records it FAILED with the exception class; the exception
     * never escapes the manager).
     *
     * @return void
     */
    public function activate();

    /**
     * Deactivation work. Must NOT delete historical/financial data —
     * deactivation is a runtime pause, never a wipe. Any \Throwable keeps
     * the module ACTIVE (deactivation aborted, reported failed).
     *
     * @return void
     */
    public function deactivate();
}
