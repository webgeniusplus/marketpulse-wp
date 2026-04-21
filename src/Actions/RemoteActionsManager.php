<?php
namespace BizGrowHub\Actions;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Options;
use BizGrowHub\Contracts\Hookable;
use BizGrowHub\Core\ApiClient;
use BizGrowHub\Health\SiteHealthCollector;

class RemoteActionsManager implements Hookable {

    private ApiClient $api;
    private Options $options;
    private SiteHealthCollector $healthCollector;

    private array $allowlistedActions = [
        'clear_transients',
        'clear_cache',
        'cleanup_revisions',
        'refresh_site_health',
        'update_plugins',
        'disable_xmlrpc',
        'fix_file_permissions',
        'remove_inactive_plugins',
        'fix_alt_text',
        'flush_rewrite_rules',
        'regenerate_image_sizes',
        'run_image_optimization',
        'update_seo_defaults',
    ];

    public function __construct( ApiClient $api, Options $options, SiteHealthCollector $healthCollector ) {
        $this->api             = $api;
        $this->options         = $options;
        $this->healthCollector = $healthCollector;
    }

    public function registerHooks(): void {
        if ( ! $this->options->isFeatureEnabled( Config::OPT_FEAT_REMOTE ) ) return;

        add_action( Config::CRON_HEARTBEAT, [ $this, 'pollAndExecute' ] );
    }

    public function pollAndExecute(): void {
        if ( ! $this->api->isActive() ) return;

        $response = $this->api->request( Config::EP_REMOTE_ACTIONS_PULL );
        if ( is_wp_error( $response ) || empty( $response['actions'] ) ) return;

        $results = [];
        foreach ( $response['actions'] as $action ) {
            $actionName = $action['action_type'] ?? $action['action'] ?? '';
            $actionId   = $action['id'] ?? '';
            $params     = $action['action_params'] ?? $action['params'] ?? [];
            if ( is_string( $params ) ) {
                $params = json_decode( $params, true ) ?: [];
            }

            if ( ! in_array( $actionName, $this->allowlistedActions, true ) ) {
                $results[] = [ 'action_id' => $actionId, 'action' => $actionName, 'status' => 'rejected', 'message' => 'Action not allowlisted' ];
                continue;
            }

            try {
                $result    = $this->executeAction( $actionName, $params );
                $results[] = [ 'action_id' => $actionId, 'action' => $actionName, 'status' => 'success', 'message' => $result ];
            } catch ( \Exception $e ) {
                $results[] = [ 'action_id' => $actionId, 'action' => $actionName, 'status' => 'error', 'message' => $e->getMessage() ];
            }
        }

        if ( ! empty( $results ) ) {
            $this->api->request( Config::EP_REMOTE_ACTIONS_REPORT, [ 'results' => $results ] );
        }
    }

    private function executeAction( string $actionName, array $params = [] ): string {
        switch ( $actionName ) {
            case 'clear_transients':       return $this->clearTransients();
            case 'clear_cache':            return $this->clearCache();
            case 'cleanup_revisions':      return $this->cleanupRevisions();
            case 'refresh_site_health':    return $this->refreshSiteHealth();
            case 'update_plugins':         return $this->updatePlugins();
            case 'disable_xmlrpc':         return $this->disableXmlrpc();
            case 'fix_file_permissions':   return $this->fixFilePermissions();
            case 'remove_inactive_plugins': return $this->removeInactivePlugins();
            case 'fix_alt_text':           return $this->fixAltText( $params );
            case 'flush_rewrite_rules':    return $this->flushRewriteRules();
            case 'regenerate_image_sizes': return $this->regenerateImageSizes();
            case 'run_image_optimization': return $this->runImageOptimization();
            case 'update_seo_defaults':    return $this->updateSeoDefaults();
            default:
                throw new \Exception( 'Unknown action: ' . $actionName );
        }
    }

    private function clearTransients(): string {
        global $wpdb;
        $deleted  = $wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE '_transient_%'" );
        $deleted += $wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE '_site_transient_%'" );
        return "Cleared {$deleted} transient rows";
    }

    private function clearCache(): string {
        if ( function_exists( 'wp_cache_clear_cache' ) ) { wp_cache_clear_cache(); return 'WP Super Cache cleared'; }
        if ( function_exists( 'w3tc_flush_all' ) )       { w3tc_flush_all(); return 'W3 Total Cache cleared'; }
        if ( class_exists( 'LiteSpeed_Cache_API' ) )     { \LiteSpeed_Cache_API::purge_all(); return 'LiteSpeed Cache cleared'; }
        wp_cache_flush();
        return 'Object cache flushed';
    }

    private function cleanupRevisions(): string {
        global $wpdb;
        $count = $wpdb->query( "DELETE FROM $wpdb->posts WHERE post_type = 'revision'" );
        return "Deleted {$count} revisions";
    }

    private function refreshSiteHealth(): string {
        $this->healthCollector->syncSiteHealth();
        return 'Site health refreshed';
    }

    private function updatePlugins(): string {
        if ( ! function_exists( 'wp_update_plugins' ) ) require_once ABSPATH . 'wp-includes/update.php';
        wp_update_plugins();
        return 'Plugin update check triggered';
    }

