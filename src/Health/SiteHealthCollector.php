<?php
namespace BizGrowHub\Health;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Options;
use BizGrowHub\Contracts\Hookable;
use BizGrowHub\Core\ApiClient;

class SiteHealthCollector implements Hookable {

    private ApiClient $api;
    private Options $options;

    public function __construct( ApiClient $api, Options $options ) {
        $this->api     = $api;
        $this->options = $options;
    }

    public function registerHooks(): void {
        add_action( Config::CRON_HEARTBEAT, [ $this, 'syncSiteHealth' ] );
    }

    public function syncSiteHealth(): void {
        if ( ! $this->options->isFeatureEnabled( Config::OPT_FEAT_HEALTH ) ) return;
        if ( ! $this->api->isActive() ) return;

        $this->api->request( Config::EP_SITE_HEALTH, [
            'health' => $this->collectSiteHealth(),
        ] );
    }

    private function collectSiteHealth(): array {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $allPlugins    = get_plugins();
        $activePlugins = get_option( 'active_plugins', [] );

        $pluginList = [];
        foreach ( $allPlugins as $pluginFile => $pluginData ) {
            $pluginList[] = [
                'name'    => $pluginData['Name'],
                'version' => $pluginData['Version'],
                'active'  => in_array( $pluginFile, $activePlugins, true ),
            ];
        }

        return [
            'wp_version'           => get_bloginfo( 'version' ),
            'php_version'          => phpversion(),
            'active_theme'         => wp_get_theme()->get( 'Name' ),
            'active_plugins_count' => count( $activePlugins ),
            'total_plugins_count'  => count( $allPlugins ),
            'cron_status'          => $this->checkCronStatus() ? 'ok' : 'disabled',
            'rest_api_status'      => $this->checkRestApiStatus() ? 'ok' : 'error',
            'ssl_present'          => is_ssl(),
            'debug_mode'           => defined( 'WP_DEBUG' ) && WP_DEBUG,
            'memory_limit'         => ini_get( 'memory_limit' ),
            'permalink_structure'  => get_option( 'permalink_structure' ),
            'indexing_discouraged' => ! (bool) get_option( 'blog_public' ),
            'woocommerce_active'   => class_exists( 'WooCommerce' ),
            'plugin_list'          => $pluginList,
        ];
    }

    private function checkCronStatus(): bool {
        return ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );
    }

    private function checkRestApiStatus(): bool {
        $response = wp_remote_get( rest_url() );
        return ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) === 200;
    }
}
