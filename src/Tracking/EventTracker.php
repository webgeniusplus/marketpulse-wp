<?php
namespace BizGrowHub\Tracking;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Options;
use BizGrowHub\Contracts\Hookable;
use BizGrowHub\Core\ApiClient;

class EventTracker implements Hookable {

    private ApiClient $api;
    private Options $options;
    private array $eventQueue = [];

    public function __construct( ApiClient $api, Options $options ) {
        $this->api     = $api;
        $this->options = $options;
    }

    public function registerHooks(): void {
        if ( ! $this->options->isFeatureEnabled( Config::OPT_FEAT_EVENTS ) ) {
            return;
        }

        $this->registerEventHooks();
        add_action( 'shutdown', [ $this, 'flushEvents' ] );

        if ( ! is_admin() ) {
            add_action( 'wp_footer', [ $this, 'injectTrackerScript' ], 99 );
        }
    }

    private function registerEventHooks(): void {
        add_action( 'publish_post',               [ $this, 'trackPostPublish' ], 10, 2 );
        add_action( 'post_updated',               [ $this, 'trackPostUpdate' ], 10, 3 );
        add_action( 'before_delete_post',         [ $this, 'trackPostDelete' ] );
        add_action( 'add_attachment',             [ $this, 'trackMediaUpload' ] );
        add_action( 'delete_attachment',          [ $this, 'trackMediaDelete' ] );
        add_action( 'wp_login',                   [ $this, 'trackUserLogin' ] );
        add_action( 'wp_logout',                  [ $this, 'trackUserLogout' ] );
        add_action( 'activated_plugin',           [ $this, 'trackPluginActivate' ] );
        add_action( 'deactivated_plugin',         [ $this, 'trackPluginDeactivate' ] );
        add_action( 'switch_theme',               [ $this, 'trackThemeSwitch' ] );

        if ( class_exists( 'WooCommerce' ) ) {
            add_action( 'woocommerce_new_order',          [ $this, 'trackWcOrderCreated' ] );
            add_action( 'woocommerce_order_status_changed', [ $this, 'trackWcOrderUpdated' ], 10, 3 );
        }
    }

    private function queueEvent( string $eventName, string $category, array $data = [] ): void {
        if ( ! $this->api->isActive() ) {
            return;
        }

        $this->eventQueue[] = [
            'event_name' => $eventName,
            'category'   => $category,
            'data'       => $data,
            'timestamp'  => gmdate( 'c' ),
            'ip_hash'    => md5( $this->getUserIp() ),
            'page_url'   => isset( $_SERVER['REQUEST_URI'] )
                ? home_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) )
                : '',
        ];
    }

    public function flushEvents(): void {
        if ( empty( $this->eventQueue ) ) {
            return;
        }

        $this->api->request( Config::EP_EVENTS_INGEST, [ 'events' => $this->eventQueue ] );
        $this->eventQueue = [];
    }

    // ── Event handlers ──────────────────────────────────────────────

    public function trackPostPublish( int $postId, \WP_Post $post ): void {
        $this->queueEvent( 'post_publish', 'content', [
            'post_id'    => $postId,
            'post_type'  => $post->post_type,
            'post_title' => $post->post_title,
        ] );
    }

    public function trackPostUpdate( int $postId, \WP_Post $postAfter, \WP_Post $postBefore ): void {
        if ( $postAfter->post_modified !== $postBefore->post_modified ) {
            $this->queueEvent( 'post_update', 'content', [
                'post_id'    => $postId,
                'post_type'  => $postAfter->post_type,
                'post_title' => $postAfter->post_title,
            ] );
        }
    }

    public function trackPostDelete( int $postId ): void {
        $post = get_post( $postId );
        if ( $post ) {
            $this->queueEvent( 'post_delete', 'content', [
                'post_id'    => $postId,
                'post_type'  => $post->post_type,
                'post_title' => $post->post_title,
            ] );
        }
    }

    public function trackMediaUpload( int $attachmentId ): void {
        $this->queueEvent( 'media_upload', 'media', [
            'attachment_id' => $attachmentId,
            'file_name'     => basename( get_attached_file( $attachmentId ) ),
        ] );
    }

    public function trackMediaDelete( int $attachmentId ): void {
        $this->queueEvent( 'media_delete', 'media', [ 'attachment_id' => $attachmentId ] );
    }

    public function trackUserLogin( string $userLogin ): void {
        $this->queueEvent( 'user_login', 'auth', [ 'user_login' => $userLogin ] );
    }

    public function trackUserLogout(): void {
        $this->queueEvent( 'user_logout', 'auth', [] );
    }

    public function trackPluginActivate( string $plugin ): void {
        $this->queueEvent( 'plugin_activate', 'system', [ 'plugin' => $plugin ] );
    }

    public function trackPluginDeactivate( string $plugin ): void {
        $this->queueEvent( 'plugin_deactivate', 'system', [ 'plugin' => $plugin ] );
    }

    public function trackThemeSwitch( string $newTheme ): void {
        $this->queueEvent( 'theme_switch', 'system', [ 'new_theme' => $newTheme ] );
    }

    public function trackWcOrderCreated( int $orderId ): void {
        $this->queueEvent( 'wc_order_created', 'woocommerce', [ 'order_id' => $orderId ] );
    }

    public function trackWcOrderUpdated( int $orderId, string $oldStatus, string $newStatus ): void {
        $this->queueEvent( 'wc_order_status_changed', 'woocommerce', [
            'order_id'   => $orderId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
        ] );
    }

    public function injectTrackerScript(): void {
        if ( ! $this->api->isActive() ) {
            return;
        }

        $licenseKey = $this->options->getLicenseKey();
        if ( empty( $licenseKey ) ) {
            return;
        }

        echo '<script>window.__MP={k:"' . esc_js( $licenseKey ) . '",api:"' . esc_js( Config::API_BASE ) . '/events/ingest"};</script>' . "\n";
        echo '<script src="' . esc_url( BIZGROWHUB_PLUGIN_URL . 'assets/js/tracker.js' ) . '?v=' . Config::VERSION . '" defer></script>' . "\n";
    }

    private function getUserIp(): string {
        if ( ! empty( $_SERVER['HTTP_CLIENT_IP'] ) ) {
            return sanitize_text_field( wp_unslash( $_SERVER['HTTP_CLIENT_IP'] ) );
        }
        if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            return sanitize_text_field( explode( ',', wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) )[0] );
        }
        return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0' ) );
    }
}
