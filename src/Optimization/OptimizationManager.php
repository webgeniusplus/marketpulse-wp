<?php
namespace BizGrowHub\Optimization;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Contracts\Hookable;

/**
 * One-click optimization settings — performance, security, SEO cleanup.
 */
class OptimizationManager implements Hookable {

    private array $presets = [
        'basic' => [
            'disable_emojis'       => true,
            'remove_query_strings' => true,
            'disable_embeds'       => true,
            'remove_rsd_link'      => true,
            'remove_wlw_manifest'  => true,
            'remove_shortlink'     => true,
        ],
        'intermediate' => [
            'remove_jquery_migrate' => true,
            'disable_rss_feeds'     => true,
            'remove_version_numbers' => true,
            'remove_html_comments'  => true,
            'limit_revisions'       => 3,
            'hide_wp_version'       => true,
        ],
        'advanced' => [
            'limit_heartbeat'        => 60,
            'disable_xml_rpc'        => true,
            'remove_date_archives'   => true,
            'remove_author_archives' => true,
            'remove_attachment_pages' => true,
            'defer_javascript'       => true,
        ],
    ];

    public function registerHooks(): void {
        $settings = get_option( 'bizgrowhub_optimization_settings', [] );
        if ( ! empty( $settings ) ) {
            $this->applyHooks( $settings );
        }
    }

    public function getSettings(): array {
        return [
            'settings'          => get_option( 'bizgrowhub_optimization_settings', [] ),
            'applied_preset'    => get_option( 'bizgrowhub_applied_preset', '' ),
            'available_presets' => array_keys( $this->presets ),
        ];
    }

    public function applyPreset( string $presetName ): array {
        if ( ! isset( $this->presets[ $presetName ] ) ) {
            return [ 'success' => false, 'message' => 'Invalid preset name' ];
        }

        $newSettings = array_merge( get_option( 'bizgrowhub_optimization_settings', [] ), $this->presets[ $presetName ] );
        update_option( 'bizgrowhub_optimization_settings', $newSettings );
        update_option( 'bizgrowhub_applied_preset', $presetName );
        $this->applyHooks( $newSettings );

        return [ 'success' => true, 'message' => ucfirst( $presetName ) . ' preset applied successfully', 'settings' => $newSettings ];
    }

    public function updateSetting( string $key, $value ): array {
        $settings        = get_option( 'bizgrowhub_optimization_settings', [] );
        $settings[ $key ] = $value;
        update_option( 'bizgrowhub_optimization_settings', $settings );
        $this->applyHooks( $settings );
        return [ 'success' => true, 'message' => 'Setting updated successfully' ];
    }

