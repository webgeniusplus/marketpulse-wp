<?php
namespace BizGrowHub\Commerce;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Options;
use BizGrowHub\Contracts\Hookable;
use BizGrowHub\Core\ApiClient;

/**
 * WooCommerce Guard — Order fraud prevention.
 */
class WooGuard implements Hookable {

    private ApiClient $api;
    private Options $options;

    /* ── Option keys ───────────────────────────────────────── */
    const OPT_ENABLED        = 'BIZGROWHUB_wg_enabled';
    const OPT_CHECK_PHONE    = 'BIZGROWHUB_wg_check_phone';
    const OPT_CHECK_IP       = 'BIZGROWHUB_wg_check_ip';
    const OPT_CHECK_EMAIL    = 'BIZGROWHUB_wg_check_email';
    const OPT_TIME_HOURS     = 'BIZGROWHUB_wg_time_hours';
    const OPT_ORDER_LIMIT    = 'BIZGROWHUB_wg_order_limit';
    const OPT_ERROR_MESSAGE  = 'BIZGROWHUB_wg_error_message';
    const OPT_BLOCKED_EMAILS = 'BIZGROWHUB_wg_blocked_emails';
    const OPT_BLOCKED_IPS    = 'BIZGROWHUB_wg_blocked_ips';
    const OPT_BLOCKED_PHONES = 'BIZGROWHUB_wg_blocked_phones';
    const OPT_POPUP_TITLE    = 'BIZGROWHUB_wg_popup_title';
    const OPT_POPUP_BG       = 'BIZGROWHUB_wg_popup_bg_color';
    const OPT_POPUP_TEXT     = 'BIZGROWHUB_wg_popup_text_color';
    const OPT_POPUP_ACCENT   = 'BIZGROWHUB_wg_popup_accent_color';
    const OPT_POPUP_BTN_RETRY = 'BIZGROWHUB_wg_popup_btn_retry';
    const OPT_POPUP_BTN_CLOSE = 'BIZGROWHUB_wg_popup_btn_close';
    const OPT_RATE_LIMIT_TITLE   = 'BIZGROWHUB_wg_rate_limit_title';
    const OPT_RATE_LIMIT_MESSAGE = 'BIZGROWHUB_wg_rate_limit_message';
    const OPT_BLACKLIST_TITLE    = 'BIZGROWHUB_wg_blacklist_title';
    const OPT_BLACKLIST_MESSAGE  = 'BIZGROWHUB_wg_blacklist_message';
    const OPT_RL_SHOW_CANCEL    = 'BIZGROWHUB_wg_rl_show_cancel';
    const OPT_RL_SHOW_RETRY     = 'BIZGROWHUB_wg_rl_show_retry';
    const OPT_BL_SHOW_CANCEL    = 'BIZGROWHUB_wg_bl_show_cancel';
    const OPT_BL_SHOW_RETRY     = 'BIZGROWHUB_wg_bl_show_retry';
    const OPT_POPUP_BRAND       = 'BIZGROWHUB_wg_popup_brand_text';
    const OPT_POPUP_HTML        = 'BIZGROWHUB_wg_popup_html';

    public function __construct( ApiClient $api, Options $options ) {
        $this->api     = $api;
        $this->options = $options;
    }

    public function registerHooks(): void {
        // Check if woo-guard addon is installed
        $installed = get_option( Config::OPT_INSTALLED_ADDONS, [] );
        if ( is_array( $installed ) && ! empty( $installed ) && ! in_array( 'woo-guard', $installed, true ) ) {
            return;
        }

        if ( ! class_exists( 'WooCommerce' ) ) {
            return;
        }

        if ( $this->options->get( Config::OPT_FEAT_WC_GUARD, '1' ) !== '1' ) {
            return;
        }

        // Always register REST routes
        add_action( 'rest_api_init', [ $this, 'registerRestRoutes' ] );

        // Checkout hooks
        add_action( 'woocommerce_checkout_process',        [ $this, 'checkOrderLimits' ] );
        add_action( 'woocommerce_after_checkout_validation', [ $this, 'checkOrderLimitsValidation' ], 10, 2 );

        // AJAX pre-validation
        add_action( 'wp_ajax_woo_guard_validate',        [ $this, 'ajaxValidateOrder' ] );
        add_action( 'wp_ajax_nopriv_woo_guard_validate', [ $this, 'ajaxValidateOrder' ] );

        // Enqueue popup assets
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueueCheckoutAssets' ] );

        // Report new orders
        add_action( 'woocommerce_new_order', [ $this, 'reportOrder' ] );
    }

