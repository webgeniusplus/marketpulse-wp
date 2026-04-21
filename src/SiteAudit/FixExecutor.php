<?php
namespace BizGrowHub\SiteAudit;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\SiteAudit\Fixes\SafeFixes;
use BizGrowHub\SiteAudit\Fixes\MuPluginFixes;
use BizGrowHub\SiteAudit\Fixes\UpdateFixes;
use BizGrowHub\SiteAudit\Fixes\WpConfigFixes;
use BizGrowHub\SiteAudit\Fixes\DatabaseFixes;
use BizGrowHub\SiteAudit\Fixes\HtaccessFixes;
use BizGrowHub\SiteAudit\Fixes\ThemeFixes;
use BizGrowHub\SiteAudit\Fixes\LogFixes;

/**
 * Dispatches fix_action strings to handlers.
 * Uses a transient lock so two fixes can't run simultaneously.
 */
class FixExecutor {

    /** @var BackupManager */
    private $backups;

    public function __construct( BackupManager $backups ) {
        $this->backups = $backups;
    }

    /** @return array<string, callable> */
    private function handlers(): array {
        $safe   = new SafeFixes();
        $mu     = new MuPluginFixes();
        $update = new UpdateFixes();
        $cfg    = new WpConfigFixes();
        $db     = new DatabaseFixes();
        $ht     = new HtaccessFixes();
        $theme  = new ThemeFixes();
        $log    = new LogFixes();
        return [
            // Zero-risk option updates
            'set_pretty_permalinks'    => [ $safe,   'setPrettyPermalinks' ],
            'enable_search_visibility' => [ $safe,   'enableSearchVisibility' ],
            'enable_auto_updates'      => [ $safe,   'enableAutoUpdates' ],
            'set_timezone'             => [ $safe,   'setTimezone' ],
            'remove_bloat'             => [ $safe,   'removeBloat' ],
            'fix_wpconfig_perms'       => [ $safe,   'fixWpConfigPerms' ],
            'set_site_title'           => [ $safe,   'setSiteTitle' ],
            'set_site_tagline'         => [ $safe,   'setSiteTagline' ],

            // wp-config.php constants (backup before edit, atomic write)
            'fix_disable_debug'        => [ $cfg,    'disableDebug' ],
            'fix_disable_debug_log'    => [ $cfg,    'disableDebugLog' ],
            'fix_disable_file_edit'    => [ $cfg,    'disableFileEdit' ],

            // mu-plugin (runtime ini_set — can't be done via constants)
            'fix_display_errors'       => [ $mu,     'hideDisplayErrors' ],

            // High-risk DB mutation with step-by-step rollback
            'change_db_prefix'         => [ $db,     'changeTablePrefix' ],

            // .htaccess mutations (backup first, marked blocks for easy removal)
            'enable_gzip'              => [ $ht,     'enableGzip' ],
            'fix_browser_cache'        => [ $ht,     'enableBrowserCache' ],

            // Theme scaffolding
            'create_child_theme'       => [ $theme,  'createChildTheme' ],

            // Log maintenance (backs up before truncating)
            'clear_error_log'          => [ $log,    'clearErrorLog' ],

            // Core / theme / plugin updates via WP_Upgrader
            'update_plugins'           => [ $update, 'updatePlugins' ],
            'update_theme'             => [ $update, 'updateTheme' ],
            'update_core'              => [ $update, 'updateCore' ],

        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array{status:string, error?:string, changes?:mixed}
     */
    public function run( string $fixAction, array $params = [] ): array {
        $lock = get_transient( 'bizgrowhub_fix_lock' );
        if ( $lock && $lock !== $fixAction ) {
            return [ 'status' => 'locked', 'error' => 'Another fix is in progress' ];
        }
        set_transient( 'bizgrowhub_fix_lock', $fixAction, 5 * MINUTE_IN_SECONDS );

        // Elevate to admin. Some plugins (Elementor, etc.) hook into update_option
        // and throw "Access denied." when no user with manage_options is logged in.
        // REST calls from the dashboard have no WP cookie, so we need to impersonate.
        $previousUser = get_current_user_id();
        $this->elevateToAdmin();

        try {
            $handlers = $this->handlers();
            if ( ! isset( $handlers[ $fixAction ] ) ) {
                return [
                    'status' => 'not_implemented',
                    'error'  => "Fix '{$fixAction}' is not yet implemented. Coming in a future update.",
                ];
            }

            $result = call_user_func( $handlers[ $fixAction ], $params );
            return is_array( $result ) ? $result : [ 'status' => 'success' ];
        } catch ( \Throwable $e ) {
            return [ 'status' => 'failed', 'error' => $e->getMessage() ];
        } finally {
            wp_set_current_user( $previousUser );
            delete_transient( 'bizgrowhub_fix_lock' );
        }
    }

    /**
     * Briefly set the current user to an administrator so privileged operations
     * (update_option filters, file writes, etc.) don't get blocked by security plugins.
     */
    private function elevateToAdmin(): void {
        if ( current_user_can( 'manage_options' ) ) return;

        $admins = get_users( [
            'role'    => 'administrator',
            'number'  => 1,
            'orderby' => 'ID',
            'order'   => 'ASC',
            'fields'  => [ 'ID' ],
        ] );
        if ( ! empty( $admins ) && isset( $admins[0]->ID ) ) {
            wp_set_current_user( (int) $admins[0]->ID );
        }
    }
}
