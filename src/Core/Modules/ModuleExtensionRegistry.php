<?php
/**
 * Module Manager-internal extension-point registry (Phase 4.5).
 *
 * Holds ONE entry per extension-point name across all modules: names are
 * globally unique (ModuleId-shaped), conflicts are refused at registration
 * time (identical name claimed twice = refused, even re-claiming by the
 * same module). Entries are immutable once accepted — no update/remove.
 * Lookup is value-free; the CALLING module must do its own authorization
 * before invoking a hook (extension points are service hooks, not
 * authority).
 *
 * @package SMA\Core\Modules
 */

namespace SMA\Core\Modules;

final class ModuleExtensionRegistry {

    /**
     * @var array<string, array{owner: string, callable: callable, module: string}> name => entry
     */
    private $points = [];

    /**
     * @var string[] Accepted names in acceptance order.
     */
    private $order = [];

    /**
     * Claim one extension-point name for a module.
     *
     * @param string   $name        ModuleId-shaped name.
     * @param string   $moduleOwner Owner short name of the claiming module.
     * @param string   $moduleId    Full module id (attribution).
     * @param callable $callable
     * @return bool true=accepted, false=conflict (duplicate name).
     */
    public function claim( $name, $moduleOwner, $moduleId, $callable ) {
        if ( isset( $this->points[ $name ] ) ) {
            return false;
        }
        $this->points[ $name ] = [
            'owner'    => (string) $moduleOwner,
            'module'   => (string) $moduleId,
            'callable' => $callable,
        ];
        $this->order[] = $name;

        return true;
    }

    /**
     * @param string $name
     * @return bool
     */
    public function has( $name ) {
        return isset( $this->points[ $name ] );
    }

    /**
     * @param string $name
     * @return array{owner, module, callable}|null
     */
    public function entry( $name ) {
        return isset( $this->points[ $name ] ) ? $this->points[ $name ] : null;
    }

    /**
     * Extension points owned by one module owner short name.
     *
     * @param string $moduleOwner
     * @return string[] names in claim order
     */
    public function namesForOwner( $moduleOwner ) {
        $out = [];
        foreach ( $this->order as $name ) {
            if ( $this->points[ $name ]['owner'] === $moduleOwner ) {
                $out[] = $name;
            }
        }

        return $out;
    }
}