    /* ================================================================
       Settings — WordPress options
       ================================================================ */

    public static function getSettings(): array {
        return [
            'enabled'       => (bool) get_option( self::OPT_ENABLED, false ),
            'check_phone'   => (bool) get_option( self::OPT_CHECK_PHONE, true ),
            'check_ip'      => (bool) get_option( self::OPT_CHECK_IP, true ),
            'check_email'   => (bool) get_option( self::OPT_CHECK_EMAIL, true ),
            'time_hours'    => (int)  get_option( self::OPT_TIME_HOURS, 24 ),
            'order_limit'   => (int)  get_option( self::OPT_ORDER_LIMIT, 1 ),
            'error_message' => get_option( self::OPT_ERROR_MESSAGE, 'আপনার অর্ডারটি করা হয়ে গিয়েছে। আমাদের প্রতিনিধি শীঘ্রই আপনাকে কল করবেন।' ),
            'blocked_emails'      => get_option( self::OPT_BLOCKED_EMAILS, [] ),
            'blocked_ips'         => get_option( self::OPT_BLOCKED_IPS, [] ),
            'blocked_phones'      => get_option( self::OPT_BLOCKED_PHONES, [] ),
            'rate_limit_title'    => get_option( self::OPT_RATE_LIMIT_TITLE, 'Too Many Orders' ),
            'rate_limit_message'  => get_option( self::OPT_RATE_LIMIT_MESSAGE, 'আপনি সর্বোচ্চ অর্ডার সীমা অতিক্রম করেছেন।' ),
            'blacklist_title'     => get_option( self::OPT_BLACKLIST_TITLE, 'Account Restricted' ),
            'blacklist_message'   => get_option( self::OPT_BLACKLIST_MESSAGE, 'এই অ্যাকাউন্ট থেকে অর্ডার করা সীমিত করা হয়েছে।' ),
            'rl_show_cancel'      => (bool) get_option( self::OPT_RL_SHOW_CANCEL, true ),
            'rl_show_retry'       => (bool) get_option( self::OPT_RL_SHOW_RETRY, true ),
            'bl_show_cancel'      => (bool) get_option( self::OPT_BL_SHOW_CANCEL, true ),
            'bl_show_retry'       => (bool) get_option( self::OPT_BL_SHOW_RETRY, false ),
            'popup_title'         => get_option( self::OPT_POPUP_TITLE, '' ),
            'popup_bg_color'      => get_option( self::OPT_POPUP_BG, '#1a1a2e' ),
            'popup_text_color'    => get_option( self::OPT_POPUP_TEXT, '#f1f5f9' ),
            'popup_accent_color'  => get_option( self::OPT_POPUP_ACCENT, '#8b5cf6' ),
            'popup_btn_retry'     => get_option( self::OPT_POPUP_BTN_RETRY, '' ),
            'popup_btn_close'     => get_option( self::OPT_POPUP_BTN_CLOSE, '' ),
            'popup_brand_text'    => get_option( self::OPT_POPUP_BRAND, '' ),
            'popup_html'          => get_option( self::OPT_POPUP_HTML, '' ),
        ];
    }

