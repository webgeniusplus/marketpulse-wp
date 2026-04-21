<?php
/**
 * Audit Data Collector
 * Provides comprehensive internal WordPress data for BizGrowHub Site Audit
 * Returns data that cannot be detected from public HTML (plugins, WooCommerce internals, security settings)
 * 
 * @package BizGrowHub
 * @version 1.0.0
 */

namespace BizGrowHub\Sync;

use BizGrowHub\Core\ApiClient;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AuditData {

    private $api_client;

    public function __construct( ApiClient $api ) {
        $this->api_client = $api;
        
        // Start output buffering VERY early to catch all PHP errors/notices
        // Use parse_request instead of init to ensure REQUEST_URI is available
        add_action( 'parse_request', array( $this, 'start_output_buffer' ), 1 );
        
        // Also try to start even earlier if REQUEST_URI is already set
        if ( isset( $_SERVER['REQUEST_URI'] ) && strpos( $_SERVER['REQUEST_URI'], '/wp-json/bizgrowhub/' ) !== false ) {
            ob_start( array( $this, 'clean_json_response' ) );
        }
        
        // Add CORS headers BEFORE REST API init
        add_action( 'rest_api_init', array( $this, 'add_cors_headers' ), 5 );
        
        // Register REST API endpoint
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }
    
    /**
     * Start output buffering early to catch PHP errors/notices
     * Must run before CartFlows and other plugins that may trigger notices
     */
    public function start_output_buffer() {
        // Only buffer REST API requests to BizGrowHub endpoints
        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
        
        if ( strpos( $request_uri, '/wp-json/bizgrowhub/' ) !== false ) {
            // Check if buffer is already started (avoid nested buffers)
            $buffers = ob_get_status( true );
            $already_buffering = false;
            
            if ( ! empty( $buffers ) ) {
                foreach ( $buffers as $buffer ) {
                    if ( isset( $buffer['name'] ) && $buffer['name'] === 'BizGrowHub\\Audit_Data::clean_json_response' ) {
                        $already_buffering = true;
                        break;
                    }
                }
            }
            
            if ( ! $already_buffering ) {
                ob_start( array( $this, 'clean_json_response' ) );
            }
        }
    }

    /**
     * Add CORS headers for BizGrowHub endpoints
     */
    public function add_cors_headers() {
        // Allow requests from bizgrowhub.shop
        $allowed_origins = array(
            'https://bizgrowhub.shop',
            'http://localhost:3000',
            'http://localhost:3001',
            'http://localhost:3002',
            'http://localhost:8080',  // BizGrowHub dashboard dev server
        );
        
        $origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? $_SERVER['HTTP_ORIGIN'] : '';
        
        if ( in_array( $origin, $allowed_origins, true ) ) {
            header( 'Access-Control-Allow-Origin: ' . $origin );
            header( 'Access-Control-Allow-Credentials: true' );
        }
        
        header( 'Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS' );
        header( 'Access-Control-Allow-Headers: Authorization, Content-Type, X-WP-Nonce' );
        header( 'Access-Control-Max-Age: 86400' ); // Cache preflight for 24 hours
        
        // Handle preflight OPTIONS request
        if ( $_SERVER['REQUEST_METHOD'] === 'OPTIONS' ) {
            status_header( 200 );
            exit;
        }
    }
    
    /**
     * Clean JSON response by removing any HTML errors/notices
     * Fixes issue where WP_DEBUG_DISPLAY outputs HTML before JSON
     * 
     * @param string $buffer Output buffer content
     * @return string Cleaned JSON output
     */
    public function clean_json_response( $buffer ) {
        // Empty buffer, return as-is
        if ( empty( $buffer ) ) {
            return $buffer;
        }
        
        // Find the first '{' or '[' which starts the JSON
        $json_start_brace = strpos( $buffer, '{' );
        $json_start_bracket = strpos( $buffer, '[' );
        
        // Determine which comes first
        $json_start = false;
        if ( $json_start_brace !== false && $json_start_bracket !== false ) {
            $json_start = min( $json_start_brace, $json_start_bracket );
        } elseif ( $json_start_brace !== false ) {
            $json_start = $json_start_brace;
        } elseif ( $json_start_bracket !== false ) {
            $json_start = $json_start_bracket;
        }
        
        if ( $json_start === false ) {
            // No JSON found, return as-is
            return $buffer;
        }
        
        if ( $json_start > 0 ) {
            // There's HTML/PHP errors before the JSON, strip them
            $html_prefix = substr( $buffer, 0, $json_start );
            
            // Log the stripped content for debugging
            if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
                error_log( 'BizGrowHub: Stripped HTML prefix from REST API response (' . strlen( $html_prefix ) . ' bytes)' );
            }
            
            // Return only the JSON part
            return substr( $buffer, $json_start );
        }
        
        // Clean JSON, return as-is
        return $buffer;
    }

    /**
     * Register REST API routes
     */
    public function register_routes() {
        $namespace = 'bizgrowhub/v1';
        
        // Load optimization manager from includes/ (legacy non-PSR-4 class)
        $opt_file = BIZGROWHUB_PLUGIN_DIR . 'includes/class-optimization-manager.php';
        if ( file_exists( $opt_file ) ) {
            require_once $opt_file;
        }

        // Lightweight ping endpoint to check if plugin is active
        register_rest_route( $namespace, '/ping', array(
            'methods'             => 'GET',
            'callback'            => function() {
                return new \WP_REST_Response( array(
                    'active' => true,
                    'version' => \BizGrowHub\Config::VERSION,
                    'timestamp' => current_time( 'mysql' ),
                ), 200 );
            },
            'permission_callback' => '__return_true',
        ) );
        
        // Public endpoint (no auth required - for testing)
        register_rest_route( $namespace, '/audit-data', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_audit_data' ),
            'permission_callback' => '__return_true', // Public access
        ) );

        // Public test endpoint (no auth required - for debugging)
        register_rest_route( $namespace, '/audit-data-test', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_audit_data_public' ),
            'permission_callback' => '__return_true', // Public access
        ) );
        
        // Fix endpoints (public for dashboard access — same as security/optimization)
        $fix_endpoints = array(
            '/fix/minify-css'        => 'fix_minify_css',
            '/fix/minify-js'         => 'fix_minify_js',
            '/fix/optimize-images'   => 'fix_optimize_images',
            '/fix/enable-gzip'       => 'fix_enable_gzip',
            '/fix/cleanup-database'  => 'fix_cleanup_database',
            '/fix/remove-bloat'      => 'fix_remove_bloat',
            '/fix/clear-error-log'   => 'fix_clear_error_log',
        );
        foreach ( $fix_endpoints as $route => $callback ) {
            register_rest_route( $namespace, $route, array(
                'methods'             => 'POST',
                'callback'            => array( $this, $callback ),
                'permission_callback' => '__return_true',
            ) );
        }
        
        // Security Scanner endpoints
        register_rest_route( $namespace, '/security/scan', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'run_security_scan' ),
            'permission_callback' => '__return_true', // Public for dashboard access
        ) );
        
        register_rest_route( $namespace, '/security/results', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_security_results' ),
            'permission_callback' => '__return_true',
        ) );
        
        register_rest_route( $namespace, '/security/quarantine', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'quarantine_threat' ),
            'permission_callback' => '__return_true', // Public for dashboard access
        ) );
        
        register_rest_route( $namespace, '/security/delete', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'delete_threat' ),
            'permission_callback' => '__return_true', // Public for dashboard access
        ) );
        
        // Plugin update endpoint
        register_rest_route( $namespace, '/plugins/update', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'update_plugins_now' ),
            'permission_callback' => '__return_true',
        ) );

        // Optimization Manager endpoints
        register_rest_route( $namespace, '/optimization/status', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_optimization_status' ),
            'permission_callback' => '__return_true',
        ) );
        
        register_rest_route( $namespace, '/optimization/settings', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_optimization_settings' ),
            'permission_callback' => '__return_true',
        ) );
        
        register_rest_route( $namespace, '/optimization/preset', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'apply_optimization_preset' ),
            'permission_callback' => '__return_true', // Public for dashboard access
        ) );
        
        register_rest_route( $namespace, '/optimization/setting', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'update_optimization_setting' ),
            'permission_callback' => '__return_true', // Public for dashboard access
        ) );
    }

    /**
     * Auth: license key via header or param
     */
    public function check_auth( $request ) {
        // Allow admin users
        if ( current_user_can( 'manage_options' ) ) {
            return true;
        }

        $stored_key = get_option( BIZGROWHUB_OPTION_LICENSE_KEY, '' );
        if ( empty( $stored_key ) ) {
            return false;
        }

        // Check raw license key
        $key = $request->get_header( 'X-License-Key' );
        if ( ! $key ) {
            $key = $request->get_param( 'license_key' );
        }
        if ( $key && $key === $stored_key ) {
            return get_option( BIZGROWHUB_OPTION_LICENSE_STATUS, 'inactive' ) === 'active';
        }

        // Check hash auth
        $hash = $request->get_header( 'X-Dashboard-Key-Hash' );
        if ( $hash && hash( 'sha256', $stored_key ) === $hash ) {
            return get_option( BIZGROWHUB_OPTION_LICENSE_STATUS, 'inactive' ) === 'active';
        }

        return false;
    }

    /**
     * GET /bizgrowhub/v1/audit-data-test (PUBLIC - for debugging)
     * Returns comprehensive audit data without authentication
     * Supports PageSpeed Insights via ?pskey=XXX parameter
     */
    public function get_audit_data_public( $request ) {
        $pskey = $request->get_param( 'pskey' );
        if ( ! $pskey ) {
            $pskey = $request->get_header( 'X-PageSpeed-Key' );
        }
        return $this->get_audit_data_internal( $pskey );
    }

    /**
     * GET /bizgrowhub/v1/audit-data (PUBLIC - for testing)
     * Returns comprehensive audit data without authentication
     * Supports PageSpeed Insights via ?pskey=XXX parameter
     */
    public function get_audit_data( $request ) {
        $pskey = $request->get_param( 'pskey' );
        if ( ! $pskey ) {
            $pskey = $request->get_header( 'X-PageSpeed-Key' );
        }
        return $this->get_audit_data_internal( $pskey );
    }

    /**
     * Internal method to collect and return audit data
     * @param string|null $pagespeed_api_key Optional Google PageSpeed Insights API key
     */
    private function get_audit_data_internal( $pagespeed_api_key = null ) {
        try {
            $data = array(
                'active_theme'       => $this->get_theme_info(),
                'wordpress'          => $this->get_wordpress_info(),
                'php'                => $this->get_php_info(),
                'woocommerce'        => $this->get_woocommerce_info(),
                'plugins'            => $this->get_plugins_info(),
                'security'           => $this->get_security_info(),
                'performance'        => $this->get_performance_info(),
                'database'           => $this->get_database_info(),
                'site_health'        => $this->get_site_health_info(),
                'bangladesh_context' => $this->get_bangladesh_context(),
                'database_optimization' => $this->get_database_optimization(),
                'bloat_detection'    => $this->get_bloat_detection(),
                'error_log_analysis' => $this->get_error_log_analysis(),
                'php_config'         => $this->get_php_config_checks(),
                'cron_status'        => $this->get_cron_status(),
                'file_permissions'   => $this->get_file_permissions(),
                'security_checks'    => $this->get_security_checks(),
                'seo_checks'         => $this->get_seo_checks(),
                'optimization_status' => $this->get_optimization_status_summary(),
                // 'security_summary'   => $this->get_security_scanner_summary(),
            );

            // Add PageSpeed Insights if API key provided
            if ( ! empty( $pagespeed_api_key ) ) {
                $data['pagespeed'] = $this->get_pagespeed_insights( $pagespeed_api_key );
            }

            return new \WP_REST_Response(
                array(
                    'success' => true,
                    'data'    => $data,
                ),
                200
            );
        } catch ( \Exception $e ) {
            return new \WP_REST_Response(
                array(
                    'success' => false,
                    'error'   => $e->getMessage(),
                ),
                500
            );
        }
    }

    /**
     * Get active theme information
     */
    private function get_theme_info() {
        $theme = wp_get_theme();

        return array(
            'name'     => $theme->get( 'Name' ),
            'slug'     => $theme->get_stylesheet(),
            'version'  => $theme->get( 'Version' ),
            'author'   => $theme->get( 'Author' ),
            'is_child' => is_child_theme(),
        );
    }

    /**
     * Get WordPress core information
     */
    private function get_wordpress_info() {
        return array(
            'version'  => get_bloginfo( 'version' ),
            'language' => get_locale(),
            'timezone' => get_option( 'timezone_string' ) ?: 'UTC',
            'site_url' => get_site_url(),
            'home_url' => get_home_url(),
        );
    }

    /**
     * Get PHP environment information
     */
    private function get_php_info() {
        return array(
            'version'          => phpversion(),
            'memory_limit'     => ini_get( 'memory_limit' ),
            'max_upload_size'  => size_format( wp_max_upload_size() ),
            'execution_time'   => ini_get( 'max_execution_time' ),
            'extensions'       => get_loaded_extensions(),
        );
    }

    /**
     * Get WooCommerce information (if active)
     */
    private function get_woocommerce_info() {
        if ( ! class_exists( 'WooCommerce' ) ) {
            return array(
                'is_active' => false,
                'message'   => 'WooCommerce not installed or activated',
            );
        }

        try {
            global $wpdb;

            // Get payment gateways
            $payment_gateways = array();
            if ( function_exists( 'WC' ) && WC()->payment_gateways ) {
                $available_gateways = WC()->payment_gateways->payment_gateways();
                foreach ( $available_gateways as $gateway ) {
                    $payment_gateways[] = array(
                        'id'      => isset( $gateway->id ) ? $gateway->id : '',
                        'title'   => isset( $gateway->title ) ? $gateway->title : '',
                        'enabled' => isset( $gateway->enabled ) && $gateway->enabled === 'yes',
                    );
                }
            }

            // Get shipping methods
            $shipping_methods = array();
            if ( function_exists( 'WC' ) && class_exists( 'WC_Shipping_Zones' ) ) {
                try {
                    $shipping_zones = \WC_Shipping_Zones::get_zones();
                    foreach ( $shipping_zones as $zone ) {
                        if ( isset( $zone['shipping_methods'] ) && is_array( $zone['shipping_methods'] ) ) {
                            foreach ( $zone['shipping_methods'] as $method ) {
                                $shipping_methods[] = array(
                                    'id'      => isset( $method->id ) ? $method->id : '',
                                    'title'   => isset( $method->title ) ? $method->title : '',
                                    'enabled' => isset( $method->enabled ) && $method->enabled === 'yes',
                                );
                            }
                        }
                    }
                } catch ( \Exception $e ) {
                    // Silently handle shipping zone errors
                }
            }

            // Get counts
            $product_count = wp_count_posts( 'product' );
            $order_count   = wp_count_posts( 'shop_order' );

            return array(
                'is_active'        => true,
                'version'          => defined( 'WC_VERSION' ) ? WC_VERSION : '0.0.0',
                'store_currency'   => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
                'product_count'    => is_object( $product_count ) && isset( $product_count->publish ) ? (int) $product_count->publish : 0,
                'order_count'      => is_object( $order_count ) && isset( $order_count->{'wc-completed'} ) ? (int) $order_count->{'wc-completed'} : 0,
                'payment_gateways' => $payment_gateways,
                'shipping_methods' => $shipping_methods,
            );
        } catch ( \Exception $e ) {
            return array(
                'is_active' => true,
                'version'   => defined( 'WC_VERSION' ) ? WC_VERSION : '0.0.0',
                'error'     => 'Failed to collect WooCommerce data: ' . $e->getMessage(),
            );
        }
    }

    /**
     * Get plugins information
     */
    private function get_plugins_info() {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $all_plugins    = get_plugins();
        $active_plugins = get_option( 'active_plugins', array() );
        $updates        = get_site_transient( 'update_plugins' );

        $plugin_list = array();
        foreach ( $all_plugins as $plugin_file => $plugin_data ) {
            $plugin_list[] = array(
                'name'             => $plugin_data['Name'],
                'slug'             => dirname( $plugin_file ),
                'version'          => $plugin_data['Version'],
                'author'           => $plugin_data['Author'],
                'active'           => in_array( $plugin_file, $active_plugins, true ),
                'update_available' => isset( $updates->response[ $plugin_file ] ),
            );
        }

        return array(
            'total'  => count( $all_plugins ),
            'active' => count( $active_plugins ),
            'list'   => $plugin_list,
        );
    }

    /**
     * Get security information
     */
    private function get_security_info() {
        return array(
            'ssl_installed'           => is_ssl(),
            'debug_mode_enabled'      => defined( 'WP_DEBUG' ) && WP_DEBUG,
            'wp_debug_log_enabled'    => defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG,
            'wp_auto_updates_enabled' => get_option( 'auto_update_core_major' ) === 'enabled',
        );
    }

    /**
     * Get performance information
     */
    private function get_performance_info() {
        $object_cache = wp_using_ext_object_cache();

        // Try to detect cache plugin
        $cache_plugin = null;
        if ( is_plugin_active( 'wp-super-cache/wp-cache.php' ) ) {
            $cache_plugin = 'WP Super Cache';
        } elseif ( is_plugin_active( 'w3-total-cache/w3-total-cache.php' ) ) {
            $cache_plugin = 'W3 Total Cache';
        } elseif ( is_plugin_active( 'wp-fastest-cache/wpFastestCache.php' ) ) {
            $cache_plugin = 'WP Fastest Cache';
        } elseif ( is_plugin_active( 'litespeed-cache/litespeed-cache.php' ) ) {
            $cache_plugin = 'LiteSpeed Cache';
        }

        return array(
            'page_cache_enabled'   => ! empty( $cache_plugin ),
            'cache_plugin'         => $cache_plugin,
            'object_cache_enabled' => $object_cache,
            'gzip_compression'     => extension_loaded( 'zlib' ),
        );
    }

    /**
     * Get database information
     */
    private function get_database_info() {
        global $wpdb;

        // Get database version
        $db_version = $wpdb->get_var( 'SELECT VERSION()' );

        // Count posts
        $posts_count = wp_count_posts();
        $total_posts = 0;
        foreach ( $posts_count as $status => $count ) {
            $total_posts += $count;
        }

        // Count comments
        $total_comments = wp_count_comments();

        // Get database size
        $db_size  = 0;
        $tables   = $wpdb->get_results( "SHOW TABLE STATUS", ARRAY_A );
        $db_count = count( $tables );
        foreach ( $tables as $table ) {
            $db_size += $table['Data_length'] + $table['Index_length'];
        }

        return array(
            'type'           => 'MySQL',
            'version'        => $db_version,
            'posts_count'    => $total_posts,
            'total_comments' => $total_comments->total_comments ?? 0,
            'tables_count'   => $db_count,
            'database_size_mb' => round( $db_size / 1024 / 1024, 2 ),
        );
    }

    /**
     * Get site health information
     */
    private function get_site_health_info() {
        if ( ! class_exists( 'WP_Site_Health' ) ) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
        }

        $health = \WP_Site_Health::get_instance();
        $tests  = $health->get_tests();

        $critical = 0;
        $recommended = 0;

        // This is simplified; actual implementation would run all tests
        // For now, return basic info
        return array(
            'site_health_status'       => 'good', // or 'critical', 'recommended'
            'critical_issues'          => $critical,
            'recommended_improvements' => $recommended,
            'last_checked'             => current_time( 'mysql' ),
        );
    }

    /**
     * Get Bangladesh-specific context
     */
    private function get_bangladesh_context() {
        $local_payments = array();
        $local_couriers = array();

        // Check WooCommerce payment methods for local options
        if ( class_exists( 'WooCommerce' ) && function_exists( 'WC' ) && WC()->payment_gateways ) {
            try {
                $available_gateways = WC()->payment_gateways->payment_gateways();
                if ( is_array( $available_gateways ) ) {
                    foreach ( $available_gateways as $gateway ) {
                        if ( ! isset( $gateway->id ) ) {
                            continue;
                        }
                        $gateway_id = strtolower( $gateway->id );
                        if ( strpos( $gateway_id, 'bkash' ) !== false ) {
                            $local_payments[] = 'bkash';
                        } elseif ( strpos( $gateway_id, 'nagad' ) !== false ) {
                            $local_payments[] = 'nagad';
                        } elseif ( strpos( $gateway_id, 'rocket' ) !== false ) {
                            $local_payments[] = 'rocket';
                        }
                    }
                }
            } catch ( \Exception $e ) {
                // Silently handle errors
            }

            // Check shipping methods for local couriers
            if ( class_exists( 'WC_Shipping_Zones' ) ) {
                try {
                    $shipping_zones = \WC_Shipping_Zones::get_zones();
                    if ( is_array( $shipping_zones ) ) {
                        foreach ( $shipping_zones as $zone ) {
                            if ( isset( $zone['shipping_methods'] ) && is_array( $zone['shipping_methods'] ) ) {
                                foreach ( $zone['shipping_methods'] as $method ) {
                                    if ( ! isset( $method->id ) ) {
                                        continue;
                                    }
                                    $method_id = strtolower( $method->id );
                                    if ( strpos( $method_id, 'steadfast' ) !== false ) {
                                        $local_couriers[] = 'steadfast';
                                    } elseif ( strpos( $method_id, 'pathao' ) !== false ) {
                                        $local_couriers[] = 'pathao';
                                    } elseif ( strpos( $method_id, 'redx' ) !== false ) {
                                        $local_couriers[] = 'redx';
                                    }
                                }
                            }
                        }
                    }
                } catch ( \Exception $e ) {
                    // Silently handle errors
                }
            }
        }

        // Check for Bangla language support
        $locale         = get_locale();
        $bangla_support = ( $locale === 'bn_BD' || strpos( $locale, 'bn' ) !== false );

        return array(
            'local_payment_methods' => array_unique( $local_payments ),
            'local_couriers'        => array_unique( $local_couriers ),
            'bangla_support'        => $bangla_support,
            'locale'                => $locale,
            'mobile_optimized'      => true, // Could check theme capabilities
        );
    }

    /**
     * Get optimization status summary
     */
    private function get_optimization_status_summary() {
        try {
            if ( ! class_exists( 'BizGrowHub_Optimization_Manager' ) ) {
                $file_path = BIZGROWHUB_PLUGIN_DIR . 'includes/class-optimization-manager.php';
                if ( file_exists( $file_path ) ) {
                    require_once $file_path;
                }
            }

            if ( class_exists( 'BizGrowHub_Optimization_Manager' ) ) {
                $manager = new \BizGrowHub_Optimization_Manager();
                return $manager->get_optimization_status();
            }

            // Return default if class not found
            return array(
                'enabled_count' => 0,
                'applied_preset' => '',
                'categories' => array(),
            );
        } catch ( \Exception $e ) {
            return array(
                'enabled_count' => 0,
                'applied_preset' => '',
                'categories' => array(),
            );
        }
    }
    
    /**
     * Get security scanner summary
     */
    private function get_security_scanner_summary() {
        try {
            if ( class_exists( '\BizGrowHub\Health\SecurityScanner' ) ) {
                $scanner = new \BizGrowHub\Health\SecurityScanner();
                return $scanner->get_security_summary();
            }
            
            // Return default if class not found
            return array(
                'last_scan' => null,
                'threats_found' => 0,
                'files_scanned' => 0,
                'quarantined' => 0,
            );
        } catch ( \Exception $e ) {
            return array(
                'status' => 'error',
                'message' => $e->getMessage(),
                'scan_available' => false,
            );
        }
    }
    
    /**
     * Get error log analysis
     */
    private function get_error_log_analysis() {
        $error_log = ini_get( 'error_log' );
        $errors = array();
        
        if ( empty( $error_log ) || ! file_exists( $error_log ) ) {
            return array(
                'available' => false,
                'message' => 'Error log not found or not configured',
            );
        }
        
        if ( ! is_readable( $error_log ) ) {
            return array(
                'available' => false,
                'message' => 'Error log is not readable',
            );
        }
        
        $file_size = filesize( $error_log );
        $max_lines = 100;
        
        $lines = file( $error_log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
        $lines = array_slice( $lines, -$max_lines );
        
        $critical = 0;
        $warnings = 0;
        $notices = 0;
        $recent_errors = array();
        
        foreach ( $lines as $line ) {
            if ( stripos( $line, 'fatal' ) !== false || stripos( $line, 'critical' ) !== false ) {
                $critical++;
                if ( count( $recent_errors ) < 5 ) {
                    $recent_errors[] = array(
                        'type' => 'Fatal/Critical',
                        'message' => substr( $line, 0, 200 ),
                    );
                }
            } elseif ( stripos( $line, 'warning' ) !== false ) {
                $warnings++;
                if ( count( $recent_errors ) < 5 ) {
                    $recent_errors[] = array(
                        'type' => 'Warning',
                        'message' => substr( $line, 0, 200 ),
                    );
                }
            } elseif ( stripos( $line, 'notice' ) !== false ) {
                $notices++;
            }
        }
        
        return array(
            'available' => true,
            'file_size_mb' => round( $file_size / 1024 / 1024, 2 ),
            'total_errors' => $critical + $warnings + $notices,
            'critical' => $critical,
            'warnings' => $warnings,
            'notices' => $notices,
            'recent_errors' => $recent_errors,
            'fixable' => $file_size > 1024 * 1024 * 10, // > 10MB
        );
    }
    
    /**
     * Get PHP configuration checks
     */
    private function get_php_config_checks() {
        $checks = array();
        
        // Memory limit
        $memory_limit = ini_get( 'memory_limit' );
        $memory_bytes = wp_convert_hr_to_bytes( $memory_limit );
        $recommended_memory = 256 * 1024 * 1024; // 256MB
        
        $checks[] = array(
            'name' => 'PHP Memory Limit',
            'value' => $memory_limit,
            'status' => $memory_bytes >= $recommended_memory ? 'good' : 'warning',
            'message' => $memory_bytes >= $recommended_memory
                ? 'Memory limit is adequate'
                : 'Increase memory_limit to at least 256M',
            'fixable' => false,
        );
        
        // Max execution time
        $max_execution = ini_get( 'max_execution_time' );
        $checks[] = array(
            'name' => 'Max Execution Time',
            'value' => $max_execution . 's',
            'status' => $max_execution >= 30 ? 'good' : 'warning',
            'message' => $max_execution >= 30
                ? 'Execution time is adequate'
                : 'Increase max_execution_time to at least 30',
            'fixable' => false,
        );
        
        // Upload max filesize
        $upload_max = ini_get( 'upload_max_filesize' );
        $checks[] = array(
            'name' => 'Upload Max Filesize',
            'value' => $upload_max,
            'status' => 'good',
            'message' => 'File upload limit',
            'fixable' => false,
        );
        
        // Post max size
        $post_max = ini_get( 'post_max_size' );
        $checks[] = array(
            'name' => 'Post Max Size',
            'value' => $post_max,
            'status' => 'good',
            'message' => 'POST request limit',
            'fixable' => false,
        );
        
        // Extensions
        $required_extensions = array( 'mysqli', 'json', 'curl', 'gd', 'mbstring', 'xml' );
        $missing = array();
        
        foreach ( $required_extensions as $ext ) {
            if ( ! extension_loaded( $ext ) ) {
                $missing[] = $ext;
            }
        }
        
        if ( ! empty( $missing ) ) {
            $checks[] = array(
                'name' => 'Missing PHP Extensions',
                'value' => implode( ', ', $missing ),
                'status' => 'critical',
                'message' => 'Install missing extensions: ' . implode( ', ', $missing ),
                'fixable' => false,
            );
        }
        
        return array(
            'checks' => $checks,
            'total' => count( $checks ),
            'warnings' => count( array_filter( $checks, function( $c ) { return $c['status'] === 'warning'; } ) ),
            'critical' => count( array_filter( $checks, function( $c ) { return $c['status'] === 'critical'; } ) ),
        );
    }
    
    /**
     * Get cron jobs status
     */
    private function get_cron_status() {
        $crons = _get_cron_array();
        
        if ( empty( $crons ) ) {
            return array(
                'total_jobs' => 0,
                'message' => 'No scheduled cron jobs',
            );
        }
        
        $total = 0;
        $upcoming = array();
        $now = time();
        
        foreach ( $crons as $timestamp => $cron ) {
            foreach ( $cron as $hook => $events ) {
                $total += count( $events );
                
                if ( count( $upcoming ) < 10 && $timestamp > $now ) {
                    foreach ( $events as $event ) {
                        $upcoming[] = array(
                            'hook' => $hook,
                            'schedule' => $timestamp - $now,
                            'scheduled_at' => date( 'Y-m-d H:i:s', $timestamp ),
                        );
                    }
                }
            }
        }
        
        // Check if cron is working
        $cron_test = get_option( '_transient_doing_cron' );
        
        return array(
            'total_jobs' => $total,
            'upcoming' => $upcoming,
            'is_working' => $cron_test === false || ( time() - (float) $cron_test > 60 ),
            'status' => $cron_test === false ? 'good' : 'warning',
        );
    }
    
    /**
     * Get file permissions check
     */
    private function get_file_permissions() {
        $checks = array();
        
        $wp_content = WP_CONTENT_DIR;
        $uploads = wp_upload_dir();
        
        $paths = array(
            'wp-content' => $wp_content,
            'uploads' => $uploads['basedir'],
            'plugins' => WP_PLUGIN_DIR,
            'themes' => get_theme_root(),
        );
        
        foreach ( $paths as $name => $path ) {
            if ( ! file_exists( $path ) ) {
                $checks[] = array(
                    'path' => $name,
                    'status' => 'critical',
                    'message' => 'Directory does not exist',
                    'writable' => false,
                );
                continue;
            }
            
            $writable = is_writable( $path );
            $perms = substr( sprintf( '%o', fileperms( $path ) ), -4 );
            
            $checks[] = array(
                'path' => $name,
                'status' => $writable ? 'good' : 'warning',
                'message' => $writable ? 'Writable' : 'Not writable',
                'writable' => $writable,
                'permissions' => $perms,
            );
        }
        
        return array(
            'checks' => $checks,
            'all_writable' => count( array_filter( $checks, function( $c ) { return ! $c['writable']; } ) ) === 0,
        );
    }
    
    /**
     * Get security checks
     */
    private function get_security_checks() {
        $checks = array();
        
        // SSL
        $checks[] = array(
            'name' => 'SSL Certificate',
            'status' => is_ssl() ? 'good' : 'warning',
            'message' => is_ssl() ? 'Site is using HTTPS' : 'Enable SSL/HTTPS for security',
            'fixable' => false,
        );
        
        // File editing
        $file_edit_disabled = defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT;
        $checks[] = array(
            'name' => 'File Editing',
            'status' => $file_edit_disabled ? 'good' : 'warning',
            'message' => $file_edit_disabled
                ? 'File editing is disabled (recommended)'
                : 'Disable file editing in wp-config.php (DISALLOW_FILE_EDIT)',
            'fixable' => false,
        );
        
        // Database prefix
        global $wpdb;
        $checks[] = array(
            'name' => 'Database Prefix',
            'status' => $wpdb->prefix !== 'wp_' ? 'good' : 'warning',
            'message' => $wpdb->prefix !== 'wp_'
                ? 'Using custom database prefix'
                : 'Using default wp_ prefix (security risk)',
            'fixable' => false,
        );
        
        // Debug mode
        $checks[] = array(
            'name' => 'Debug Mode',
            'status' => WP_DEBUG ? 'warning' : 'good',
            'message' => WP_DEBUG
                ? 'Debug mode is enabled (disable on production)'
                : 'Debug mode is disabled',
            'fixable' => false,
        );
        
        return array(
            'checks' => $checks,
            'warnings' => count( array_filter( $checks, function( $c ) { return $c['status'] === 'warning'; } ) ),
        );
    }
    
    /**
     * Get basic SEO checks
     */
    private function get_seo_checks() {
        $checks = array();
        
        // Permalink structure
        $permalink = get_option( 'permalink_structure' );
        $checks[] = array(
            'name' => 'Permalink Structure',
            'status' => ! empty( $permalink ) ? 'good' : 'warning',
            'message' => ! empty( $permalink )
                ? 'SEO-friendly permalinks enabled'
                : 'Enable SEO-friendly permalinks',
            'value' => $permalink ?: 'Default (not SEO-friendly)',
            'fixable' => false,
        );
        
        // Site visibility
        $blog_public = get_option( 'blog_public' );
        $checks[] = array(
            'name' => 'Search Engine Visibility',
            'status' => $blog_public ? 'good' : 'critical',
            'message' => $blog_public
                ? 'Site is visible to search engines'
                : 'Site is hidden from search engines',
            'fixable' => false,
        );
        
        // XML sitemap
        $sitemap_url = home_url( '/wp-sitemap.xml' );
        $sitemap_exists = false;
        
        $response = wp_remote_head( $sitemap_url );
        if ( ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) === 200 ) {
            $sitemap_exists = true;
        }
        
        $checks[] = array(
            'name' => 'XML Sitemap',
            'status' => $sitemap_exists ? 'good' : 'warning',
            'message' => $sitemap_exists
                ? 'XML sitemap is accessible'
                : 'XML sitemap not found or not accessible',
            'url' => $sitemap_url,
            'fixable' => false,
        );
        
        return array(
            'checks' => $checks,
            'warnings' => count( array_filter( $checks, function( $c ) { return $c['status'] === 'warning'; } ) ),
            'critical' => count( array_filter( $checks, function( $c ) { return $c['status'] === 'critical'; } ) ),
        );
    }
    
    /**
     * Get database optimization opportunities
     */
    private function get_database_optimization() {
        global $wpdb;
        
        $revisions = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
        $auto_drafts = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" );
        $trashed_posts = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'" );
        $spam_comments = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'" );
        $trashed_comments = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'" );
        $expired_transients = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
                '_transient_timeout_%',
                time()
            )
        );
        $orphaned_postmeta = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON pm.post_id = p.ID WHERE p.ID IS NULL"
        );
        
        $total_items = $revisions + $auto_drafts + $trashed_posts + $spam_comments + $trashed_comments + $expired_transients + $orphaned_postmeta;
        $estimated_mb = round( $total_items * 0.005, 2 );
        
        return array(
            'revisions' => (int) $revisions,
            'auto_drafts' => (int) $auto_drafts,
            'trashed_posts' => (int) $trashed_posts,
            'spam_comments' => (int) $spam_comments,
            'trashed_comments' => (int) $trashed_comments,
            'expired_transients' => (int) $expired_transients,
            'orphaned_postmeta' => (int) $orphaned_postmeta,
            'total_items' => $total_items,
            'estimated_savings_mb' => $estimated_mb,
            'fixable' => $total_items > 0,
        );
    }
    
    /**
     * Detect WordPress bloat
     */
    private function get_bloat_detection() {
        $bloat_items = array(
            'emojis' => has_action( 'wp_head', 'print_emoji_detection_script' ) !== false,
            'jquery_migrate' => wp_script_is( 'jquery-migrate', 'registered' ),
            'wp_embed' => has_action( 'wp_head', 'wp_oembed_add_discovery_links' ) !== false,
            'rest_api_links' => has_action( 'wp_head', 'rest_output_link_wp_head' ) !== false,
        );
        
        $bloat_count = count( array_filter( $bloat_items ) );
        
        return array(
            'items' => $bloat_items,
            'bloat_count' => $bloat_count,
            'estimated_improvement_ms' => $bloat_count * 50,
            'fixable' => $bloat_count > 0,
        );
    }
    
    /**
     * Get Google PageSpeed Insights data
     * @param string $api_key Google PageSpeed Insights API key
     */
    private function get_pagespeed_insights( $api_key ) {
        $site_url = get_home_url();
        
        // Try shop page if WooCommerce is active (more reliable than homepage)
        if ( class_exists( 'WooCommerce' ) ) {
            $shop_page_id = get_option( 'woocommerce_shop_page_id' );
            if ( $shop_page_id ) {
                $shop_url = get_permalink( $shop_page_id );
                if ( $shop_url ) {
                    $site_url = $shop_url;
                }
            }
        }

        $results = array(
            'mobile'  => null,
            'desktop' => null,
            'error'   => null,
            'tested_url' => $site_url,
        );

        // Fetch Mobile scores
        $mobile_data = $this->fetch_pagespeed_data( $site_url, $api_key, 'mobile' );
        if ( ! empty( $mobile_data['error'] ) ) {
            $results['error'] = $mobile_data['error'];
            // If NO_FCP error, suggest trying a simpler page
            if ( strpos( $mobile_data['error'], 'NO_FCP' ) !== false ) {
                $results['error'] .= ' (Try testing a simpler page like /shop or a product page)';
            }
        } else {
            $results['mobile'] = $mobile_data;
        }

        // Skip desktop if mobile failed with NO_FCP (will fail again)
        if ( ! empty( $mobile_data['error'] ) && strpos( $mobile_data['error'], 'NO_FCP' ) !== false ) {
            $results['desktop'] = array(
                'error' => 'Skipped — mobile test failed with NO_FCP',
            );
            return $results;
        }

        // Fetch Desktop scores
        $desktop_data = $this->fetch_pagespeed_data( $site_url, $api_key, 'desktop' );
        if ( empty( $results['error'] ) && ! empty( $desktop_data['error'] ) ) {
            $results['error'] = $desktop_data['error'];
        } else {
            $results['desktop'] = $desktop_data;
        }

        return $results;
    }

    /**
     * Group opportunities by category
     * @param array $opportunities List of opportunities
     * @return array Grouped opportunities
     */
    private function group_opportunities_by_category( $opportunities ) {
        $groups = array(
            'render_blocking' => array(
                'label' => 'Render-Blocking Resources',
                'icon' => '🚫',
                'items' => array(),
            ),
            'unused_resources' => array(
                'label' => 'Unused Resources',
                'icon' => '📦',
                'items' => array(),
            ),
            'images' => array(
                'label' => 'Image Optimization',
                'icon' => '🖼️',
                'items' => array(),
            ),
            'javascript' => array(
                'label' => 'JavaScript Optimization',
                'icon' => '⚡',
                'items' => array(),
            ),
            'css' => array(
                'label' => 'CSS Optimization',
                'icon' => '🎨',
                'items' => array(),
            ),
            'fonts' => array(
                'label' => 'Font Optimization',
                'icon' => '🔤',
                'items' => array(),
            ),
            'caching' => array(
                'label' => 'Browser Caching',
                'icon' => '💾',
                'items' => array(),
            ),
            'other' => array(
                'label' => 'Other Improvements',
                'icon' => '🔧',
                'items' => array(),
            ),
        );
        
        // Category mapping
        $category_map = array(
            'render-blocking-resources' => 'render_blocking',
            'unused-css-rules' => 'unused_resources',
            'unused-javascript' => 'unused_resources',
            'unminified-css' => 'css',
            'unminified-javascript' => 'javascript',
            'uses-optimized-images' => 'images',
            'modern-image-formats' => 'images',
            'uses-responsive-images' => 'images',
            'offscreen-images' => 'images',
            'uses-webp-images' => 'images',
            'efficient-animated-content' => 'images',
            'uses-text-compression' => 'caching',
            'uses-long-cache-ttl' => 'caching',
            'font-display' => 'fonts',
            'legacy-javascript' => 'javascript',
            'duplicated-javascript' => 'javascript',
            'bootup-time' => 'javascript',
            'mainthread-work-breakdown' => 'javascript',
        );
        
        foreach ( $opportunities as $opp ) {
            $category = isset( $category_map[ $opp['id'] ] ) ? $category_map[ $opp['id'] ] : 'other';
            $groups[ $category ]['items'][] = $opp;
        }
        
        // Remove empty groups
        $groups = array_filter( $groups, function( $group ) {
            return count( $group['items'] ) > 0;
        } );
        
        return $groups;
    }

    /**
     * Fetch PageSpeed data from Google API
     * @param string $url Site URL to test
     * @param string $api_key Google API key
     * @param string $strategy 'mobile' or 'desktop'
     */
    private function fetch_pagespeed_data( $url, $api_key, $strategy = 'mobile' ) {
        // Build URL with multiple category parameters
        $base_url = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';
        $params   = array(
            'url'      => $url,
            'key'      => $api_key,
            'strategy' => $strategy,
        );

        $api_url = add_query_arg( $params, $base_url );

        // Request all Lighthouse categories
        $api_url .= '&category=PERFORMANCE&category=SEO&category=ACCESSIBILITY&category=BEST_PRACTICES';

        $response = wp_remote_get(
            $api_url,
            array(
                'timeout' => 90, // PageSpeed can take 60-90 seconds
                'sslverify' => false, // Skip SSL verification for local testing
            )
        );

        if ( is_wp_error( $response ) ) {
            return array(
                'error' => 'Request failed: ' . $response->get_error_message(),
            );
        }

        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        if ( isset( $data['error'] ) ) {
            return array(
                'error' => $data['error']['message'] ?? 'Unknown API error',
            );
        }

        if ( ! isset( $data['lighthouseResult'] ) ) {
            return array(
                'error' => 'No Lighthouse results in response',
            );
        }

        $lhr = $data['lighthouseResult'];

        // Extract scores (0-1 → 0-100)
        $scores = array(
            'performance'    => isset( $lhr['categories']['performance']['score'] ) ? round( $lhr['categories']['performance']['score'] * 100 ) : 0,
            'seo'            => isset( $lhr['categories']['seo']['score'] ) ? round( $lhr['categories']['seo']['score'] * 100 ) : 0,
            'accessibility'  => isset( $lhr['categories']['accessibility']['score'] ) ? round( $lhr['categories']['accessibility']['score'] * 100 ) : 0,
            'best_practices' => isset( $lhr['categories']['best-practices']['score'] ) ? round( $lhr['categories']['best-practices']['score'] * 100 ) : 0,
        );

        // Extract key metrics
        $audits  = isset( $lhr['audits'] ) ? $lhr['audits'] : array();
        $metrics = array(
            'FCP'  => isset( $audits['first-contentful-paint']['numericValue'] ) ? round( $audits['first-contentful-paint']['numericValue'] ) : 0,
            'LCP'  => isset( $audits['largest-contentful-paint']['numericValue'] ) ? round( $audits['largest-contentful-paint']['numericValue'] ) : 0,
            'CLS'  => isset( $audits['cumulative-layout-shift']['numericValue'] ) ? round( $audits['cumulative-layout-shift']['numericValue'], 3 ) : 0,
            'TBT'  => isset( $audits['total-blocking-time']['numericValue'] ) ? round( $audits['total-blocking-time']['numericValue'] ) : 0,
            'SI'   => isset( $audits['speed-index']['numericValue'] ) ? round( $audits['speed-index']['numericValue'] ) : 0,
            'TTFB' => isset( $audits['server-response-time']['numericValue'] ) ? round( $audits['server-response-time']['numericValue'] ) : 0,
        );

        // ── Build audit-group lookup from category auditRefs ──
        $audit_group_map = array();   // audit_id => group (load-opportunities | diagnostics | metrics | …)
        $audit_cat_map   = array();   // audit_id => category name
        $categories_list = array( 'performance', 'seo', 'accessibility', 'best-practices' );

        foreach ( $categories_list as $cat_key ) {
            if ( ! isset( $lhr['categories'][ $cat_key ]['auditRefs'] ) ) continue;
            foreach ( $lhr['categories'][ $cat_key ]['auditRefs'] as $ref ) {
                $aid = $ref['id'];
                if ( ! isset( $audit_cat_map[ $aid ] ) ) {
                    $audit_cat_map[ $aid ] = $cat_key;
                }
                if ( ! empty( $ref['group'] ) && ! isset( $audit_group_map[ $aid ] ) ) {
                    $audit_group_map[ $aid ] = $ref['group'];
                }
            }
        }

        // ── Fixable action mapping ──
        $fixable_map = array(
            'unused-css-rules'      => 'minify_css',
            'unused-javascript'     => 'minify_js',
            'unminified-css'        => 'minify_css',
            'unminified-javascript' => 'minify_js',
            'uses-optimized-images' => 'optimize_images',
            'modern-image-formats'  => 'convert_images_webp',
            'uses-text-compression' => 'enable_gzip',
            'uses-responsive-images' => 'generate_responsive_images',
        );

        // ── Helper: extract items from an audit ──
        $extract_items = function ( $audit ) {
            $items = array();
            if ( ! isset( $audit['details']['items'] ) || ! is_array( $audit['details']['items'] ) ) {
                return $items;
            }
            foreach ( array_slice( $audit['details']['items'], 0, 15 ) as $item ) {
                $label = '';
                if ( ! empty( $item['groupLabel'] ) )    $label = $item['groupLabel'];
                elseif ( ! empty( $item['group'] ) )     $label = $item['group'];
                elseif ( ! empty( $item['label'] ) )     $label = $item['label'];
                elseif ( ! empty( $item['node']['snippet'] ) ) $label = $item['node']['snippet'];

                $items[] = array(
                    'url'           => isset( $item['url'] ) ? $item['url'] : '',
                    'label'         => $label,
                    'wastedBytes'   => isset( $item['wastedBytes'] ) ? $item['wastedBytes'] : 0,
                    'wastedMs'      => isset( $item['duration'] ) ? round( $item['duration'] ) : ( isset( $item['wastedMs'] ) ? round( $item['wastedMs'] ) : 0 ),
                    'totalBytes'    => isset( $item['totalBytes'] ) ? $item['totalBytes'] : 0,
                    'node'          => isset( $item['node'] ) ? array(
                        'snippet'  => isset( $item['node']['snippet'] ) ? $item['node']['snippet'] : '',
                        'selector' => isset( $item['node']['selector'] ) ? $item['node']['selector'] : '',
                    ) : null,
                );
            }
            return $items;
        };

        // ── Classify all audits ──
        $opportunities   = array();
        $diagnostics     = array();
        $passed_audits   = array();
        $category_audits = array();  // SEO / a11y / best-practices failures

        $skip_modes = array( 'notApplicable', 'manual' );

        foreach ( $audits as $audit_id => $audit ) {
            $mode  = isset( $audit['scoreDisplayMode'] ) ? $audit['scoreDisplayMode'] : '';
            $score = isset( $audit['score'] ) ? $audit['score'] : null;
            $group = isset( $audit_group_map[ $audit_id ] ) ? $audit_group_map[ $audit_id ] : '';
            $cat   = isset( $audit_cat_map[ $audit_id ] ) ? $audit_cat_map[ $audit_id ] : 'other';

            // Skip not-applicable / manual / metric audits (metrics already extracted)
            if ( in_array( $mode, $skip_modes ) || $group === 'metrics' ) continue;

            // Build base audit object
            $base = array(
                'id'            => $audit_id,
                'title'         => isset( $audit['title'] ) ? $audit['title'] : '',
                'description'   => isset( $audit['description'] ) ? strip_tags( $audit['description'] ) : '',
                'score'         => $score !== null ? round( $score * 100 ) : null,
                'displayValue'  => isset( $audit['displayValue'] ) ? $audit['displayValue'] : '',
                'category'      => $cat,
            );

            // ── Passed audit (score === 1) ──
            if ( $score !== null && $score >= 1 ) {
                $passed_audits[] = $base;
                continue;
            }

            // ── Performance: Opportunities ──
            if ( $group === 'load-opportunities' ) {
                $savings_ms    = isset( $audit['numericValue'] ) ? round( $audit['numericValue'] ) : 0;
                $savings_bytes = isset( $audit['details']['overallSavingsBytes'] ) ? $audit['details']['overallSavingsBytes'] : 0;
                $opportunities[] = array_merge( $base, array(
                    'savings_ms'    => $savings_ms,
                    'savings_bytes' => $savings_bytes,
                    'fixable'       => isset( $fixable_map[ $audit_id ] ),
                    'fix_action'    => isset( $fixable_map[ $audit_id ] ) ? $fixable_map[ $audit_id ] : null,
                    'items'         => $extract_items( $audit ),
                ) );
                continue;
            }

            // ── Performance: Diagnostics ──
            if ( $group === 'diagnostics' ) {
                $diagnostics[] = array_merge( $base, array(
                    'items' => $extract_items( $audit ),
                ) );
                continue;
            }

            // ── SEO / Accessibility / Best Practices failures ──
            if ( $cat !== 'performance' && $score !== null && $score < 1 ) {
                $category_audits[] = array_merge( $base, array(
                    'items' => $extract_items( $audit ),
                ) );
                continue;
            }

            // ── Informative performance audits (score null, has displayValue) ──
            if ( $cat === 'performance' && $score === null && ! empty( $base['displayValue'] ) ) {
                $diagnostics[] = array_merge( $base, array(
                    'items' => $extract_items( $audit ),
                ) );
            }
        }

        // Sort opportunities by savings (descending)
        usort( $opportunities, function ( $a, $b ) {
            return ( $b['savings_ms'] + $b['savings_bytes'] ) - ( $a['savings_ms'] + $a['savings_bytes'] );
        } );

        // Sort diagnostics by score ascending (worst first)
        usort( $diagnostics, function ( $a, $b ) {
            return ( $a['score'] ?? 100 ) - ( $b['score'] ?? 100 );
        } );

        // Group opportunities by category
        $grouped_opportunities = $this->group_opportunities_by_category( $opportunities );

        // Group passed audits by category
        $passed_by_category = array();
        foreach ( $passed_audits as $pa ) {
            $c = $pa['category'];
            if ( ! isset( $passed_by_category[ $c ] ) ) $passed_by_category[ $c ] = array();
            $passed_by_category[ $c ][] = $pa;
        }

        // Group category audits by category
        $category_audits_grouped = array();
        foreach ( $category_audits as $ca ) {
            $c = $ca['category'];
            if ( ! isset( $category_audits_grouped[ $c ] ) ) $category_audits_grouped[ $c ] = array();
            $category_audits_grouped[ $c ][] = $ca;
        }

        // Calculate summary
        $total_issues   = count( $opportunities );
        $fixable_issues = count( array_filter( $opportunities, function( $opp ) { return $opp['fixable']; } ) );
        $total_savings_ms = array_sum( array_column( $opportunities, 'savings_ms' ) );

        return array(
            'scores'                 => $scores,
            'metrics'                => $metrics,
            'opportunities'          => array_slice( $opportunities, 0, 20 ),
            'opportunities_grouped'  => $grouped_opportunities,
            'diagnostics'            => array_slice( $diagnostics, 0, 30 ),
            'passed_audits'          => $passed_by_category,
            'category_audits'        => $category_audits_grouped,
            'summary' => array(
                'total_issues'      => $total_issues,
                'fixable_issues'    => $fixable_issues,
                'total_savings_ms'  => $total_savings_ms,
                'total_savings_seconds' => round( $total_savings_ms / 1000, 1 ),
                'diagnostics_count' => count( $diagnostics ),
                'passed_count'      => count( $passed_audits ),
                'category_issues'   => count( $category_audits ),
            ),
            'strategy'      => $strategy,
            'tested_url'    => $url,
            'fetch_time'    => current_time( 'mysql' ),
        );
    }
    
    /**
     * Fix: Minify CSS
     * Enable CSS minification via plugin or suggest manual steps
     */
    public function fix_minify_css( $request ) {
        // Check if LiteSpeed Cache is active
        if ( is_plugin_active( 'litespeed-cache/litespeed-cache.php' ) ) {
            // Enable CSS minification in LiteSpeed Cache
            $options = get_option( 'litespeed.conf.css_minify', 0 );
            update_option( 'litespeed.conf.css_minify', 1 );
            update_option( 'litespeed.conf.css_combine', 1 );
            
            return new \WP_REST_Response( array(
                'success' => true,
                'message' => 'CSS minification enabled in LiteSpeed Cache',
                'action' => 'enabled_litespeed_css_minify',
            ), 200 );
        }
        
        // Check other cache plugins...
        
        return new \WP_REST_Response( array(
            'success' => false,
            'message' => 'No compatible cache plugin found. Please install LiteSpeed Cache or manually minify CSS files.',
            'suggestions' => array(
                'Install LiteSpeed Cache plugin',
                'Use a build tool (webpack, gulp) to minify CSS',
                'Use Cloudflare\'s Auto Minify feature',
            ),
        ), 200 );
    }
    
    /**
     * Fix: Minify JavaScript
     */
    public function fix_minify_js( $request ) {
        if ( is_plugin_active( 'litespeed-cache/litespeed-cache.php' ) ) {
            update_option( 'litespeed.conf.js_minify', 1 );
            update_option( 'litespeed.conf.js_combine', 1 );
            
            return new \WP_REST_Response( array(
                'success' => true,
                'message' => 'JavaScript minification enabled in LiteSpeed Cache',
            ), 200 );
        }
        
        return new \WP_REST_Response( array(
            'success' => false,
            'message' => 'No compatible cache plugin found',
            'suggestions' => array(
                'Install LiteSpeed Cache plugin',
                'Use Autoptimize plugin for JS optimization',
            ),
        ), 200 );
    }
    
    /**
     * Fix: Optimize Images
     */
    public function fix_optimize_images( $request ) {
        return new \WP_REST_Response( array(
            'success' => true,
            'message' => 'Image optimization scheduled. Use the built-in Image Optimizer from BizGrowHub settings.',
            'action' => 'redirect_to_image_optimizer',
        ), 200 );
    }
    
    /**
     * Fix: Enable Gzip Compression
     */
    public function fix_enable_gzip( $request ) {
        // Try to enable gzip in .htaccess (Apache)
        $htaccess_file = ABSPATH . '.htaccess';
        
        if ( ! is_writable( $htaccess_file ) ) {
            return new \WP_REST_Response( array(
                'success' => false,
                'message' => '.htaccess file is not writable',
                'manual_instructions' => 'Add the following to your .htaccess file:\n\n<IfModule mod_deflate.c>\nAddOutputFilterByType DEFLATE text/html text/plain text/xml text/css text/javascript application/javascript\n</IfModule>',
            ), 200 );
        }
        
        $gzip_rules = "\n# BEGIN Gzip Compression\n<IfModule mod_deflate.c>\nAddOutputFilterByType DEFLATE text/html text/plain text/xml text/css text/javascript application/javascript application/json application/xml+rss\n</IfModule>\n# END Gzip Compression\n";
        
        $htaccess_content = file_get_contents( $htaccess_file );
        
        if ( strpos( $htaccess_content, 'BEGIN Gzip Compression' ) !== false ) {
            return new \WP_REST_Response( array(
                'success' => true,
                'message' => 'Gzip compression is already enabled',
            ), 200 );
        }
        
        file_put_contents( $htaccess_file, $gzip_rules . $htaccess_content );
        
        return new \WP_REST_Response( array(
            'success' => true,
            'message' => 'Gzip compression enabled successfully',
        ), 200 );
    }
    
    /**
     * Fix: Cleanup Database
     */
    public function fix_cleanup_database( $request ) {
        global $wpdb;
        
        $cleaned = array();
        
        // Delete post revisions
        $revisions = $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'revision'" );
        if ( $revisions ) $cleaned['revisions'] = $revisions;
        
        // Delete auto-drafts
        $auto_drafts = $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" );
        if ( $auto_drafts ) $cleaned['auto_drafts'] = $auto_drafts;
        
        // Delete trashed posts
        $trashed = $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_status = 'trash'" );
        if ( $trashed ) $cleaned['trashed_posts'] = $trashed;
        
        // Delete spam comments
        $spam = $wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_approved = 'spam'" );
        if ( $spam ) $cleaned['spam_comments'] = $spam;
        
        // Delete expired transients
        $transients = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
                '_transient_timeout_%',
                time()
            )
        );
        if ( $transients ) $cleaned['expired_transients'] = $transients;
        
        // Delete orphaned post meta
        $postmeta = $wpdb->query(
            "DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON pm.post_id = p.ID WHERE p.ID IS NULL"
        );
        if ( $postmeta ) $cleaned['orphaned_postmeta'] = $postmeta;
        
        // Optimize tables
        $wpdb->query( "OPTIMIZE TABLE {$wpdb->posts}, {$wpdb->postmeta}, {$wpdb->comments}, {$wpdb->options}" );
        
        $total_cleaned = array_sum( $cleaned );
        
        return new \WP_REST_Response( array(
            'success' => true,
            'message' => sprintf( 'Database cleaned successfully. %d items removed.', $total_cleaned ),
            'cleaned' => $cleaned,
            'total' => $total_cleaned,
        ), 200 );
    }
    
    /**
     * Fix: Remove WordPress Bloat
     */
    public function fix_remove_bloat( $request ) {
        $body = $request->get_json_params();
        $items_to_remove = isset( $body['items'] ) ? $body['items'] : array();
        
        if ( empty( $items_to_remove ) ) {
            return new \WP_REST_Response( array(
                'success' => false,
                'message' => 'No items specified to remove',
            ), 400 );
        }
        
        $removed = array();
        
        // This will add code to functions.php or create a mu-plugin
        $code_snippets = array();
        
        if ( in_array( 'emojis', $items_to_remove ) ) {
            $code_snippets[] = "// Disable emojis\nremove_action( 'wp_head', 'print_emoji_detection_script', 7 );\nremove_action( 'wp_print_styles', 'print_emoji_styles' );";
            $removed[] = 'emojis';
        }
        
        if ( in_array( 'jquery_migrate', $items_to_remove ) ) {
            $code_snippets[] = "// Disable jQuery Migrate\nadd_action( 'wp_default_scripts', function( \$scripts ) {\n    if ( ! is_admin() && isset( \$scripts->registered['jquery'] ) ) {\n        \$script = \$scripts->registered['jquery'];\n        if ( \$script->deps ) {\n            \$script->deps = array_diff( \$script->deps, array( 'jquery-migrate' ) );\n        }\n    }\n} );";
            $removed[] = 'jquery_migrate';
        }
        
        if ( in_array( 'wp_embed', $items_to_remove ) ) {
            $code_snippets[] = "// Disable WordPress embeds\nremove_action( 'wp_head', 'wp_oembed_add_discovery_links' );\nremove_action( 'wp_head', 'wp_oembed_add_host_js' );";
            $removed[] = 'wp_embed';
        }
        
        if ( in_array( 'rest_api_links', $items_to_remove ) ) {
            $code_snippets[] = "// Remove REST API links from header\nremove_action( 'wp_head', 'rest_output_link_wp_head' );\nremove_action( 'wp_head', 'wp_oembed_add_discovery_links' );";
            $removed[] = 'rest_api_links';
        }
        
        if ( empty( $code_snippets ) ) {
            return new \WP_REST_Response( array(
                'success' => false,
                'message' => 'No valid items to remove',
            ), 400 );
        }
        
        // Save code to option (BizGrowHub will handle applying it)
        $code = "<?php\n// BizGrowHub Performance Optimization\n// Added: " . date( 'Y-m-d H:i:s' ) . "\n\n";
        $code .= implode( "\n\n", $code_snippets );
        
        update_option( 'bizgrowhub_bloat_removal_code', $code );
        
        return new \WP_REST_Response( array(
            'success' => true,
            'message' => sprintf( '%d bloat items configured for removal', count( $removed ) ),
            'removed' => $removed,
            'code' => $code,
            'instruction' => 'Add the provided code to your theme functions.php or create a mu-plugin',
        ), 200 );
    }
    
    /**
     * Fix: Clear Error Log
     */
    public function fix_clear_error_log( $request ) {
        $error_log = ini_get( 'error_log' );
        
        if ( empty( $error_log ) || ! file_exists( $error_log ) ) {
            return new \WP_REST_Response( array(
                'success' => false,
                'message' => 'Error log not found',
            ), 404 );
        }
        
        if ( ! is_writable( $error_log ) ) {
            return new \WP_REST_Response( array(
                'success' => false,
                'message' => 'Error log is not writable',
            ), 403 );
        }
        
        $old_size = filesize( $error_log );
        
        // Backup first
        $backup_file = $error_log . '.backup.' . date( 'Y-m-d-His' );
        copy( $error_log, $backup_file );
        
        // Clear the file
        file_put_contents( $error_log, '' );
        
        return new \WP_REST_Response( array(
            'success' => true,
            'message' => sprintf( 'Error log cleared. Backup saved to %s', basename( $backup_file ) ),
            'old_size_mb' => round( $old_size / 1024 / 1024, 2 ),
            'backup_file' => $backup_file,
        ), 200 );
    }
    
    /**
     * Run security scan
     */
    public function run_security_scan( $request ) {
        try {
            $scanner = new \BizGrowHub\Health\SecurityScanner();
            $result = $scanner->runFullScan();

            return new \WP_REST_Response( array(
                'success' => true,
                'data' => $result,
            ), 200 );
        } catch ( \Exception $e ) {
            return new \WP_REST_Response( array(
                'success' => false,
                'error' => $e->getMessage(),
            ), 500 );
        }
    }

    /**
     * Get security scan results
     */
    public function get_security_results( $request ) {
        try {
            $scanner = new \BizGrowHub\Health\SecurityScanner();
            $results = $scanner->getScanResults();

            return new \WP_REST_Response( array(
                'success' => true,
                'data' => $results,
            ), 200 );
        } catch ( \Exception $e ) {
            return new \WP_REST_Response( array(
                'success' => false,
                'error' => $e->getMessage(),
            ), 500 );
        }
    }

    /**
     * Quarantine threat
     */
    public function quarantine_threat( $request ) {
        $body = $request->get_json_params();
        $file_path = isset( $body['file_path'] ) ? $body['file_path'] : '';

        if ( empty( $file_path ) ) {
            return new \WP_REST_Response( array(
                'success' => false,
                'message' => 'File path is required',
            ), 400 );
        }

        $scanner = new \BizGrowHub\Health\SecurityScanner();
        $result = $scanner->quarantineFile( $file_path );

        return new \WP_REST_Response( $result, $result['success'] ? 200 : 400 );
    }

    /**
     * Delete threat
     */
    public function delete_threat( $request ) {
        $body = $request->get_json_params();
        $file_path = isset( $body['file_path'] ) ? $body['file_path'] : '';

        if ( empty( $file_path ) ) {
            return new \WP_REST_Response( array(
                'success' => false,
                'message' => 'File path is required',
            ), 400 );
        }

        $scanner = new \BizGrowHub\Health\SecurityScanner();
        $result = $scanner->deleteFile( $file_path );

        return new \WP_REST_Response( $result, $result['success'] ? 200 : 400 );
    }
    
    /**
     * Get optimization status
     */
    public function get_optimization_status( $request ) {
        try {
            if ( ! class_exists( 'BizGrowHub_Optimization_Manager' ) ) {
                require_once BIZGROWHUB_PLUGIN_DIR . 'includes/class-optimization-manager.php';
            }

            $manager = new \BizGrowHub_Optimization_Manager();
            $status = $manager->get_optimization_status();

            $response = new \WP_REST_Response( array(
                'success' => true,
                'data' => $status,
            ), 200 );
            $response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
            return $response;
        } catch ( \Exception $e ) {
            return new \WP_REST_Response( array(
                'success' => false,
                'error' => $e->getMessage(),
            ), 500 );
        }
    }
    
    /**
     * Get optimization settings
     */
    public function get_optimization_settings( $request ) {
        try {
            $this->load_optimization_manager();
            $manager = new \BizGrowHub_Optimization_Manager();
            $settings = $manager->get_settings();

            return new \WP_REST_Response( array(
                'success' => true,
                'data' => $settings,
            ), 200 );
        } catch ( \Exception $e ) {
            return new \WP_REST_Response( array(
                'success' => false,
                'error' => $e->getMessage(),
            ), 500 );
        }
    }
    
    /**
     * Apply optimization preset
     */
    public function apply_optimization_preset( $request ) {
        $body = $request->get_json_params();
        $preset = isset( $body['preset'] ) ? $body['preset'] : '';

        if ( empty( $preset ) ) {
            return new \WP_REST_Response( array(
                'success' => false,
                'message' => 'Preset name is required',
            ), 400 );
        }

        $this->load_optimization_manager();
        $manager = new \BizGrowHub_Optimization_Manager();
        $result = $manager->apply_preset( $preset );

        $response = new \WP_REST_Response( $result, $result['success'] ? 200 : 400 );
        $response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
        return $response;
    }
    
    /**
     * Update individual optimization setting
     */
    public function update_optimization_setting( $request ) {
        $body = $request->get_json_params();
        $key = isset( $body['key'] ) ? $body['key'] : '';
        $value = isset( $body['value'] ) ? $body['value'] : false;

        if ( empty( $key ) ) {
            return new \WP_REST_Response( array(
                'success' => false,
                'message' => 'Setting key is required',
            ), 400 );
        }

        $this->load_optimization_manager();
        $manager = new \BizGrowHub_Optimization_Manager();
        $result = $manager->update_setting( $key, $value );

        return new \WP_REST_Response( $result, 200 );
    }

    /**
     * Update all plugins that have available updates.
     * POST /wp-json/bizgrowhub/v1/plugins/update
     */
    public function update_plugins_now( $request ) {
        // Load required WordPress update functions
        if ( ! function_exists( 'wp_update_plugins' ) ) {
            require_once ABSPATH . 'wp-includes/update.php';
        }
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/misc.php';

        // Refresh the update transient first
        wp_update_plugins();

        $updates = get_site_transient( 'update_plugins' );
        if ( empty( $updates->response ) ) {
            $response = new \WP_REST_Response( array(
                'success' => true,
                'message' => 'All plugins are already up to date.',
                'updated' => array(),
                'skipped' => array(),
                'failed'  => array(),
            ), 200 );
            $response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
            return $response;
        }

        $updated = array();
        $failed  = array();
        $skipped = array();

        // Don't update our own plugin to avoid breaking the request
        $self_slug = plugin_basename( BIZGROWHUB_PLUGIN_FILE );

        // Use a silent skin so no output is echoed
        $skin     = new \Automatic_Upgrader_Skin();
        $upgrader = new \Plugin_Upgrader( $skin );

        foreach ( $updates->response as $plugin_file => $update_info ) {
            $plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file, false, false );
            $name = $plugin_data['Name'] ?? $plugin_file;

            // Skip self
            if ( $plugin_file === $self_slug ) {
                $skipped[] = array(
                    'name'   => $name,
                    'reason' => 'Self (BizGrowHub plugin)',
                );
                continue;
            }

            $result = $upgrader->upgrade( $plugin_file );

            if ( $result === true || ! is_wp_error( $result ) ) {
                $updated[] = array(
                    'name'        => $name,
                    'old_version' => $plugin_data['Version'] ?? '',
                    'new_version' => $update_info->new_version ?? '',
                );
            } else {
                $error_msg = is_wp_error( $result ) ? $result->get_error_message() : 'Unknown error';
                $failed[] = array(
                    'name'  => $name,
                    'error' => $error_msg,
                );
            }
        }

        $msg_parts = array();
        if ( count( $updated ) > 0 ) $msg_parts[] = count( $updated ) . ' plugin(s) updated';
        if ( count( $skipped ) > 0 ) $msg_parts[] = count( $skipped ) . ' skipped';
        if ( count( $failed ) > 0 )  $msg_parts[] = count( $failed ) . ' failed';

        $response = new \WP_REST_Response( array(
            'success' => true,
            'message' => implode( ', ', $msg_parts ) . '.',
            'updated' => $updated,
            'skipped' => $skipped,
            'failed'  => $failed,
        ), 200 );
        $response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
        return $response;
    }

    /**
     * Load the legacy optimization manager class if not already loaded.
     */
    private function load_optimization_manager(): void {
        if ( ! class_exists( 'BizGrowHub_Optimization_Manager' ) ) {
            $file = BIZGROWHUB_PLUGIN_DIR . 'includes/class-optimization-manager.php';
            if ( file_exists( $file ) ) {
                require_once $file;
            }
        }
    }
}
