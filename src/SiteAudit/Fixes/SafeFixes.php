<?php
namespace BizGrowHub\SiteAudit\Fixes;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Fix handlers that only touch wp_options — zero file mutation, instantly reversible.
 * Each method returns { status, changes, ... }.
 */
class SafeFixes {

    /** @param array<string, mixed> $params */
    public function setPrettyPermalinks( array $params ): array {
        $target = '/%postname%/';
        $before = get_option( 'permalink_structure', '' );
        if ( ! function_exists( 'flush_rewrite_rules' ) ) {
            require_once ABSPATH . 'wp-admin/includes/misc.php';
        }
        update_option( 'permalink_structure', $target );
        flush_rewrite_rules( false );
        return [
            'status'  => 'success',
            'changes' => [ 'permalink_structure' => [ 'from' => $before, 'to' => $target ] ],
        ];
    }

    /** @param array<string, mixed> $params */
    public function enableSearchVisibility( array $params ): array {
        $before = (int) get_option( 'blog_public', 1 );
        update_option( 'blog_public', 1 );
        return [
            'status'  => 'success',
            'changes' => [ 'blog_public' => [ 'from' => $before, 'to' => 1 ] ],
        ];
    }

    /** @param array<string, mixed> $params */
    public function enableAutoUpdates( array $params ): array {
        $before = get_site_option( 'auto_update_core_minor', 'enabled' );
        update_site_option( 'auto_update_core_minor', 'enabled' );
        return [
            'status'  => 'success',
            'changes' => [ 'auto_update_core_minor' => [ 'from' => $before, 'to' => 'enabled' ] ],
        ];
    }

    /**
     * Tighten wp-config.php file permissions to 0640 (owner + group readable, no world access).
     * @param array<string, mixed> $params
     */
    public function fixWpConfigPerms( array $params ): array {
        $path = ABSPATH . 'wp-config.php';
        if ( ! file_exists( $path ) ) {
            return [ 'status' => 'failed', 'error' => 'wp-config.php not found.' ];
        }
        $before = substr( sprintf( '%o', @fileperms( $path ) ), -4 );
        if ( ! @chmod( $path, 0640 ) ) {
            return [ 'status' => 'failed', 'error' => "Could not change wp-config.php permissions (current: {$before}). Check filesystem ownership." ];
        }
        $after = substr( sprintf( '%o', @fileperms( $path ) ), -4 );
        return [
            'status'  => 'success',
            'changes' => [ 'permissions' => [ 'from' => $before, 'to' => $after ] ],
        ];
    }

    /**
     * Set the site tagline (blog description).
     * @param array<string, mixed> $params
     */
    public function setSiteTagline( array $params ): array {
        $tagline = isset( $params['tagline'] ) ? trim( (string) $params['tagline'] ) : '';
        if ( $tagline === '' ) {
            return [ 'status' => 'failed', 'error' => 'Tagline cannot be empty.' ];
        }
        if ( mb_strlen( $tagline ) > 250 ) {
            return [ 'status' => 'failed', 'error' => 'Tagline is too long (max 250 characters).' ];
        }
        $before = (string) get_option( 'blogdescription', '' );
        update_option( 'blogdescription', $tagline );
        return [
            'status'  => 'success',
            'changes' => [ 'blogdescription' => [ 'from' => $before ?: '(empty)', 'to' => $tagline ] ],
        ];
    }

    /**
     * Set the site title (blog name).
     * @param array<string, mixed> $params
     */
    public function setSiteTitle( array $params ): array {
        $title = isset( $params['title'] ) ? trim( (string) $params['title'] ) : '';
        if ( $title === '' ) {
            return [ 'status' => 'failed', 'error' => 'Site title cannot be empty.' ];
        }
        if ( mb_strlen( $title ) > 150 ) {
            return [ 'status' => 'failed', 'error' => 'Site title is too long (max 150 characters).' ];
        }
        $before = (string) get_option( 'blogname', '' );
        update_option( 'blogname', $title );
        return [
            'status'  => 'success',
            'changes' => [ 'blogname' => [ 'from' => $before ?: '(empty)', 'to' => $title ] ],
        ];
    }

    /**
     * Set the site timezone. Accepts params.timezone_string; defaults to Asia/Dhaka.
     * @param array<string, mixed> $params
     */
    public function setTimezone( array $params ): array {
        $target = isset( $params['timezone_string'] ) ? (string) $params['timezone_string'] : 'Asia/Dhaka';
        if ( ! in_array( $target, timezone_identifiers_list(), true ) ) {
            return [ 'status' => 'failed', 'error' => "Invalid timezone '{$target}'." ];
        }
        $before = (string) get_option( 'timezone_string', '' );
        update_option( 'timezone_string', $target );
        update_option( 'gmt_offset', 0 ); // must clear offset when using a named timezone
        return [
            'status'  => 'success',
            'changes' => [ 'timezone_string' => [ 'from' => $before ?: 'UTC offset', 'to' => $target ] ],
        ];
    }

    /**
     * Flag emoji + jQuery Migrate as removed. The actual filter removal happens in
     * a small Hookable in the plugin's Performance side; Phase 1 just flips the flags.
     * @param array<string, mixed> $params
     */
    public function removeBloat( array $params ): array {
        update_option( 'bizgrowhub_bloat_emojis_disabled', 1 );
        update_option( 'bizgrowhub_bloat_jquery_migrate_disabled', 1 );

        // Best-effort: remove emoji actions immediately if they haven't fired yet
        remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
        remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
        remove_action( 'wp_print_styles', 'print_emoji_styles' );
        remove_action( 'admin_print_styles', 'print_emoji_styles' );
        remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
        remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
        remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

        return [
            'status'  => 'success',
            'changes' => [
                'emojis'         => 'disabled',
                'jquery_migrate' => 'disabled',
            ],
        ];
    }
}