    public static function saveSettings( array $settings ): bool {
        if ( isset( $settings['enabled'] ) )        update_option( self::OPT_ENABLED, (bool) $settings['enabled'] );
        if ( isset( $settings['check_phone'] ) )    update_option( self::OPT_CHECK_PHONE, (bool) $settings['check_phone'] );
        if ( isset( $settings['check_ip'] ) )       update_option( self::OPT_CHECK_IP, (bool) $settings['check_ip'] );
        if ( isset( $settings['check_email'] ) )    update_option( self::OPT_CHECK_EMAIL, (bool) $settings['check_email'] );
        if ( isset( $settings['time_hours'] ) )     update_option( self::OPT_TIME_HOURS, (int) $settings['time_hours'] );
        if ( isset( $settings['order_limit'] ) )    update_option( self::OPT_ORDER_LIMIT, (int) $settings['order_limit'] );
        if ( isset( $settings['error_message'] ) )  update_option( self::OPT_ERROR_MESSAGE, sanitize_textarea_field( $settings['error_message'] ) );
        if ( isset( $settings['blocked_emails'] ) ) update_option( self::OPT_BLOCKED_EMAILS, (array) $settings['blocked_emails'] );
        if ( isset( $settings['blocked_ips'] ) )    update_option( self::OPT_BLOCKED_IPS, (array) $settings['blocked_ips'] );
        if ( isset( $settings['blocked_phones'] ) ) update_option( self::OPT_BLOCKED_PHONES, (array) $settings['blocked_phones'] );
        if ( isset( $settings['rate_limit_title'] ) )   update_option( self::OPT_RATE_LIMIT_TITLE, sanitize_text_field( $settings['rate_limit_title'] ) );
        if ( isset( $settings['rate_limit_message'] ) ) update_option( self::OPT_RATE_LIMIT_MESSAGE, wp_kses_post( $settings['rate_limit_message'] ) );
        if ( isset( $settings['blacklist_title'] ) )    update_option( self::OPT_BLACKLIST_TITLE, sanitize_text_field( $settings['blacklist_title'] ) );
        if ( isset( $settings['blacklist_message'] ) )  update_option( self::OPT_BLACKLIST_MESSAGE, wp_kses_post( $settings['blacklist_message'] ) );
        if ( isset( $settings['rate_limit_show_cancel'] ) ) update_option( self::OPT_RL_SHOW_CANCEL, (bool) $settings['rate_limit_show_cancel'] ? '1' : '' );
        if ( isset( $settings['rate_limit_show_retry'] ) )  update_option( self::OPT_RL_SHOW_RETRY,  (bool) $settings['rate_limit_show_retry'] ? '1' : '' );
        if ( isset( $settings['blacklist_show_cancel'] ) )  update_option( self::OPT_BL_SHOW_CANCEL, (bool) $settings['blacklist_show_cancel'] ? '1' : '' );
        if ( isset( $settings['blacklist_show_retry'] ) )   update_option( self::OPT_BL_SHOW_RETRY,  (bool) $settings['blacklist_show_retry'] ? '1' : '' );
        if ( isset( $settings['popup_title'] ) )        update_option( self::OPT_POPUP_TITLE, sanitize_text_field( $settings['popup_title'] ) );
        if ( isset( $settings['popup_bg_color'] ) )     update_option( self::OPT_POPUP_BG,     sanitize_hex_color( $settings['popup_bg_color'] ) ?: '#1a1a2e' );
        if ( isset( $settings['popup_text_color'] ) )   update_option( self::OPT_POPUP_TEXT,   sanitize_hex_color( $settings['popup_text_color'] ) ?: '#f1f5f9' );
        if ( isset( $settings['popup_accent_color'] ) ) update_option( self::OPT_POPUP_ACCENT, sanitize_hex_color( $settings['popup_accent_color'] ) ?: '#8b5cf6' );
        if ( isset( $settings['popup_btn_retry'] ) )    update_option( self::OPT_POPUP_BTN_RETRY, sanitize_text_field( $settings['popup_btn_retry'] ) );
        if ( isset( $settings['popup_btn_close'] ) )    update_option( self::OPT_POPUP_BTN_CLOSE, sanitize_text_field( $settings['popup_btn_close'] ) );
        if ( isset( $settings['popup_brand_text'] ) )   update_option( self::OPT_POPUP_BRAND, sanitize_text_field( $settings['popup_brand_text'] ) );
        if ( isset( $settings['popup_html'] ) )         update_option( self::OPT_POPUP_HTML, $settings['popup_html'] );
        return true;
    }

    /* ================================================================
       Core: checkout process validation
       ================================================================ */

