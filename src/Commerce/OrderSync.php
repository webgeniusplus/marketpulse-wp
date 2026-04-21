<?php
namespace BizGrowHub\Commerce;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Options;
use BizGrowHub\Contracts\Hookable;

/**
 * Real-time order sync to BizGrowHub dashboard.
 */
class OrderSync implements Hookable {

    private Options $options;

    public function __construct( Options $options ) {
        $this->options = $options;
    }

    public function registerHooks(): void {
        if ( ! class_exists( 'WooCommerce' ) ) return;

        add_action( 'woocommerce_new_order',            [ $this, 'syncOrder' ], 20, 1 );
        add_action( 'woocommerce_order_status_changed', [ $this, 'onStatusChanged' ], 20, 4 );
        add_action( 'woocommerce_update_order',         [ $this, 'syncOrder' ], 20, 1 );
        add_action( 'woocommerce_payment_complete',     [ $this, 'syncOrder' ], 20, 1 );
    }

    public function onStatusChanged( int $orderId, string $oldStatus, string $newStatus, \WC_Order $order ): void {
        $this->syncOrder( $orderId );
    }

    public function syncOrder( int $orderId ): void {
        static $syncing = [];
        if ( isset( $syncing[ $orderId ] ) ) return;
        $syncing[ $orderId ] = true;

        $licenseKey = $this->options->getLicenseKey();
        if ( empty( $licenseKey ) ) return;

        $order = wc_get_order( $orderId );
        if ( ! $order ) return;

        wp_remote_post( Config::API_BASE . '/orders/webhook', [
            'timeout'  => 10,
            'blocking' => false,
            'headers'  => [ 'Content-Type' => 'application/json' ],
            'body'     => wp_json_encode( [
                'license_key' => $licenseKey,
                'domain'      => home_url(),
                'orders'      => [ $this->formatOrder( $order ) ],
            ] ),
        ] );

        unset( $syncing[ $orderId ] );
    }

    private function formatOrder( \WC_Order $order ): array {
        $lineItems = [];
        foreach ( $order->get_items() as $item ) {
            $product     = $item->get_product();
            $lineItems[] = [
                'name'         => $item->get_name(),
                'product_id'   => $item->get_product_id(),
                'variation_id' => $item->get_variation_id(),
                'quantity'     => $item->get_quantity(),
                'subtotal'     => $item->get_subtotal(),
                'total'        => $item->get_total(),
                'sku'          => $product ? $product->get_sku() : '',
                'price'        => $item->get_total() / max( $item->get_quantity(), 1 ),
            ];
        }

        $shippingLines = [];
        foreach ( $order->get_items( 'shipping' ) as $item ) {
            $shippingLines[] = [
                'method_id'    => $item->get_method_id(),
                'method_title' => $item->get_method_title(),
                'total'        => $item->get_total(),
            ];
        }

        $feeLines = [];
        foreach ( $order->get_items( 'fee' ) as $item ) {
            $feeLines[] = [ 'name' => $item->get_name(), 'total' => $item->get_total() ];
        }

        $couponLines = [];
        foreach ( $order->get_items( 'coupon' ) as $item ) {
            $couponLines[] = [ 'code' => $item->get_code(), 'discount' => $item->get_discount() ];
        }

        return [
            'id'                   => $order->get_id(),
            'number'               => $order->get_order_number(),
            'status'               => $order->get_status(),
            'currency'             => $order->get_currency(),
            'total'                => $order->get_total(),
            'subtotal'             => $order->get_subtotal(),
            'discount_total'       => $order->get_discount_total(),
            'shipping_total'       => $order->get_shipping_total(),
            'total_tax'            => $order->get_total_tax(),
            'payment_method'       => $order->get_payment_method(),
            'payment_method_title' => $order->get_payment_method_title(),
            'transaction_id'       => $order->get_transaction_id(),
            'customer_id'          => $order->get_customer_id(),
            'customer_note'        => $order->get_customer_note(),
            'customer_ip_address'  => $order->get_customer_ip_address(),
            'billing'  => [
                'first_name' => $order->get_billing_first_name(),
                'last_name'  => $order->get_billing_last_name(),
                'email'      => $order->get_billing_email(),
                'phone'      => $order->get_billing_phone(),
                'address_1'  => $order->get_billing_address_1(),
                'address_2'  => $order->get_billing_address_2(),
                'city'       => $order->get_billing_city(),
                'state'      => $order->get_billing_state(),
                'postcode'   => $order->get_billing_postcode(),
                'country'    => $order->get_billing_country(),
            ],
            'shipping' => [
                'first_name' => $order->get_shipping_first_name(),
                'last_name'  => $order->get_shipping_last_name(),
                'phone'      => $order->get_shipping_phone(),
                'address_1'  => $order->get_shipping_address_1(),
                'address_2'  => $order->get_shipping_address_2(),
                'city'       => $order->get_shipping_city(),
                'state'      => $order->get_shipping_state(),
                'postcode'   => $order->get_shipping_postcode(),
                'country'    => $order->get_shipping_country(),
            ],
            'line_items'     => $lineItems,
            'shipping_lines' => $shippingLines,
            'fee_lines'      => $feeLines,
            'coupon_lines'   => $couponLines,
            'date_created'   => $order->get_date_created()   ? $order->get_date_created()->format( 'c' )   : null,
            'date_modified'  => $order->get_date_modified()  ? $order->get_date_modified()->format( 'c' )  : null,
            'date_completed' => $order->get_date_completed() ? $order->get_date_completed()->format( 'c' ) : null,
            'date_paid'      => $order->get_date_paid()      ? $order->get_date_paid()->format( 'c' )      : null,
        ];
    }
}
