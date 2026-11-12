<?php
/**
 * Module dependency value object (Phase 4.4).
 *
 * One explicit dependency declaration: another module's id plus its
 * compatibility requirement. Purely a record — duplicate-dependency and
 * self-dependency refusal lives at the containing level
 * (ModuleManifest::constructor\Validation), where the whole dependency
 * list and the owning id are known.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

final class ModuleDependency {

    /**
     * @var ModuleId
     */
    private $moduleId;

    /**
     * @var ModuleVersionConstraint
     */
    private $constraint;

    /**
     * @param string|ModuleId               $moduleId
     * @param string|ModuleVersionConstraint $constraint
     */
    public function __construct( $moduleId, $constraint ) {
        $this->moduleId   = $moduleId instanceof ModuleId ? $moduleId : new ModuleId( $moduleId );
        $this->constraint = $constraint instanceof ModuleVersionConstraint
            ? $constraint : new ModuleVersionConstraint( $constraint );
    }

    /**
     * @return ModuleId
     */
    public function moduleId() {
        return $this->moduleId;
    }

    /**
     * @return ModuleVersionConstraint
     */
    public function constraint() {
        return $this->constraint;
    }
}