    public function checkOrderLimits(): void {
        $settings = self::getSettings();
        if ( ! $settings['enabled'] ) return;

        $phone = isset( $_POST['billing_phone'] ) ? sanitize_text_field( $_POST['billing_phone'] ) : '';
        $email = isset( $_POST['billing_email'] ) ? sanitize_email( $_POST['billing_email'] ) : '';
        $ip    = \WC_Geolocation::get_ip_address();

        $rlMsg      = $settings['rate_limit_message'];
        $blMsg      = $settings['blacklist_message'];
        $timeHours  = $settings['time_hours'];
        $orderLimit = $settings['order_limit'];

        // 1. Order limit checks
        if ( $settings['check_phone'] && ! empty( $phone ) ) {
            if ( $this->checkOrderLimit( 'billing_phone', $phone, $timeHours, $orderLimit ) ) {
                $this->reportBlockToApi( 'rate_limit', 'phone', $email, $phone, $ip );
                wc_add_notice( $rlMsg, 'error' );
                return;
            }
        }
        if ( $settings['check_email'] && ! empty( $email ) ) {
            if ( $this->checkOrderLimit( 'billing_email', $email, $timeHours, $orderLimit ) ) {
                $this->reportBlockToApi( 'rate_limit', 'email', $email, $phone, $ip );
                wc_add_notice( $rlMsg, 'error' );
                return;
            }
        }
        if ( $settings['check_ip'] && ! empty( $ip ) ) {
            if ( $this->checkOrderLimit( 'customer_ip_address', $ip, $timeHours, $orderLimit ) ) {
                $this->reportBlockToApi( 'rate_limit', 'ip', $email, $phone, $ip );
                wc_add_notice( $rlMsg, 'error' );
                return;
            }
        }

        // 2. Blacklist checks
        $blockedEmails = (array) $settings['blocked_emails'];
        $blockedIps    = (array) $settings['blocked_ips'];
        $blockedPhones = (array) $settings['blocked_phones'];

        if ( $email && in_array( strtolower( $email ), array_map( 'strtolower', $blockedEmails ), true ) ) {
            $this->reportBlockToApi( 'blacklist', 'email', $email, $phone, $ip );
            wc_add_notice( $blMsg, 'error' );
            return;
        }
        if ( $ip && in_array( $ip, $blockedIps, true ) ) {
            $this->reportBlockToApi( 'blacklist', 'ip', $email, $phone, $ip );
            wc_add_notice( $blMsg, 'error' );
            return;
        }
        if ( $phone && in_array( $phone, $blockedPhones, true ) ) {
            $this->reportBlockToApi( 'blacklist', 'phone', $email, $phone, $ip );
            wc_add_notice( $blMsg, 'error' );
        }
    }

    public function checkOrderLimitsValidation( array $data, \WP_Error $errors ): void {
        $settings = self::getSettings();
        if ( ! $settings['enabled'] ) return;

        $phone = isset( $data['billing_phone'] ) ? sanitize_text_field( $data['billing_phone'] ) : '';
        $email = isset( $data['billing_email'] ) ? sanitize_email( $data['billing_email'] ) : '';
        $ip    = \WC_Geolocation::get_ip_address();

        $rlMsg      = $settings['rate_limit_message'];
        $blMsg      = $settings['blacklist_message'];
        $timeHours  = $settings['time_hours'];
        $orderLimit = $settings['order_limit'];

        if ( $settings['check_phone'] && ! empty( $phone ) ) {
            if ( $this->checkOrderLimit( 'billing_phone', $phone, $timeHours, $orderLimit ) ) {
                $errors->add( 'wooguard_rate_limit', $rlMsg );
                $this->reportBlockToApi( 'rate_limit', 'phone', $email, $phone, $ip );
                return;
            }
        }
        if ( $settings['check_email'] && ! empty( $email ) ) {
            if ( $this->checkOrderLimit( 'billing_email', $email, $timeHours, $orderLimit ) ) {
                $errors->add( 'wooguard_rate_limit', $rlMsg );
                $this->reportBlockToApi( 'rate_limit', 'email', $email, $phone, $ip );
                return;
            }
        }
        if ( $settings['check_ip'] && ! empty( $ip ) ) {
            if ( $this->checkOrderLimit( 'customer_ip_address', $ip, $timeHours, $orderLimit ) ) {
                $errors->add( 'wooguard_rate_limit', $rlMsg );
                $this->reportBlockToApi( 'rate_limit', 'ip', $email, $phone, $ip );
                return;
            }
        }

        $blockedEmails = (array) $settings['blocked_emails'];
        $blockedIps    = (array) $settings['blocked_ips'];
        $blockedPhones = (array) $settings['blocked_phones'];

        if ( $email && in_array( strtolower( $email ), array_map( 'strtolower', $blockedEmails ), true ) ) {
            $errors->add( 'wooguard_blacklist', $blMsg );
            $this->reportBlockToApi( 'blacklist', 'email', $email, $phone, $ip );
            return;
        }
        if ( $ip && in_array( $ip, $blockedIps, true ) ) {
            $errors->add( 'wooguard_blacklist', $blMsg );
            $this->reportBlockToApi( 'blacklist', 'ip', $email, $phone, $ip );
            return;
        }
        if ( $phone && in_array( $phone, $blockedPhones, true ) ) {
            $errors->add( 'wooguard_blacklist', $blMsg );
            $this->reportBlockToApi( 'blacklist', 'phone', $email, $phone, $ip );
        }
    }

