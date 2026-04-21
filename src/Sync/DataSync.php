<?php
namespace BizGrowHub\Sync;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Options;
use BizGrowHub\Contracts\Hookable;

/**
 * Data Sync — REST endpoints for fetching WooCommerce products, orders, customers.
 */
class DataSync implements Hookable {

    private Options $options;

    public function __construct( Options $options ) {
        $this->options = $options;
    }

    public function registerHooks(): void {
        add_action( 'rest_api_init', [ $this, 'registerRoutes' ] );
    }

    public function registerRoutes(): void {
        $ns = 'bizgrowhub/v1';

        register_rest_route( $ns, '/sync/products', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'getProducts' ],
            'permission_callback' => [ $this, 'checkAuth' ],
        ] );
        register_rest_route( $ns, '/sync/orders', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'getOrders' ],
            'permission_callback' => [ $this, 'checkAuth' ],
        ] );
        register_rest_route( $ns, '/sync/customers', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'getCustomers' ],
            'permission_callback' => [ $this, 'checkAuth' ],
        ] );
    }

    public function checkAuth( \WP_REST_Request $request ) {
        if ( current_user_can( 'manage_options' ) ) return true;

        $storedKey = $this->options->getLicenseKey();
        if ( empty( $storedKey ) ) return false;

        $key = $request->get_header( 'X-License-Key' ) ?: $request->get_param( 'license_key' );
        if ( $key && $key === $storedKey ) {
            return $this->options->isLicenseActive();
        }

        $hash = $request->get_header( 'X-Dashboard-Key-Hash' );
        if ( $hash && hash_equals( hash( 'sha256', $storedKey ), $hash ) ) {
            return $this->options->isLicenseActive();
        }

        return false;
    }

    public function getProducts( \WP_REST_Request $request ): \WP_REST_Response {
        if ( ! class_exists( 'WooCommerce' ) ) {
            return new \WP_REST_Response( [ 'error' => 'WooCommerce not active' ], 400 );
        }

        $page    = max( 1, (int) $request->get_param( 'page' ) ?: 1 );
        $perPage = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ?: 50 ) );
        $status  = $request->get_param( 'status' ) ?: 'any';
        $search  = $request->get_param( 'search' ) ?: '';

        $args = [ 'limit' => $perPage, 'page' => $page, 'status' => $status, 'orderby' => 'date', 'order' => 'DESC' ];
        if ( $search ) $args['s'] = $search;

        $products   = wc_get_products( $args );
        $countArgs  = array_merge( $args, [ 'limit' => -1, 'return' => 'ids' ] );
        $total      = count( wc_get_products( $countArgs ) );

        $items = [];
        foreach ( $products as $product ) {
            $images = [];
            foreach ( $product->get_gallery_image_ids() as $imgId ) {
                $src = wp_get_attachment_url( $imgId );
                if ( $src ) $images[] = [ 'src' => $src, 'alt' => get_post_meta( $imgId, '_wp_attachment_image_alt', true ) ];
            }
            $mainImgId = $product->get_image_id();
            if ( $mainImgId ) {
                $src = wp_get_attachment_url( $mainImgId );
                if ( $src ) array_unshift( $images, [ 'src' => $src, 'alt' => get_post_meta( $mainImgId, '_wp_attachment_image_alt', true ) ] );
            }

            $cats = [];
            foreach ( $product->get_category_ids() as $catId ) {
                $term = get_term( $catId, 'product_cat' );
                if ( $term && ! is_wp_error( $term ) ) $cats[] = [ 'id' => $catId, 'name' => $term->name, 'slug' => $term->slug ];
            }

            $tags = [];
            foreach ( $product->get_tag_ids() as $tagId ) {
                $term = get_term( $tagId, 'product_tag' );
                if ( $term && ! is_wp_error( $term ) ) $tags[] = [ 'id' => $tagId, 'name' => $term->name ];
            }

            // Whitelisted custom meta — skip WC's internal _* keys, but keep
            // anything a third-party plugin adds (eg. _yoast_*, custom fields).
            $metaData = [];
            foreach ( $product->get_meta_data() as $m ) {
                $key = $m->key;
                if ( $key && ( $key[0] !== '_' || strpos( $key, '_yoast' ) === 0 ) ) {
                    $metaData[ $key ] = $m->value;
                }
            }

            // Downloadable file list (id + name + url for each).
            $downloads = [];
            if ( $product->is_downloadable() ) {
                foreach ( $product->get_downloads() as $download ) {
                    $downloads[] = [
                        'id'   => $download->get_id(),
                        'name' => $download->get_name(),
                        'file' => $download->get_file(),
                    ];
                }
            }

            $items[] = [
                'id'                => $product->get_id(),
                'parent_id'         => $product->get_parent_id(),
                'name'              => $product->get_name(),
                'slug'              => $product->get_slug(),
                'sku'               => $product->get_sku(),
                'type'              => $product->get_type(),
                'status'            => $product->get_status(),
                'menu_order'        => $product->get_menu_order(),
                'price'             => $product->get_price(),
                'regular_price'     => $product->get_regular_price(),
                'sale_price'        => $product->get_sale_price(),
                'date_on_sale_from' => $product->get_date_on_sale_from() ? $product->get_date_on_sale_from()->format( 'c' ) : null,
                'date_on_sale_to'   => $product->get_date_on_sale_to()   ? $product->get_date_on_sale_to()->format( 'c' )   : null,
                'stock_quantity'    => $product->get_stock_quantity(),
                'stock_status'      => $product->get_stock_status(),
                'manage_stock'      => $product->get_manage_stock(),
                'backorders'        => $product->get_backorders(),
                'sold_individually' => $product->is_sold_individually(),
                'low_stock_amount'  => $product->get_low_stock_amount(),
                'categories'        => $cats,
                'tags'              => $tags,
                'images'            => $images,
                'short_description' => $product->get_short_description(),
                'description'       => $product->get_description(),
                'weight'            => $product->get_weight(),
                'dimensions'        => [ 'length' => $product->get_length(), 'width' => $product->get_width(), 'height' => $product->get_height() ],
                'shipping_class'    => $product->get_shipping_class(),
                'shipping_class_id' => $product->get_shipping_class_id(),
                'tax_status'        => $product->get_tax_status(),
                'tax_class'         => $product->get_tax_class(),
                'virtual'           => $product->is_virtual(),
                'downloadable'      => $product->is_downloadable(),
                'downloads'         => $downloads,
                'download_limit'    => $product->get_download_limit(),
                'download_expiry'   => $product->get_download_expiry(),
                'external_url'      => is_callable( [ $product, 'get_product_url' ] ) ? $product->get_product_url() : '',
                'button_text'       => is_callable( [ $product, 'get_button_text' ] )  ? $product->get_button_text()  : '',
                'cross_sell_ids'    => $product->get_cross_sell_ids(),
                'upsell_ids'        => $product->get_upsell_ids(),
                'purchase_note'     => $product->get_purchase_note(),
                'reviews_allowed'   => $product->get_reviews_allowed(),
                'total_sales'       => (int)   $product->get_total_sales(),
                'average_rating'    => (float) $product->get_average_rating(),
                'rating_count'      => (int)   $product->get_rating_count(),
                'featured'          => $product->get_featured(),
                'on_sale'           => $product->is_on_sale(),
                'permalink'         => $product->get_permalink(),
                'attributes'        => $this->getProductAttributes( $product ),
                'variations'        => $this->getProductVariations( $product ),
                'meta_data'         => $metaData,
                'date_created'      => $product->get_date_created()  ? $product->get_date_created()->format( 'c' )  : null,
                'date_modified'     => $product->get_date_modified() ? $product->get_date_modified()->format( 'c' ) : null,
            ];
        }

        return new \WP_REST_Response( [ 'products' => $items, 'total' => $total, 'page' => $page, 'pages' => ceil( $total / $perPage ) ] );
    }

    public function getOrders( \WP_REST_Request $request ): \WP_REST_Response {
        if ( ! class_exists( 'WooCommerce' ) ) {
            return new \WP_REST_Response( [ 'error' => 'WooCommerce not active' ], 400 );
        }

        $page    = max( 1, (int) $request->get_param( 'page' ) ?: 1 );
        $perPage = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ?: 50 ) );
        $status  = $request->get_param( 'status' ) ?: 'any';

        $args      = [ 'limit' => $perPage, 'page' => $page, 'status' => $status, 'orderby' => 'date', 'order' => 'DESC' ];
        $orders    = wc_get_orders( $args );
        $countArgs = array_merge( $args, [ 'limit' => -1, 'return' => 'ids' ] );
        $total     = count( wc_get_orders( $countArgs ) );

        $items = [];
        foreach ( $orders as $order ) {
            $lineItems = [];
            foreach ( $order->get_items() as $item ) {
                $lineItems[] = [
                    'product_id' => $item->get_product_id(),
                    'name'       => $item->get_name(),
                    'quantity'   => $item->get_quantity(),
                    'total'      => $item->get_total(),
                    'sku'        => $item->get_product() ? $item->get_product()->get_sku() : '',
                ];
            }

            $items[] = [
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
                'billing'              => $order->get_address( 'billing' ),
                'shipping'             => $order->get_address( 'shipping' ),
                'line_items'           => $lineItems,
                'customer_note'        => $order->get_customer_note(),
                'customer_ip_address'  => $order->get_customer_ip_address(),
                'date_created'         => $order->get_date_created()   ? $order->get_date_created()->format( 'c' )   : null,
                'date_modified'        => $order->get_date_modified()  ? $order->get_date_modified()->format( 'c' )  : null,
                'date_completed'       => $order->get_date_completed() ? $order->get_date_completed()->format( 'c' ) : null,
                'date_paid'            => $order->get_date_paid()      ? $order->get_date_paid()->format( 'c' )      : null,
            ];
        }

        return new \WP_REST_Response( [ 'orders' => $items, 'total' => $total, 'page' => $page, 'pages' => ceil( $total / $perPage ) ] );
    }

    public function getCustomers( \WP_REST_Request $request ): \WP_REST_Response {
        $page    = max( 1, (int) $request->get_param( 'page' ) ?: 1 );
        $perPage = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ?: 50 ) );

        $query = new \WP_User_Query( [
            'role'    => 'customer',
            'number'  => $perPage,
            'paged'   => $page,
            'orderby' => 'registered',
            'order'   => 'DESC',
        ] );

        $total = $query->get_total();
        $items = [];

        foreach ( $query->get_results() as $user ) {
            $customer = new \WC_Customer( $user->ID );
            $items[]  = [
                'id'           => $user->ID,
                'email'        => $user->user_email,
                'first_name'   => $customer->get_first_name(),
                'last_name'    => $customer->get_last_name(),
                'username'     => $user->user_login,
                'role'         => 'customer',
                'phone'        => $customer->get_billing_phone(),
                'company'      => $customer->get_billing_company(),
                'avatar_url'   => get_avatar_url( $user->ID ),
                'billing'      => $customer->get_billing(),
                'shipping'     => $customer->get_shipping(),
                'total_spent'  => (float) $customer->get_total_spent(),
                'orders_count' => (int)   $customer->get_order_count(),
                'date_created' => $user->user_registered,
            ];
        }

        return new \WP_REST_Response( [ 'customers' => $items, 'total' => $total, 'page' => $page, 'pages' => ceil( $total / $perPage ) ] );
    }

    private function getProductAttributes( \WC_Product $product ): array {
        $attrs = [];
        foreach ( $product->get_attributes() as $attr ) {
            if ( ! is_a( $attr, 'WC_Product_Attribute' ) ) continue;
            $attrs[] = [
                'id'           => $attr->get_id(),
                'name'         => $attr->get_name(),
                'label'        => wc_attribute_label( $attr->get_name(), $product ),
                'position'     => $attr->get_position(),
                'visible'      => $attr->get_visible(),
                'variation'    => $attr->get_variation(),
                'options'      => $attr->get_options(),
                'option_names' => $attr->is_taxonomy()
                    ? array_map( function( $termId ) use ( $attr ) {
                        $term = get_term( $termId, $attr->get_name() );
                        return $term && ! is_wp_error( $term ) ? $term->name : $termId;
                    }, $attr->get_options() )
                    : $attr->get_options(),
            ];
        }
        return $attrs;
    }

    private function getProductVariations( \WC_Product $product ): array {
        if ( $product->get_type() !== 'variable' ) return [];

        $variations = [];
        foreach ( $product->get_children() as $variationId ) {
            $variation = wc_get_product( $variationId );
            if ( ! $variation || ! $variation->exists() ) continue;

            $imgId = $variation->get_image_id();
            $image = null;
            if ( $imgId ) {
                $src = wp_get_attachment_url( $imgId );
                if ( $src ) $image = [ 'src' => $src, 'alt' => get_post_meta( $imgId, '_wp_attachment_image_alt', true ) ];
            }

            $varAttrs = [];
            foreach ( $variation->get_attributes() as $attrKey => $attrValue ) {
                $varAttrs[] = [
                    'name'        => $attrKey,
                    'label'       => wc_attribute_label( $attrKey, $product ),
                    'option'      => $attrValue,
                    'option_name' => $this->getAttributeOptionName( $attrKey, $attrValue ),
                ];
            }

            $variations[] = [
                'id'             => $variation->get_id(),
                'sku'            => $variation->get_sku(),
                'status'         => $variation->get_status(),
                'price'          => $variation->get_price(),
                'regular_price'  => $variation->get_regular_price(),
                'sale_price'     => $variation->get_sale_price(),
                'on_sale'        => $variation->is_on_sale(),
                'stock_quantity' => $variation->get_stock_quantity(),
                'stock_status'   => $variation->get_stock_status(),
                'manage_stock'   => $variation->get_manage_stock(),
                'weight'         => $variation->get_weight(),
                'dimensions'     => [ 'length' => $variation->get_length(), 'width' => $variation->get_width(), 'height' => $variation->get_height() ],
                'image'          => $image,
                'attributes'     => $varAttrs,
                'description'    => $variation->get_description(),
                'date_created'   => $variation->get_date_created() ? $variation->get_date_created()->format( 'c' ) : null,
            ];
        }

        return $variations;
    }

    private function getAttributeOptionName( string $attributeName, string $slug ): string {
        if ( empty( $slug ) ) return $slug;
        if ( taxonomy_exists( $attributeName ) ) {
            $term = get_term_by( 'slug', $slug, $attributeName );
            if ( $term && ! is_wp_error( $term ) ) return $term->name;
        }
        return $slug;
    }
}
