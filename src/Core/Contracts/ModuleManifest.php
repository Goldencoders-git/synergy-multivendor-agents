<?php
/**
 * Module manifest value object (Phase 4.4, domain A).
 *
 * The single, immutable description a future module provides about itself
 * — the input every future Module Manager operation (validate, register,
 * activate) must receive. Carries: stable id, display name, version,
 * module type/category, explicit dependencies, optional apiKey/api
 * surface, frontend surface and migration ownership (domains D/E), plus a
 * brief description.
 *
 * Construction is fail-safe: any identity/version/dependency duplicate/
 * self-dependency/category/API/frontend/migration shape error raises
 * \InvalidArgumentException, so an invalid manifest can never exist as an
 * object. DEEP semantic checks beyond shape (e.g. resolvable known ids)
 * belong to the future Module Manager's validation stage, not here.
 *
 * module types (closed documented vocabulary): `content` (admin/business
 * screens), `service` (background/Core-assisting), `data` (records +
 * migrations). No other type exists — future additions are a deliberate
 * contract change, not a dynamic vocabulary.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

final class ModuleManifest {

    const TYPE_CONTENT = 'content';
    const TYPE_SERVICE = 'service';
    const TYPE_DATA    = 'data';

    const TYPES = [
        self::TYPE_CONTENT,
        self::TYPE_SERVICE,
        self::TYPE_DATA,
    ];

    const MAX_DEPENDENCIES = 16;

    /**
     * @var ModuleId
     */
    private $id;

    /**
     * @var string Human-readable name (1..80 chars, sanitized-safe text).
     */
    private $displayName;

    /**
     * @var ModuleVersion
     */
    private $version;

    /**
     * @var string The type — exactly one element of ModuleManifest::TYPES.
     */
    private $moduleType;

    /**
     * @var ModuleDependency[] Duplicates and self-references refused.
     */
    private $dependencies;

    /**
     * @var string Short description (0..200 chars).
     */
    private $description;

    /**
     * @var ApiMetadata|null
     */
    private $api;

    /**
     * @var FrontendMetadata|null
     */
    private $frontend;

    /**
     * @var MigrationOwnership|null
     */
    private $migrations;

    /**
     * @param string|ModuleId                  $id
     * @param string                           $displayName
     * @param string|ModuleVersion             $version
     * @param string                           $moduleType  self::TYPE_*
     * @param ModuleDependency[]               $dependencies
     * @param string                           $description
     * @param ApiMetadata|null                 $api
     * @param FrontendMetadata|null            $frontend
     * @param MigrationOwnership|null          $migrations
     */
    public function __construct(
        $id,
        $displayName,
        $version,
        $moduleType,
        array $dependencies = [],
        $description = '',
        ApiMetadata $api = null,
        FrontendMetadata $frontend = null,
        MigrationOwnership $migrations = null
    ) {
        $this->id      = $id instanceof ModuleId ? $id : new ModuleId( $id );
        $this->version = $version instanceof ModuleVersion ? $version : new ModuleVersion( $version );

        if ( ! is_string( $displayName ) || $displayName === '' || strlen( $displayName ) > 80 ) {
            throw new \InvalidArgumentException( 'Invalid module display name' );
        }
        $this->displayName = $displayName;

        if ( ! is_string( $moduleType ) || ! in_array( $moduleType, self::TYPES, true ) ) {
            throw new \InvalidArgumentException( 'Invalid module type (expected TYPE_* constant)' );
        }
        $this->moduleType = $moduleType;

        $this->description = is_string( $description ) ? $description : '';
        if ( strlen( $this->description ) > 200 ) {
            throw new \InvalidArgumentException( 'Module description too long (max 200 chars)' );
        }

        // Deterministic dependency-shape validation: unique ids, no
        // self-dependency, bounded count.
        $seen = [];
        $this->dependencies = [];
        foreach ( $dependencies as $dependency ) {
            if ( ! $dependency instanceof ModuleDependency ) {
                throw new \InvalidArgumentException( 'Invalid dependency entry (ModuleDependency expected)' );
            }
            if ( isset( $seen[ $dependency->moduleId()->value() ] ) ) {
                throw new \InvalidArgumentException( sprintf( 'Duplicate dependency declared: %s', $dependency->moduleId()->value() ) );
            }
            if ( $dependency->moduleId()->equals( $this->id ) ) {
                throw new \InvalidArgumentException( 'Self-dependency refused' );
            }
            $seen[ $dependency->moduleId()->value() ] = true;
            $this->dependencies[] = $dependency;
        }
        if ( count( $this->dependencies ) > self::MAX_DEPENDENCIES ) {
            throw new \InvalidArgumentException( 'Too many dependencies (max ' . self::MAX_DEPENDENCIES . ')' );
        }

        $this->api        = $api;
        $this->frontend   = $frontend;
        $this->migrations = $migrations;

        // owner-consistency: metadata attached to a manifest must be owned
        // by the manifest's module id (or none set) — prevents assembled
        // metadata crossing modules.
        foreach ( [ $api, $frontend, $migrations ] as $optional ) {
            if ( $optional !== null && ! $optional->owner()->equals( $this->id ) ) {
                throw new \InvalidArgumentException( 'Metadata owner must equal the manifest module id' );
            }
        }
    }

    /**
     * @return ModuleId
     */
    public function id() {
        return $this->id;
    }

    /**
     * @return string
     */
    public function displayName() {
        return $this->displayName;
    }

    /**
     * @return ModuleVersion
     */
    public function version() {
        return $this->version;
    }

    /**
     * @return string
     */
    public function moduleType() {
        return $this->moduleType;
    }

    /**
     * @return ModuleDependency[]
     */
    public function dependencies() {
        return $this->dependencies;
    }

    /**
     * @return string
     */
    public function description() {
        return $this->description;
    }

    /**
     * @return ApiMetadata|null
     */
    public function api() {
        return $this->api;
    }

    /**
     * @return FrontendMetadata|null
     */
    public function frontend() {
        return $this->frontend;
    }

    /**
     * @return MigrationOwnership|null
     */
    public function migrations() {
        return $this->migrations;
    }
}