    private function checkOrderLimit( string $fieldType, string $fieldValue, int $timeHours, int $orderLimit ): bool {
        $excludedStatuses = [ 'wc-pending', 'wc-auto-draft', 'wc-trash' ];
        $allowedStatuses  = array_diff( array_keys( wc_get_order_statuses() ), $excludedStatuses );
        $timeFrom = time() - ( $timeHours * 3600 );

        $orders = wc_get_orders( [
            'date_created' => '>=' . $timeFrom,
            'status'       => $allowedStatuses,
            $fieldType     => $fieldValue,
            'limit'        => -1,
            'paginate'     => true,
        ] );

        return $orders->total >= $orderLimit;
    }

    /* ================================================================
       AJAX Pre-Validation
       ================================================================ */

    public function ajaxValidateOrder(): void {
        check_ajax_referer( 'woo_guard_validate', 'nonce' );

        $settings = self::getSettings();
        if ( ! $settings['enabled'] ) {
            wp_send_json_success( [ 'allowed' => true ] );
        }

        $phone = sanitize_text_field( wp_unslash( $_POST['billing_phone'] ?? '' ) );
        $email = sanitize_email( wp_unslash( $_POST['billing_email'] ?? '' ) );
        $ip    = \WC_Geolocation::get_ip_address();

        $timeHours  = $settings['time_hours'];
        $orderLimit = $settings['order_limit'];

        $blockedEmails = (array) $settings['blocked_emails'];
        $blockedIps    = (array) $settings['blocked_ips'];
        $blockedPhones = (array) $settings['blocked_phones'];

        $btnClose = $settings['popup_btn_close'] ?: 'Cancel';
        $btnRetry = $settings['popup_btn_retry'] ?: 'Try Again';

        $rlResponse = [
            'blocked' => true, 'reason_type' => 'rate_limit',
            'title' => $settings['rate_limit_title'], 'message' => $settings['rate_limit_message'],
        ];
        if ( $settings['rl_show_cancel'] ) { $rlResponse['btn1_label'] = $btnClose; $rlResponse['btn1_action'] = 'close'; }
        if ( $settings['rl_show_retry'] )  { $rlResponse['btn2_label'] = $btnRetry; $rlResponse['btn2_action'] = 'retry'; }

        $blResponse = [
            'blocked' => true, 'reason_type' => 'blacklist',
            'title' => $settings['blacklist_title'], 'message' => $settings['blacklist_message'],
        ];
        if ( $settings['bl_show_cancel'] ) { $blResponse['btn1_label'] = $btnClose; $blResponse['btn1_action'] = 'close'; }
        if ( $settings['bl_show_retry'] )  { $blResponse['btn2_label'] = $btnRetry; $blResponse['btn2_action'] = 'retry'; }

        if ( $settings['check_phone'] && ! empty( $phone ) && $this->checkOrderLimit( 'billing_phone', $phone, $timeHours, $orderLimit ) ) {
            $this->reportBlockToApi( 'rate_limit', 'phone', $email, $phone, $ip );
            wp_send_json_error( array_merge( $rlResponse, [ 'target' => 'phone' ] ) );
        }
        if ( $settings['check_email'] && ! empty( $email ) && $this->checkOrderLimit( 'billing_email', $email, $timeHours, $orderLimit ) ) {
            $this->reportBlockToApi( 'rate_limit', 'email', $email, $phone, $ip );
            wp_send_json_error( array_merge( $rlResponse, [ 'target' => 'email' ] ) );
        }
        if ( $settings['check_ip'] && ! empty( $ip ) && $this->checkOrderLimit( 'customer_ip_address', $ip, $timeHours, $orderLimit ) ) {
            $this->reportBlockToApi( 'rate_limit', 'ip', $email, $phone, $ip );
            wp_send_json_error( array_merge( $rlResponse, [ 'target' => 'ip' ] ) );
        }

        if ( $email && in_array( strtolower( $email ), array_map( 'strtolower', $blockedEmails ), true ) ) {
            $this->reportBlockToApi( 'blacklist', 'email', $email, $phone, $ip );
            wp_send_json_error( array_merge( $blResponse, [ 'target' => 'email' ] ) );
        }
        if ( $ip && in_array( $ip, $blockedIps, true ) ) {
            $this->reportBlockToApi( 'blacklist', 'ip', $email, $phone, $ip );
            wp_send_json_error( array_merge( $blResponse, [ 'target' => 'ip' ] ) );
        }
        if ( $phone && in_array( $phone, $blockedPhones, true ) ) {
            $this->reportBlockToApi( 'blacklist', 'phone', $email, $phone, $ip );
            wp_send_json_error( array_merge( $blResponse, [ 'target' => 'phone' ] ) );
        }

        wp_send_json_success( [ 'allowed' => true ] );
    }

