<?php
/**
 * Migration ownership declaration value object (Phase 4.4, domain D).
 *
 * How a future module DECLARES that it owns a schema/data migration zone —
 * DEFINITION ONLY: no migration is executed here and no schema is created
 * or changed. Ownership = a validated data-key + the owning module's id +
 * the module version the data layout corresponds to (+ an explicit
 * compatibility requirement, so a later owner change can be validated, not
 * guessed). The future Module Manager will use this declaration to route
 * migrations; nothing else.
 *
 * Fail-safe: invalid data key, invalid version or wrong owner shape raise
 * \InvalidArgumentException.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

final class MigrationOwnership {

    /**
     * Documentation: the data-key names a coherent storage zone (e.g.
     * options-prefix or table-key string) the module exclusively evolves.
     * Format is strict: snake_case word, `-` disallowed to prevent
     * option/table-name ambiguity.
     */
    const DATA_KEY_PATTERN = '/^[a-z][a-z0-9_]*$/';

    /**
     * @var string
     */
    private $dataKey;

    /**
     * @var ModuleId
     */
    private $owner;

    /**
     * @var ModuleVersion The module version whose schema shape is in effect.
     */
    private $schemaVersion;

    /**
     * @var string|null Optional documented compatibility note ('' when none).
     */
    private $compatibilityNote;

    /**
     * @param string                $dataKey
     * @param string|ModuleId       $owner
     * @param string|ModuleVersion  $schemaVersion
     * @param string|null           $compatibilityNote Value-free note (no personal data).
     */
    public function __construct( $dataKey, $owner, $schemaVersion, $compatibilityNote = null ) {
        if ( ! is_string( $dataKey ) || preg_match( self::DATA_KEY_PATTERN, $dataKey ) !== 1
            || strlen( $dataKey ) > 64 ) {
            throw new \InvalidArgumentException( 'Invalid migration data key (expected snake_case, <= 64 chars)' );
        }

        $this->dataKey      = $dataKey;
        $this->owner        = $owner instanceof ModuleId ? $owner : new ModuleId( $owner );
        $this->schemaVersion = $schemaVersion instanceof ModuleVersion ? $schemaVersion : new ModuleVersion( $schemaVersion );
        $this->compatibilityNote = $compatibilityNote !== null ? (string) $compatibilityNote : '';

        if ( strlen( $this->compatibilityNote ) > 250 ) {
            throw new \InvalidArgumentException( 'Migration compatibility note too long' );
        }
    }

    /**
     * @return string
     */
    public function dataKey() {
        return $this->dataKey;
    }

    /**
     * @return ModuleId
     */
    public function owner() {
        return $this->owner;
    }

    /**
     * @return ModuleVersion
     */
    public function schemaVersion() {
        return $this->schemaVersion;
    }

    /**
     * @return string
     */
    public function compatibilityNote() {
        return $this->compatibilityNote;
    }
}
