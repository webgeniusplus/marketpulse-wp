<?php
namespace BizGrowHub\Tracking;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Options;
use BizGrowHub\Contracts\Hookable;
use BizGrowHub\Core\ApiClient;

class ActivityLogger implements Hookable {

    private ApiClient $api;
    private Options $options;
    private array $logQueue = [];

    public function __construct( ApiClient $api, Options $options ) {
        $this->api     = $api;
        $this->options = $options;
    }

    public function registerHooks(): void {
        if ( ! $this->options->isFeatureEnabled( Config::OPT_FEAT_ACTIVITY ) ) {
            return;
        }

        $this->registerLogHooks();
        add_action( 'shutdown', [ $this, 'flushLogs' ] );
    }

    private function registerLogHooks(): void {
        add_action( 'wp_login',            [ $this, 'logUserLogin' ] );
        add_action( 'user_register',       [ $this, 'logUserCreate' ] );
        add_action( 'profile_update',      [ $this, 'logUserUpdate' ] );
        add_action( 'delete_user',         [ $this, 'logUserDelete' ] );
        add_action( 'post_updated',        [ $this, 'logPostUpdate' ], 10, 3 );
        add_action( 'add_attachment',      [ $this, 'logMediaUpload' ] );
        add_action( 'delete_attachment',   [ $this, 'logMediaDelete' ] );
        add_action( 'activated_plugin',    [ $this, 'logPluginActivate' ] );
        add_action( 'deactivated_plugin',  [ $this, 'logPluginDeactivate' ] );
        add_action( 'switch_theme',        [ $this, 'logThemeSwitch' ] );
        add_action( 'update_option',       [ $this, 'logOptionUpdate' ], 10, 3 );

        if ( class_exists( 'WooCommerce' ) ) {
            add_action( 'woocommerce_new_order',            [ $this, 'logWcOrderCreate' ] );
            add_action( 'woocommerce_order_status_changed', [ $this, 'logWcOrderUpdate' ], 10, 3 );
            add_action( 'woocommerce_new_product',          [ $this, 'logWcProductCreate' ] );
            add_action( 'woocommerce_update_product',       [ $this, 'logWcProductUpdate' ] );
        }
    }

    private function queueLog(
        string $actionType,
        string $objectType,
        int $objectId,
        string $objectName,
        array $details = [],
        string $severity = 'info'
    ): void {
        if ( ! $this->api->isActive() ) {
            return;
        }

        $currentUser = wp_get_current_user();

        $this->logQueue[] = [
            'action_type' => $actionType,
            'object_type' => $objectType,
            'object_id'   => (string) $objectId,
            'object_name' => $objectName,
            'user_login'  => $currentUser->user_login ?? '',
            'user_role'   => ! empty( $currentUser->roles ) ? $currentUser->roles[0] : '',
            'details'     => $details,
            'severity'    => $severity,
            'ip_address'  => $this->getUserIp(),
        ];
    }

    public function flushLogs(): void {
        if ( empty( $this->logQueue ) ) {
            return;
        }

        $this->api->request( Config::EP_ACTIVITY_LOGS, [ 'logs' => $this->logQueue ] );
        $this->logQueue = [];
    }

    // ── Log handlers ─────────────────────────────────────────────

    public function logUserLogin( string $userLogin ): void {
        $this->queueLog( 'user_login', 'user', 0, $userLogin );
    }

    public function logUserCreate( int $userId ): void {
        $user = get_userdata( $userId );
        if ( $user ) {
            $this->queueLog( 'user_created', 'user', $userId, $user->user_login, [
                'user_email' => $user->user_email,
            ] );
        }
    }

    public function logUserUpdate( int $userId ): void {
        $user = get_userdata( $userId );
        if ( $user ) {
            $this->queueLog( 'user_updated', 'user', $userId, $user->user_login );
        }
    }

    public function logUserDelete( int $userId ): void {
        $this->queueLog( 'user_deleted', 'user', $userId, '' );
    }

    public function logPostUpdate( int $postId, \WP_Post $postAfter, \WP_Post $postBefore ): void {
        if ( $postAfter->post_modified !== $postBefore->post_modified ) {
            $this->queueLog( 'post_updated', $postAfter->post_type, $postId, $postAfter->post_title, [
                'post_status' => $postAfter->post_status,
            ] );
        }
    }

    public function logMediaUpload( int $attachmentId ): void {
        $this->queueLog( 'media_uploaded', 'attachment', $attachmentId, basename( get_attached_file( $attachmentId ) ) );
    }

    public function logMediaDelete( int $attachmentId ): void {
        $this->queueLog( 'media_deleted', 'attachment', $attachmentId, '' );
    }

    public function logPluginActivate( string $plugin ): void {
        $this->queueLog( 'plugin_activated', 'plugin', 0, $plugin, [], 'warning' );
    }

    public function logPluginDeactivate( string $plugin ): void {
        $this->queueLog( 'plugin_deactivated', 'plugin', 0, $plugin, [], 'warning' );
    }

    public function logThemeSwitch( string $newTheme ): void {
        $this->queueLog( 'theme_switched', 'theme', 0, $newTheme, [], 'warning' );
    }

    public function logOptionUpdate( string $option, $oldValue, $newValue ): void {
        $importantOptions = [ 'siteurl', 'home', 'blogname', 'admin_email' ];
        if ( in_array( $option, $importantOptions, true ) ) {
            $this->queueLog( 'option_updated', 'option', 0, $option, [
                'old_value' => is_scalar( $oldValue ) ? $oldValue : wp_json_encode( $oldValue ),
                'new_value' => is_scalar( $newValue ) ? $newValue : wp_json_encode( $newValue ),
            ], 'warning' );
        }
    }

    public function logWcOrderCreate( int $orderId ): void {
        $this->queueLog( 'wc_order_created', 'shop_order', $orderId, "Order #{$orderId}" );
    }

    public function logWcOrderUpdate( int $orderId, string $oldStatus, string $newStatus ): void {
        $this->queueLog( 'wc_order_status_changed', 'shop_order', $orderId, "Order #{$orderId}", [
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
        ] );
    }

    public function logWcProductCreate( int $productId ): void {
        $product = get_post( $productId );
        $this->queueLog( 'wc_product_created', 'product', $productId, $product ? $product->post_title : '' );
    }

    public function logWcProductUpdate( int $productId ): void {
        $product = get_post( $productId );
        $this->queueLog( 'wc_product_updated', 'product', $productId, $product ? $product->post_title : '' );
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
