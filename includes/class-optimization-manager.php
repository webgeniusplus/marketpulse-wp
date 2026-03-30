<?php
/**
 * BizGrowHub Optimization Manager
 * 
 * One-click optimization settings inspired by Clearfy plugin
 * 
 * @package BizGrowHub
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BizGrowHub_Optimization_Manager {
    
    /**
     * Available optimization presets
     */
    private $presets = array(
        'basic' => array(
            'disable_emojis' => true,
            'remove_query_strings' => true,
            'disable_embeds' => true,
            'remove_rsd_link' => true,
            'remove_wlw_manifest' => true,
            'remove_shortlink' => true,
        ),
        'intermediate' => array(
            'remove_jquery_migrate' => true,
            'disable_rss_feeds' => true,
            'remove_version_numbers' => true,
            'remove_html_comments' => true,
            'limit_revisions' => 3,
            'hide_wp_version' => true,
        ),
        'advanced' => array(
            'limit_heartbeat' => 60,
            'disable_xml_rpc' => true,
            'remove_date_archives' => true,
            'remove_author_archives' => true,
            'remove_attachment_pages' => true,
            'defer_javascript' => true,
        ),
    );
    
    /**
     * Get current optimization settings
     */
    public function get_settings() {
        $settings = get_option( 'bizgrowhub_optimization_settings', array() );
        
        // Include applied preset info
        $applied_preset = get_option( 'bizgrowhub_applied_preset', '' );
        
        return array(
            'settings' => $settings,
            'applied_preset' => $applied_preset,
            'available_presets' => array_keys( $this->presets ),
        );
    }
    
    /**
     * Apply optimization preset
     */
    public function apply_preset( $preset_name ) {
        if ( ! isset( $this->presets[ $preset_name ] ) ) {
            return array(
                'success' => false,
                'message' => 'Invalid preset name',
            );
        }
        
        $preset = $this->presets[ $preset_name ];
        
        // Merge with existing settings
        $current_settings = get_option( 'bizgrowhub_optimization_settings', array() );
        $new_settings = array_merge( $current_settings, $preset );
        
        update_option( 'bizgrowhub_optimization_settings', $new_settings );
        update_option( 'bizgrowhub_applied_preset', $preset_name );
        
        // Apply hooks
        $this->apply_hooks( $new_settings );
        
        return array(
            'success' => true,
            'message' => ucfirst( $preset_name ) . ' preset applied successfully',
            'settings' => $new_settings,
        );
    }
    
    /**
     * Update individual setting
     */
    public function update_setting( $key, $value ) {
        $settings = get_option( 'bizgrowhub_optimization_settings', array() );
        $settings[ $key ] = $value;
        
        update_option( 'bizgrowhub_optimization_settings', $settings );
        
        // Re-apply hooks
        $this->apply_hooks( $settings );
        
        return array(
            'success' => true,
            'message' => 'Setting updated successfully',
        );
    }
    
    /**
     * Apply WordPress hooks based on settings
     */
    public function apply_hooks( $settings ) {
        // Store in global for access by hook functions
        global $bizgrowhub_optimization_settings;
        $bizgrowhub_optimization_settings = $settings;
        
        // Performance optimizations
        if ( ! empty( $settings['disable_emojis'] ) ) {
            add_action( 'init', array( $this, 'disable_emojis' ) );
        }
        
        if ( ! empty( $settings['remove_query_strings'] ) ) {
            add_filter( 'script_loader_src', array( $this, 'remove_query_strings' ), 15 );
            add_filter( 'style_loader_src', array( $this, 'remove_query_strings' ), 15 );
        }
        
        if ( ! empty( $settings['disable_embeds'] ) ) {
            add_action( 'init', array( $this, 'disable_embeds' ), 9999 );
        }
        
        if ( ! empty( $settings['remove_jquery_migrate'] ) ) {
            add_action( 'wp_default_scripts', array( $this, 'remove_jquery_migrate' ) );
        }
        
        // Code cleanup
        if ( ! empty( $settings['remove_rsd_link'] ) ) {
            remove_action( 'wp_head', 'rsd_link' );
        }
        
        if ( ! empty( $settings['remove_wlw_manifest'] ) ) {
            remove_action( 'wp_head', 'wlwmanifest_link' );
        }
        
        if ( ! empty( $settings['remove_shortlink'] ) ) {
            remove_action( 'wp_head', 'wp_shortlink_wp_head' );
        }
        
        // Security
        if ( ! empty( $settings['remove_version_numbers'] ) ) {
            add_filter( 'style_loader_src', array( $this, 'remove_version_numbers' ), 9999 );
            add_filter( 'script_loader_src', array( $this, 'remove_version_numbers' ), 9999 );
        }
        
        if ( ! empty( $settings['hide_wp_version'] ) ) {
            remove_action( 'wp_head', 'wp_generator' );
        }
        
        if ( ! empty( $settings['disable_xml_rpc'] ) ) {
            add_filter( 'xmlrpc_enabled', '__return_false' );
        }
        
        // RSS
        if ( ! empty( $settings['disable_rss_feeds'] ) ) {
            add_action( 'do_feed', array( $this, 'disable_rss_feeds' ), 1 );
            add_action( 'do_feed_rdf', array( $this, 'disable_rss_feeds' ), 1 );
            add_action( 'do_feed_rss', array( $this, 'disable_rss_feeds' ), 1 );
            add_action( 'do_feed_rss2', array( $this, 'disable_rss_feeds' ), 1 );
            add_action( 'do_feed_atom', array( $this, 'disable_rss_feeds' ), 1 );
        }
        
        // Heartbeat
        if ( ! empty( $settings['limit_heartbeat'] ) ) {
            add_filter( 'heartbeat_settings', array( $this, 'limit_heartbeat' ) );
        }
        
        // Revisions
        if ( ! empty( $settings['limit_revisions'] ) ) {
            if ( ! defined( 'WP_POST_REVISIONS' ) ) {
                define( 'WP_POST_REVISIONS', (int) $settings['limit_revisions'] );
            }
        }
        
        // Redirects (SEO)
        if ( ! empty( $settings['remove_date_archives'] ) ) {
            add_action( 'template_redirect', array( $this, 'remove_date_archives' ) );
        }
        
        if ( ! empty( $settings['remove_author_archives'] ) ) {
            add_action( 'template_redirect', array( $this, 'remove_author_archives' ) );
        }
        
        if ( ! empty( $settings['remove_attachment_pages'] ) ) {
            add_action( 'template_redirect', array( $this, 'remove_attachment_pages' ) );
        }
    }
    
    /**
     * Disable emojis
     */
    public function disable_emojis() {
        remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
        remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
        remove_action( 'wp_print_styles', 'print_emoji_styles' );
        remove_action( 'admin_print_styles', 'print_emoji_styles' );
        remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
        remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
        remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
        
        add_filter( 'tiny_mce_plugins', function( $plugins ) {
            return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
        } );
        
        add_filter( 'wp_resource_hints', function( $urls, $relation_type ) {
            if ( 'dns-prefetch' === $relation_type ) {
                $emoji_svg_url = apply_filters( 'emoji_svg_url', 'https://s.w.org/images/core/emoji/2/svg/' );
                $urls = array_diff( $urls, array( $emoji_svg_url ) );
            }
            return $urls;
        }, 10, 2 );
    }
    
    /**
     * Remove query strings from static resources
     */
    public function remove_query_strings( $src ) {
        if ( strpos( $src, '?ver=' ) !== false ) {
            $src = remove_query_arg( 'ver', $src );
        }
        return $src;
    }
    
    /**
     * Disable embeds
     */
    public function disable_embeds() {
        global $wp;
        $wp->public_query_vars = array_diff( $wp->public_query_vars, array( 'embed' ) );
        
        remove_action( 'rest_api_init', 'wp_oembed_register_route' );
        remove_filter( 'oembed_dataparse', 'wp_filter_oembed_result', 10 );
        remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
        remove_action( 'wp_head', 'wp_oembed_add_host_js' );
        
        add_filter( 'embed_oembed_discover', '__return_false' );
        add_filter( 'tiny_mce_plugins', function( $plugins ) {
            return array_diff( $plugins, array( 'wpembed' ) );
        } );
        add_filter( 'rewrite_rules_array', function( $rules ) {
            foreach ( $rules as $rule => $rewrite ) {
                if ( strpos( $rewrite, 'embed=true' ) !== false ) {
                    unset( $rules[ $rule ] );
                }
            }
            return $rules;
        } );
    }
    
    /**
     * Remove jQuery Migrate
     */
    public function remove_jquery_migrate( $scripts ) {
        if ( ! is_admin() && isset( $scripts->registered['jquery'] ) ) {
            $script = $scripts->registered['jquery'];
            if ( $script->deps ) {
                $script->deps = array_diff( $script->deps, array( 'jquery-migrate' ) );
            }
        }
    }
    
    /**
     * Remove version numbers
     */
    public function remove_version_numbers( $src ) {
        if ( strpos( $src, 'ver=' ) ) {
            $src = remove_query_arg( 'ver', $src );
        }
        return $src;
    }
    
    /**
     * Disable RSS feeds
     */
    public function disable_rss_feeds() {
        wp_die( __( 'RSS feeds are disabled on this site.' ), '', array( 'response' => 404 ) );
    }
    
    /**
     * Limit Heartbeat API
     */
    public function limit_heartbeat( $settings ) {
        global $bizgrowhub_optimization_settings;
        
        if ( ! empty( $bizgrowhub_optimization_settings['limit_heartbeat'] ) ) {
            $settings['interval'] = (int) $bizgrowhub_optimization_settings['limit_heartbeat'];
        }
        
        return $settings;
    }
    
    /**
     * Remove date archives
     */
    public function remove_date_archives() {
        if ( is_date() ) {
            global $wp_query;
            $wp_query->set_404();
            status_header( 404 );
            nocache_headers();
        }
    }
    
    /**
     * Remove author archives
     */
    public function remove_author_archives() {
        if ( is_author() ) {
            global $wp_query;
            $wp_query->set_404();
            status_header( 404 );
            nocache_headers();
        }
    }
    
    /**
     * Remove attachment pages
     */
    public function remove_attachment_pages() {
        if ( is_attachment() ) {
            global $post;
            if ( ! empty( $post->post_parent ) ) {
                wp_redirect( get_permalink( $post->post_parent ), 301 );
                exit;
            } else {
                wp_redirect( home_url(), 301 );
                exit;
            }
        }
    }
    
    /**
     * Get optimization status/summary
     */
    public function get_optimization_status() {
        $settings = get_option( 'bizgrowhub_optimization_settings', array() );
        $applied_preset = get_option( 'bizgrowhub_applied_preset', '' );
        
        $enabled_count = count( array_filter( $settings ) );
        
        $categories = array(
            'performance' => 0,
            'security' => 0,
            'seo' => 0,
            'cleanup' => 0,
        );
        
        // Categorize enabled settings
        $performance_keys = array( 'disable_emojis', 'remove_query_strings', 'disable_embeds', 'remove_jquery_migrate', 'limit_heartbeat', 'defer_javascript' );
        $security_keys = array( 'remove_version_numbers', 'hide_wp_version', 'disable_xml_rpc' );
        $seo_keys = array( 'remove_date_archives', 'remove_author_archives', 'remove_attachment_pages' );
        $cleanup_keys = array( 'remove_rsd_link', 'remove_wlw_manifest', 'remove_shortlink', 'disable_rss_feeds', 'remove_html_comments' );
        
        foreach ( $settings as $key => $value ) {
            if ( ! $value ) continue;
            
            if ( in_array( $key, $performance_keys ) ) {
                $categories['performance']++;
            } elseif ( in_array( $key, $security_keys ) ) {
                $categories['security']++;
            } elseif ( in_array( $key, $seo_keys ) ) {
                $categories['seo']++;
            } elseif ( in_array( $key, $cleanup_keys ) ) {
                $categories['cleanup']++;
            }
        }
        
        return array(
            'enabled_count' => $enabled_count,
            'applied_preset' => $applied_preset,
            'categories' => $categories,
            'settings' => $settings,
        );
    }
}
