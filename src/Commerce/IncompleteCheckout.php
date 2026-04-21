<?php
namespace BizGrowHub\Commerce;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Options;
use BizGrowHub\Contracts\Hookable;

class IncompleteCheckout implements Hookable {

    private Options $options;

    public function __construct( Options $options ) {
        $this->options = $options;
    }

    public function registerHooks(): void {
        if ( empty( $this->options->getLicenseKey() ) ) return;
        if ( ! class_exists( 'WooCommerce' ) ) return;

        add_action( 'wp_enqueue_scripts',                   [ $this, 'enqueueCheckoutScript' ] );
        add_action( 'wp_ajax_ih_capture_checkout',          [ $this, 'handleCapture' ] );
        add_action( 'wp_ajax_nopriv_ih_capture_checkout',   [ $this, 'handleCapture' ] );
        add_action( 'woocommerce_checkout_order_processed', [ $this, 'handleOrderCompleted' ], 10, 3 );
        add_action( 'woocommerce_order_status_changed',     [ $this, 'handleStatusChange' ], 10, 4 );
    }

    public function enqueueCheckoutScript(): void {
        if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) return;

        $jsPath = BIZGROWHUB_PLUGIN_DIR . 'assets/js/incomplete-checkout.js';
        if ( ! file_exists( $jsPath ) ) return;

        wp_enqueue_script(
            'ih-incomplete-checkout',
            BIZGROWHUB_PLUGIN_URL . 'assets/js/incomplete-checkout.js',
            [ 'jquery' ],
            filemtime( $jsPath ),
            true
        );

        wp_localize_script( 'ih-incomplete-checkout', 'ihCheckout', [
            'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
            'nonce'     => wp_create_nonce( 'ih_checkout_nonce' ),
            'sessionId' => $this->getSessionId(),
        ] );
    }

    public function handleCapture(): void {
        check_ajax_referer( 'ih_checkout_nonce', 'nonce' );

        $phone = sanitize_text_field( $_POST['billing_phone'] ?? '' );
        $email = sanitize_email( $_POST['billing_email'] ?? '' );

        if ( empty( $phone ) && empty( $email ) ) {
            wp_send_json_error( 'No contact info' );
            return;
        }

        $checkout = [
            'billing_first_name' => sanitize_text_field( $_POST['billing_first_name'] ?? '' ),
            'billing_last_name'  => sanitize_text_field( $_POST['billing_last_name'] ?? '' ),
            'billing_phone'      => $phone,
            'billing_email'      => $email,
            'billing_address'    => sanitize_text_field( trim( ( $_POST['billing_address_1'] ?? '' ) . ' ' . ( $_POST['billing_address_2'] ?? '' ) ) ),
            'billing_city'       => sanitize_text_field( $_POST['billing_city'] ?? '' ),
            'ip_address'         => class_exists( 'WC_Geolocation' ) ? \WC_Geolocation::get_ip_address() : ( $_SERVER['REMOTE_ADDR'] ?? '' ),
            'session_id'         => sanitize_text_field( $_POST['session_id'] ?? '' ),
            'cart_items'         => $this->getCartItems(),
            'cart_total'         => WC()->cart ? WC()->cart->get_total( 'edit' ) : 0,
            'custom_fields'      => $this->getCustomFields(),
        ];

        $this->sendToApi( 'autosave', $checkout );
        wp_send_json_success( [ 'captured' => true ] );
    }

    public function handleOrderCompleted( int $orderId, array $postedData, \WC_Order $order ): void {
        $this->sendToApi( 'converted', null, [
            'wc_order_id'   => $orderId,
            'billing_phone' => $order->get_billing_phone(),
            'billing_email' => $order->get_billing_email(),
        ] );
    }

    public function handleStatusChange( int $orderId, string $oldStatus, string $newStatus, \WC_Order $order ): void {
        $convertStatuses = [ 'processing', 'completed', 'on-hold' ];
        $ignoreFrom      = [ 'processing', 'completed', 'on-hold', 'shipped' ];

        if ( in_array( $newStatus, $convertStatuses, true ) && ! in_array( $oldStatus, $ignoreFrom, true ) ) {
            $this->sendToApi( 'converted', null, [
                'wc_order_id'   => $orderId,
                'billing_phone' => $order->get_billing_phone(),
                'billing_email' => $order->get_billing_email(),
            ] );
        }
    }

    private function getCartItems(): array {
        $items = [];
        if ( ! WC()->cart ) return $items;

        foreach ( WC()->cart->get_cart() as $item ) {
            $product = $item['data'];
            $items[] = [
                'product_id' => $item['product_id'],
                'name'       => $product ? $product->get_name() : '',
                'quantity'   => $item['quantity'],
                'total'      => $item['line_total'],
                'sku'        => $product ? $product->get_sku() : '',
            ];
        }

        return $items;
    }

    private function getCustomFields(): array {
        $standard = [
            'billing_first_name', 'billing_last_name', 'billing_company',
            'billing_address_1', 'billing_address_2', 'billing_city',
            'billing_state', 'billing_postcode', 'billing_country',
            'billing_phone', 'billing_email', 'action', 'nonce', 'session_id',
        ];
        $custom = [];
        foreach ( $_POST as $key => $value ) {
            if ( strpos( $key, 'billing_' ) === 0 && ! in_array( $key, $standard, true ) ) {
                $custom[ $key ] = sanitize_text_field( $value );
            }
        }
        return $custom;
    }

    private function getSessionId(): string {
        if ( isset( $_COOKIE['ih_checkout_session'] ) ) {
            return sanitize_text_field( $_COOKIE['ih_checkout_session'] );
        }
        return function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'sess_', true );
    }

    private function sendToApi( string $action, ?array $checkout = null, array $extra = [] ): void {
        $licenseKey = $this->options->getLicenseKey();
        $apiBase    = Config::API_BASE;

        if ( empty( $licenseKey ) || empty( $apiBase ) ) return;

        $body = array_merge( [
            'license_key' => $licenseKey,
            'domain'      => wp_parse_url( home_url(), PHP_URL_HOST ),
            'action'      => $action,
        ], $extra );

        if ( $checkout ) {
            $body['checkout'] = $checkout;
        }

        wp_remote_post( rtrim( $apiBase, '/' ) . Config::EP_INCOMPLETE_CHECKOUT, [
            'body'      => wp_json_encode( $body ),
            'headers'   => [ 'Content-Type' => 'application/json' ],
            'timeout'   => 8,
            'blocking'  => false,
            'sslverify' => false,
        ] );
    }
}
