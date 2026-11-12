<?php
/**
 * Contract-validation result value object (Phase 4.4).
 *
 * Immutable report of one validation pass: which manifest was examined
 * (or null for transition checks) plus a value-free, code-keyed error
 * list. `errors() === []` is the ONLY success signal — never inferred
 * elsewhere, never inverted.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

final class ContractValidated {

    /**
     * @var ModuleManifest|null
     */
    private $manifest;

    /**
     * @var array<int, array{code: string, detail: string}>
     */
    private $errors;

    /**
     * @param ModuleManifest|null $manifest
     * @param array<int, array{code: string, detail: string}> $errors
     */
    public function __construct( $manifest, array $errors = [] ) {
        $this->manifest = $manifest;
        $this->errors   = array_values( $errors );
    }

    /**
     * @return ModuleManifest|null
     */
    public function manifest() {
        return $this->manifest;
    }

    /**
     * @return array<int, array{code: string, detail: string}>
     */
    public function errors() {
        return $this->errors;
    }

    /**
     * @return string[]
     */
    public function errorCodes() {
        $codes = [];
        foreach ( $this->errors as $error ) {
            $codes[] = $error['code'];
        }

        return $codes;
    }

    /**
     * @return bool
     */
    public function isValid() {
        return count( $this->errors ) === 0;
    }
}
