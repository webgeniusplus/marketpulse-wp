<?php
namespace BizGrowHub\Core;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Options;

/**
 * License lifecycle: activate, deactivate, validate, heartbeat.
 * Also syncs remote_config (woo_guard settings, etc.) from heartbeat response.
 */
class LicenseManager {

    /** @var ApiClient */
    private $api;

    /** @var Options */
    private $options;

    public function __construct( ApiClient $api, Options $options ) {
        $this->api     = $api;
        $this->options = $options;
    }

    /**
     * Activate a license key for this site.
     *
     * @param string $licenseKey Raw license key
     * @return array|\WP_Error
     */
    public function activate( string $licenseKey ) {
        $licenseKey = sanitize_text_field( $licenseKey );

        $data = [
            'license_key'     => $licenseKey,
            'domain'          => $this->api->getDomain(),
            'site_url'        => get_site_url(),
            'home_url'        => get_home_url(),
            'wp_version'      => get_bloginfo( 'version' ),
            'plugin_version'  => Config::VERSION,
            'php_version'     => phpversion(),
            'installation_id' => $this->options->get( Config::OPT_INSTALLATION_ID, '' ),
        ];

        $response = $this->api->request( Config::EP_LICENSE_ACTIVATE, $data );

        if ( ! is_wp_error( $response ) ) {
            $this->options->set( Config::OPT_LICENSE_KEY, $licenseKey );
            $this->options->set( Config::OPT_LICENSE_STATUS, 'active' );
            $this->options->set( Config::OPT_ACTIVATION_DATA, $data );
            $this->options->set( Config::OPT_LAST_HEARTBEAT, current_time( 'timestamp' ) );

            if ( ! empty( $response['project_id'] ) )    $this->options->set( Config::OPT_PROJECT_ID, $response['project_id'] );
            if ( ! empty( $response['project_name'] ) )  $this->options->set( Config::OPT_PROJECT_NAME, $response['project_name'] );
            if ( ! empty( $response['activation_id'] ) ) $this->options->set( Config::OPT_ACTIVATION_ID, $response['activation_id'] );
            if ( isset( $response['features'] ) )        $this->options->set( Config::OPT_FEATURES, $response['features'] );
            if ( isset( $response['heartbeat_interval'] ) ) $this->options->set( 'BIZGROWHUB_heartbeat_interval', $response['heartbeat_interval'] );
            if ( isset( $response['remote_config'] ) )   $this->options->set( Config::OPT_REMOTE_CONFIG, $response['remote_config'] );
        }

        return $response;
    }

    /**
     * Deactivate the current license.
     *
     * @return array|\WP_Error
     */
    public function deactivate() {
        $data = [
            'license_key'   => $this->options->getLicenseKey(),
            'domain'        => $this->api->getDomain(),
            'activation_id' => $this->options->get( Config::OPT_ACTIVATION_ID, null ),
        ];

        // Best-effort: notify the server (ignore errors — we always deactivate locally)
        $this->api->request( Config::EP_LICENSE_DEACTIVATE, $data );

        // Always clear local state regardless of server response
        $this->options->delete( Config::OPT_LICENSE_KEY );
        $this->options->set( Config::OPT_LICENSE_STATUS, 'inactive' );
        $this->options->delete( Config::OPT_ACTIVATION_DATA );
        $this->options->delete( Config::OPT_PROJECT_ID );
        $this->options->delete( Config::OPT_PROJECT_NAME );
        $this->options->delete( Config::OPT_ACTIVATION_ID );
        $this->options->delete( Config::OPT_FEATURES );
        $this->options->delete( Config::OPT_REMOTE_CONFIG );
        delete_option( 'BIZGROWHUB_heartbeat_interval' );

        return [ 'success' => true ];
    }

    /**
     * Validate a license key without persisting anything.
     *
     * @param string $licenseKey
     * @return array|\WP_Error
     */
    public function validate( string $licenseKey ) {
        return $this->api->request( Config::EP_LICENSE_VALIDATE, [
            'license_key' => sanitize_text_field( $licenseKey ),
            'domain'      => $this->api->getDomain(),
        ] );
    }

    /**
     * Send hourly heartbeat to keep the activation alive.
     * Also receives remote_config updates (e.g. WooGuard settings).
     *
     * @return array|\WP_Error
     */
    public function heartbeat() {
        $data = [
            'license_key'     => $this->options->getLicenseKey(),
            'site_url'        => get_site_url(),
            'home_url'        => get_home_url(),
            'domain'          => $this->api->getDomain(),
            'plugin_version'  => Config::VERSION,
            'wp_version'      => get_bloginfo( 'version' ),
            'php_version'     => phpversion(),
            'installation_id' => $this->options->get( Config::OPT_INSTALLATION_ID, '' ),
        ];

        $response = $this->api->request( Config::EP_LICENSE_HEARTBEAT, $data );

        if ( ! is_wp_error( $response ) ) {
            $this->options->set( Config::OPT_LAST_HEARTBEAT, current_time( 'timestamp' ) );

            if ( isset( $response['installed_addons'] ) && is_array( $response['installed_addons'] ) ) {
                $this->options->set( Config::OPT_INSTALLED_ADDONS, $response['installed_addons'] );
            }

            if ( isset( $response['remote_config'] ) && is_array( $response['remote_config'] ) ) {
                error_log( 'bizgrowhub: Heartbeat received remote_config: ' . print_r( $response['remote_config'], true ) );
                $this->options->set( Config::OPT_REMOTE_CONFIG, $response['remote_config'] );

                // Directly sync woo_guard without waiting for update_option hook
                if ( isset( $response['remote_config']['woo_guard'] ) ) {
                    \BizGrowHub\Commerce\WooGuard::syncFromRemoteConfig( $response['remote_config']['woo_guard'] );
                    error_log( 'bizgrowhub: WooGuard synced from heartbeat. Enabled=' . var_export( get_option( 'BIZGROWHUB_wg_enabled' ), true ) );
                }
            }
        }

        return $response;
    }

    /**
     * Return the normalised domain for the current site.
     */
    public function getDomain(): string {
        return $this->api->getDomain();
    }

    public function getStatus(): string {
        return $this->options->getLicenseStatus();
    }

    public function getLastHeartbeat(): int {
        return (int) $this->options->get( Config::OPT_LAST_HEARTBEAT, 0 );
    }
}
