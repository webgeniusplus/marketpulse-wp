<?php
namespace BizGrowHub\Contracts;

/**
 * Interface for all classes that register WordPress hooks.
 * Each module's hookable services implement this interface.
 * The Plugin bootstrapper calls registerHooks() after DI container is built.
 */
interface Hookable {

    /**
     * Register all WordPress hooks (add_action, add_filter).
     * Called once during plugin boot.
     */
    public function registerHooks(): void;
}