    /* ================================================================
       Enqueue Popup Assets
       ================================================================ */

    public function enqueueCheckoutAssets(): void {
        if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) return;

        $ver = Config::VERSION;
        wp_enqueue_style( 'woo-guard-popup', BIZGROWHUB_PLUGIN_URL . 'assets/css/woo-guard-popup.css', [], $ver );
        wp_enqueue_script( 'woo-guard-popup', BIZGROWHUB_PLUGIN_URL . 'assets/js/woo-guard-popup.js', [ 'jquery' ], $ver, true );

        $settings = self::getSettings();
        wp_localize_script( 'woo-guard-popup', 'wooGuardParams', [
            'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
            'nonce'     => wp_create_nonce( 'woo_guard_validate' ),
            'popupHtml' => $settings['popup_html'] ?: '',
            'btnClose'  => $settings['popup_btn_close'] ?: 'Close',
            'btnRetry'  => $settings['popup_btn_retry'] ?: 'Try Again',
        ] );
    }

    /* ================================================================
       REST API — Settings CRUD
       ================================================================ */

    public function registerRestRoutes(): void {
        register_rest_route( 'bizgrowhub/v1', '/woo-guard/settings', [
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'restGetSettings' ],
                'permission_callback' => [ $this, 'checkRestPermission' ],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'restSaveSettings' ],
                'permission_callback' => [ $this, 'checkRestPermission' ],
            ],
        ] );
    }

    public function checkRestPermission( \WP_REST_Request $request ) {
        if ( current_user_can( 'manage_options' ) ) return true;

        $licenseKey = $request->get_header( 'X-License-Key' );
        if ( ! $licenseKey ) {
            $params = $request->get_json_params();
            $licenseKey = $params['license_key'] ?? null;
        }
        if ( $licenseKey ) {
            $storedKey = get_option( Config::OPT_LICENSE_KEY, '' );
            if ( ! empty( $storedKey ) && $licenseKey === $storedKey ) {
                if ( get_option( Config::OPT_LICENSE_STATUS, 'inactive' ) === 'active' ) return true;
            }
        }

        $keyHash = $request->get_header( 'X-Dashboard-Key-Hash' );
        if ( ! $keyHash ) {
            $params  = $request->get_json_params();
            $keyHash = $params['key_hash'] ?? null;
        }
        if ( $keyHash ) {
            $storedKey = get_option( Config::OPT_LICENSE_KEY, '' );
            if ( ! empty( $storedKey ) && hash_equals( hash( 'sha256', $storedKey ), $keyHash ) ) return true;
        }

        return new \WP_Error( 'unauthorized', 'Invalid license key or insufficient permissions', [ 'status' => 403 ] );
    }

    public function restGetSettings(): \WP_REST_Response {
        return new \WP_REST_Response( [ 'success' => true, 'data' => [ 'settings' => self::getSettings() ] ] );
    }

    public function restSaveSettings( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $params   = $request->get_json_params();
        $settings = $params['settings'] ?? [];
        if ( empty( $settings ) ) {
            return new \WP_Error( 'invalid_data', 'Settings data required', [ 'status' => 400 ] );
        }
        self::saveSettings( $settings );
        return new \WP_REST_Response( [ 'success' => true, 'data' => [ 'settings' => self::getSettings() ] ] );
    }

    /* ================================================================
       Reporting
       ================================================================ */

    private function reportBlockToApi( string $reasonType, string $target, string $email, string $phone, string $ip ): void {
        if ( ! $this->api->isActive() ) return;

        $this->api->request( Config::EP_WOO_GUARD_REPORT, [
            'report_type' => $reasonType === 'duplicate' ? 'duplicate_attempt' : 'blocked_attempt',
            'email'       => $email,
            'phone'       => $phone,
            'ip_address'  => $ip,
            'reason'      => "{$reasonType}:{$target}",
            'details'     => [ 'target' => $target, 'reason_type' => $reasonType ],
        ] );
    }

    public function reportOrder( int $orderId ): void {
        if ( ! $this->api->isActive() ) return;
        $order = wc_get_order( $orderId );
        if ( ! $order ) return;

        $this->api->request( Config::EP_WOO_GUARD_REPORT, [
            'order_id'    => $orderId,
            'order_total' => $order->get_total(),
            'currency'    => $order->get_currency(),
            'customer_ip' => $order->get_customer_ip_address(),
            'email'       => $order->get_billing_email(),
            'phone'       => $order->get_billing_phone(),
            'status'      => $order->get_status(),
            'item_count'  => $order->get_item_count(),
        ] );
    }

    /* ================================================================
       Sync from remote_config → WP options
       ================================================================ */

    public static function syncFromRemoteConfig( array $config ): void {
        $map = [];
        if ( isset( $config['is_enabled'] ) ) $map['enabled'] = $config['is_enabled'];

        $ol = $config['order_limit'] ?? $config['suspicious_flags']['order_limit'] ?? null;
        if ( is_array( $ol ) ) {
            if ( isset( $ol['check_phone'] ) )  $map['check_phone'] = $ol['check_phone'];
            if ( isset( $ol['check_ip'] ) )     $map['check_ip']    = $ol['check_ip'];
            if ( isset( $ol['check_email'] ) )  $map['check_email'] = $ol['check_email'];
            if ( isset( $ol['max_orders'] ) )   $map['order_limit'] = $ol['max_orders'];
            if ( isset( $ol['window'] ) ) {
                $windowToHours = [
                    '5m' => 1, '15m' => 1, '30m' => 1, '1h' => 1,
                    '6h' => 6, '12h' => 12, '24h' => 24, '3d' => 72, '7d' => 168,
                ];
                $map['time_hours'] = $windowToHours[ $ol['window'] ] ?? 24;
            }
        }

        if ( empty( $ol ) && isset( $config['max_orders_per_ip_hour'] ) ) {
            $map['time_hours']  = 1;
            $map['order_limit'] = $config['max_orders_per_ip_hour'];
            $map['check_phone'] = true;
            $map['check_ip']    = true;
            $map['check_email'] = true;
        }

        if ( isset( $config['blocked_emails'] ) )  $map['blocked_emails'] = $config['blocked_emails'];
        if ( isset( $config['blocked_ips'] ) )      $map['blocked_ips']    = $config['blocked_ips'];
        if ( isset( $config['blocked_phones'] ) )   $map['blocked_phones'] = $config['blocked_phones'];

        if ( ! empty( $map ) ) {
            self::saveSettings( $map );
        }
    }
}

/* Hook: Sync remote_config → WP options on heartbeat */
add_action( 'update_option_' . Config::OPT_REMOTE_CONFIG, function( $old, $new ) {
    if ( isset( $new['woo_guard'] ) ) {
        WooGuard::syncFromRemoteConfig( $new['woo_guard'] );
    }
}, 10, 2 );
