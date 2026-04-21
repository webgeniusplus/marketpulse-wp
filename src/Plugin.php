<?php
namespace BizGrowHub;

if ( ! defined( 'ABSPATH' ) ) exit;

use League\Container\Container;
use League\Container\ReflectionContainer;

/**
 * Plugin bootstrap — DI container + service wiring.
 *
 * Usage:
 *   Plugin::getInstance()->boot();
 */
final class Plugin {

    /** @var self|null */
    private static $instance = null;

    /** @var Container */
    private $container;

    /**
     * Ordered list of service providers to register.
     * Each provider wires its services into the DI container
     * and calls registerHooks() on hookable services.
     *
     * @var string[]
     */
    private $providers = [
        Core\CoreProvider::class,
        Admin\AdminProvider::class,
        Tracking\TrackingProvider::class,
        Commerce\CommerceProvider::class,
        Optimization\OptimizationProvider::class,
        Health\HealthProvider::class,
        SiteAudit\SiteAuditProvider::class,
        Analytics\AnalyticsProvider::class,
        Sync\SyncProvider::class,
        Actions\ActionsProvider::class,
    ];

    private function __construct() {}

    public static function getInstance(): self {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Boot the plugin: build container, register all providers.
     */
    public function boot(): void {
        load_plugin_textdomain( 'bizgrowhub', false, dirname( plugin_basename( BIZGROWHUB_PLUGIN_FILE ) ) . '/languages' );

        $this->container = new Container();
        // Enable PSR-4 auto-wiring: resolves constructor type-hints automatically
        $this->container->delegate( new ReflectionContainer( true ) );

        // Shared singletons available across all providers
        $this->container->addShared( Options::class );

        foreach ( $this->providers as $providerClass ) {
            /** @var Core\CoreProvider $provider */
            $provider = new $providerClass( $this->container );
            $provider->register();
        }
    }

    /**
     * Resolve a service from the container (useful for testing / manual resolution).
     *
     * @param string $id
     * @return mixed
     */
    public function get( string $id ) {
        return $this->container->get( $id );
    }

    /**
     * Runs on plugin activation hook.
     */
    public static function activate(): void {
        if ( ! get_option( Config::OPT_INSTALLATION_ID ) ) {
            update_option( Config::OPT_INSTALLATION_ID, wp_generate_uuid4() );
        }
        if ( ! wp_next_scheduled( Config::CRON_HEARTBEAT ) ) {
            wp_schedule_event( time(), 'hourly', Config::CRON_HEARTBEAT );
        }
    }

    /**
     * Runs on plugin deactivation hook.
     * Clears cron and notifies the dashboard so license_activations.status → 'deactivated'.
     */
    public static function deactivate(): void {
        wp_clear_scheduled_hook( Config::CRON_HEARTBEAT );

        // Notify dashboard that this activation is no longer active
        $license_key   = get_option( Config::OPT_LICENSE_KEY, '' );
        $activation_id = get_option( Config::OPT_ACTIVATION_ID, '' );

        if ( $license_key || $activation_id ) {
            $body = array();
            if ( $activation_id ) {
                $body['activation_id'] = $activation_id;
            }
            if ( $license_key ) {
                $body['license_key'] = $license_key;
                $body['domain']      = wp_parse_url( get_site_url(), PHP_URL_HOST );
            }

            wp_remote_post( Config::API_BASE . Config::EP_LICENSE_DEACTIVATE, array(
                'timeout'  => 5,
                'blocking' => false, // fire-and-forget — don't block deactivation
                'body'     => wp_json_encode( $body ),
                'headers'  => array( 'Content-Type' => 'application/json' ),
            ) );
        }
    }
}
