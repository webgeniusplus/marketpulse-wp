<?php
namespace BizGrowHub;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Fluent wrapper around WordPress get_option / update_option / delete_option.
 * Injected as a dependency into all classes that need persistent storage.
 */
class Options {

    /**
     * Get an option value.
     *
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    public function get( string $key, $default = false ) {
        return get_option( $key, $default );
    }

    /**
     * Update (or create) an option value.
     *
     * @param string $key
     * @param mixed  $value
     * @return bool
     */
    public function set( string $key, $value ): bool {
        return (bool) update_option( $key, $value, false );
    }

    /**
     * Delete an option.
     *
     * @param string $key
     * @return bool
     */
    public function delete( string $key ): bool {
        return delete_option( $key );
    }

    /**
     * Check if a feature flag is enabled ('1' = on, anything else = off).
     *
     * @param string $key     Option key
     * @param bool   $default Default when option does not exist
     * @return bool
     */
    public function isFeatureEnabled( string $key, bool $default = true ): bool {
        return get_option( $key, $default ? '1' : '0' ) === '1';
    }

    /* ── Convenience helpers ─────────────────────────────── */

    public function getLicenseKey(): string {
        return (string) $this->get( Config::OPT_LICENSE_KEY, '' );
    }

    public function getLicenseStatus(): string {
        return (string) $this->get( Config::OPT_LICENSE_STATUS, 'inactive' );
    }

    public function isLicenseActive(): bool {
        return ! empty( $this->getLicenseKey() ) && $this->getLicenseStatus() === 'active';
    }
}