    private function disableXmlrpc(): string {
        add_filter( 'xmlrpc_enabled', '__return_false' );
        update_option( 'BIZGROWHUB_xmlrpc_disabled', true );
        return 'XML-RPC disabled';
    }

    private function fixFilePermissions(): string {
        $htaccess = ABSPATH . '.htaccess';
        if ( file_exists( $htaccess ) ) chmod( $htaccess, 0644 );
        $wpConfig = ABSPATH . 'wp-config.php';
        if ( file_exists( $wpConfig ) ) chmod( $wpConfig, 0644 );
        return 'File permissions updated';
    }

    private function fixAltText( array $params ): string {
        $images = $params['images'] ?? [];
        if ( empty( $images ) ) return 'No images to fix';

        $fixed   = 0;
        $skipped = 0;

        foreach ( $images as $image ) {
            $src          = $image['src'] ?? '';
            $suggestedAlt = $image['suggestedAlt'] ?? '';
            if ( empty( $src ) || empty( $suggestedAlt ) ) { $skipped++; continue; }

            $filename = basename( wp_parse_url( $src, PHP_URL_PATH ) );
            if ( empty( $filename ) ) { $skipped++; continue; }

            global $wpdb;
            $attachmentId = $wpdb->get_var( $wpdb->prepare(
                "SELECT ID FROM $wpdb->posts WHERE post_type = 'attachment' AND guid LIKE %s LIMIT 1",
                '%' . $wpdb->esc_like( $filename )
            ) );

            if ( ! $attachmentId ) {
                $slug         = pathinfo( $filename, PATHINFO_FILENAME );
                $attachmentId = $wpdb->get_var( $wpdb->prepare(
                    "SELECT ID FROM $wpdb->posts WHERE post_type = 'attachment' AND post_name = %s LIMIT 1",
                    sanitize_title( $slug )
                ) );
            }

            if ( $attachmentId ) {
                $currentAlt = get_post_meta( $attachmentId, '_wp_attachment_image_alt', true );
                if ( empty( $currentAlt ) ) {
                    update_post_meta( $attachmentId, '_wp_attachment_image_alt', sanitize_text_field( $suggestedAlt ) );
                    $fixed++;
                } else {
                    $skipped++;
                }
            } else {
                $skipped++;
            }
        }

        return "Fixed alt text on {$fixed} images, skipped {$skipped}";
    }

    private function removeInactivePlugins(): string {
        if ( ! function_exists( 'get_plugins' ) )    require_once ABSPATH . 'wp-admin/includes/plugin.php';
        if ( ! function_exists( 'delete_plugins' ) ) require_once ABSPATH . 'wp-admin/includes/file.php';

        $allPlugins    = get_plugins();
        $activePlugins = get_option( 'active_plugins', [] );
        $toDelete      = array_diff( array_keys( $allPlugins ), $activePlugins );

        if ( empty( $toDelete ) ) return 'No inactive plugins to remove';

        $result = delete_plugins( $toDelete );
        if ( is_wp_error( $result ) ) throw new \Exception( $result->get_error_message() );

        return 'Removed ' . count( $toDelete ) . ' inactive plugins';
    }

    private function flushRewriteRules(): string {
        flush_rewrite_rules();
        return 'Rewrite rules flushed successfully';
    }

    private function regenerateImageSizes(): string {
        global $wpdb;
        $attachments = $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%' LIMIT 100" );
        $count = 0;
        foreach ( $attachments as $attachmentId ) {
            $file = get_attached_file( $attachmentId );
            if ( $file && file_exists( $file ) ) {
                wp_update_attachment_metadata( $attachmentId, wp_generate_attachment_metadata( $attachmentId, $file ) );
                $count++;
            }
        }
        return "Regenerated thumbnails for {$count} images";
    }

    private function runImageOptimization(): string {
        if ( function_exists( 'ewww_image_optimizer_bulk_handler' ) ) {
            ewww_image_optimizer_bulk_handler();
            return 'EWWW Image Optimizer bulk run triggered';
        }
        if ( class_exists( 'Smush\\Core\\Modules\\Bulk' ) ) {
            return 'Smush plugin detected — use Smush dashboard for bulk optimization';
        }
        return 'No image optimization plugin found. Install EWWW or Smush for this feature';
    }

    private function updateSeoDefaults(): string {
        global $wpdb;
        $posts = $wpdb->get_results(
            "SELECT p.ID, p.post_title, p.post_excerpt
             FROM $wpdb->posts p
             LEFT JOIN $wpdb->postmeta pm ON p.ID = pm.post_id AND pm.meta_key = '_yoast_wpseo_metadesc'
             WHERE p.post_type IN ('post', 'page')
             AND p.post_status = 'publish'
             AND (pm.meta_value IS NULL OR pm.meta_value = '')
             LIMIT 50"
        );
        $updated = 0;
        foreach ( $posts as $post ) {
            $desc = ! empty( $post->post_excerpt ) ? $post->post_excerpt : wp_trim_words( get_post_field( 'post_content', $post->ID ), 25 );
            if ( ! empty( $desc ) ) {
                update_post_meta( $post->ID, '_yoast_wpseo_metadesc', sanitize_text_field( $desc ) );
                $updated++;
            }
        }
        return "Updated SEO meta descriptions for {$updated} posts";
    }
}