    public function applyHooks( array $settings ): void {
        global $bizgrowhub_optimization_settings;
        $bizgrowhub_optimization_settings = $settings;

        if ( ! empty( $settings['disable_emojis'] ) ) {
            add_action( 'init', [ $this, 'disableEmojis' ] );
        }
        if ( ! empty( $settings['remove_query_strings'] ) ) {
            add_filter( 'script_loader_src', [ $this, 'removeQueryStrings' ], 15 );
            add_filter( 'style_loader_src',  [ $this, 'removeQueryStrings' ], 15 );
        }
        if ( ! empty( $settings['disable_embeds'] ) ) {
            add_action( 'init', [ $this, 'disableEmbeds' ], 9999 );
        }
        if ( ! empty( $settings['remove_jquery_migrate'] ) ) {
            add_action( 'wp_default_scripts', [ $this, 'removeJqueryMigrate' ] );
        }
        if ( ! empty( $settings['remove_rsd_link'] ) )     remove_action( 'wp_head', 'rsd_link' );
        if ( ! empty( $settings['remove_wlw_manifest'] ) ) remove_action( 'wp_head', 'wlwmanifest_link' );
        if ( ! empty( $settings['remove_shortlink'] ) )    remove_action( 'wp_head', 'wp_shortlink_wp_head' );
        if ( ! empty( $settings['remove_version_numbers'] ) ) {
            add_filter( 'style_loader_src',  [ $this, 'removeVersionNumbers' ], 9999 );
            add_filter( 'script_loader_src', [ $this, 'removeVersionNumbers' ], 9999 );
        }
        if ( ! empty( $settings['hide_wp_version'] ) )  remove_action( 'wp_head', 'wp_generator' );
        if ( ! empty( $settings['disable_xml_rpc'] ) )  add_filter( 'xmlrpc_enabled', '__return_false' );
        if ( ! empty( $settings['disable_rss_feeds'] ) ) {
            foreach ( [ 'do_feed', 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom' ] as $hook ) {
                add_action( $hook, [ $this, 'disableRssFeeds' ], 1 );
            }
        }
        if ( ! empty( $settings['limit_heartbeat'] ) ) {
            add_filter( 'heartbeat_settings', [ $this, 'limitHeartbeat' ] );
        }
        if ( ! empty( $settings['limit_revisions'] ) && ! defined( 'WP_POST_REVISIONS' ) ) {
            define( 'WP_POST_REVISIONS', (int) $settings['limit_revisions'] );
        }
        if ( ! empty( $settings['remove_date_archives'] ) ) {
            add_action( 'template_redirect', [ $this, 'removeDateArchives' ] );
        }
        if ( ! empty( $settings['remove_author_archives'] ) ) {
            add_action( 'template_redirect', [ $this, 'removeAuthorArchives' ] );
        }
        if ( ! empty( $settings['remove_attachment_pages'] ) ) {
            add_action( 'template_redirect', [ $this, 'removeAttachmentPages' ] );
        }
    }

    public function disableEmojis(): void {
        remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
        remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
        remove_action( 'wp_print_styles', 'print_emoji_styles' );
        remove_action( 'admin_print_styles', 'print_emoji_styles' );
        remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
        remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
        remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
        add_filter( 'tiny_mce_plugins', fn( $p ) => is_array( $p ) ? array_diff( $p, [ 'wpemoji' ] ) : [] );
        add_filter( 'wp_resource_hints', function( $urls, $relation ) {
            if ( 'dns-prefetch' === $relation ) {
                $urls = array_diff( $urls, [ apply_filters( 'emoji_svg_url', 'https://s.w.org/images/core/emoji/2/svg/' ) ] );
            }
            return $urls;
        }, 10, 2 );
    }

    public function removeQueryStrings( string $src ): string {
        return strpos( $src, '?ver=' ) !== false ? remove_query_arg( 'ver', $src ) : $src;
    }

    public function disableEmbeds(): void {
        global $wp;
        $wp->public_query_vars = array_diff( $wp->public_query_vars, [ 'embed' ] );
        remove_action( 'rest_api_init', 'wp_oembed_register_route' );
        remove_filter( 'oembed_dataparse', 'wp_filter_oembed_result', 10 );
        remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
        remove_action( 'wp_head', 'wp_oembed_add_host_js' );
        add_filter( 'embed_oembed_discover', '__return_false' );
        add_filter( 'tiny_mce_plugins', fn( $p ) => array_diff( $p, [ 'wpembed' ] ) );
        add_filter( 'rewrite_rules_array', function( $rules ) {
            return array_filter( $rules, fn( $r ) => strpos( $r, 'embed=true' ) === false );
        } );
    }

    public function removeJqueryMigrate( $scripts ): void {
        if ( ! is_admin() && isset( $scripts->registered['jquery'] ) ) {
            $script = $scripts->registered['jquery'];
            if ( $script->deps ) {
                $script->deps = array_diff( $script->deps, [ 'jquery-migrate' ] );
            }
        }
    }

    public function removeVersionNumbers( string $src ): string {
        return strpos( $src, 'ver=' ) ? remove_query_arg( 'ver', $src ) : $src;
    }

    public function disableRssFeeds(): void {
        wp_die( __( 'RSS feeds are disabled on this site.' ), '', [ 'response' => 404 ] );
    }

    public function limitHeartbeat( array $settings ): array {
        global $bizgrowhub_optimization_settings;
        if ( ! empty( $bizgrowhub_optimization_settings['limit_heartbeat'] ) ) {
            $settings['interval'] = (int) $bizgrowhub_optimization_settings['limit_heartbeat'];
        }
        return $settings;
    }

    public function removeDateArchives(): void {
        if ( is_date() ) {
            global $wp_query;
            $wp_query->set_404();
            status_header( 404 );
            nocache_headers();
        }
    }

    public function removeAuthorArchives(): void {
        if ( is_author() ) {
            global $wp_query;
            $wp_query->set_404();
            status_header( 404 );
            nocache_headers();
        }
    }

    public function removeAttachmentPages(): void {
        if ( is_attachment() ) {
            global $post;
            if ( ! empty( $post->post_parent ) ) {
                wp_redirect( get_permalink( $post->post_parent ), 301 );
            } else {
                wp_redirect( home_url(), 301 );
            }
            exit;
        }
    }

    public function getOptimizationStatus(): array {
        $settings      = get_option( 'bizgrowhub_optimization_settings', [] );
        $appliedPreset = get_option( 'bizgrowhub_applied_preset', '' );
        $enabledCount  = count( array_filter( $settings ) );

        $categories     = [ 'performance' => 0, 'security' => 0, 'seo' => 0, 'cleanup' => 0 ];
        $performanceKeys = [ 'disable_emojis', 'remove_query_strings', 'disable_embeds', 'remove_jquery_migrate', 'limit_heartbeat', 'defer_javascript' ];
        $securityKeys    = [ 'remove_version_numbers', 'hide_wp_version', 'disable_xml_rpc' ];
        $seoKeys         = [ 'remove_date_archives', 'remove_author_archives', 'remove_attachment_pages' ];
        $cleanupKeys     = [ 'remove_rsd_link', 'remove_wlw_manifest', 'remove_shortlink', 'disable_rss_feeds', 'remove_html_comments' ];

        foreach ( $settings as $key => $value ) {
            if ( ! $value ) continue;
            if ( in_array( $key, $performanceKeys, true ) )   $categories['performance']++;
            elseif ( in_array( $key, $securityKeys, true ) )  $categories['security']++;
            elseif ( in_array( $key, $seoKeys, true ) )       $categories['seo']++;
            elseif ( in_array( $key, $cleanupKeys, true ) )   $categories['cleanup']++;
        }

        return [ 'enabled_count' => $enabledCount, 'applied_preset' => $appliedPreset, 'categories' => $categories, 'settings' => $settings ];
    }
}
