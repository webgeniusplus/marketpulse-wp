<?php
namespace BizGrowHub\SiteAudit;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Phase 1 skeleton.
 * Phase 2 implements: backup(), restore(), prune(), manifest CRUD.
 * All fix actions MUST call backup() before mutating files/options; if backup fails, abort.
 *
 * Manifest stored in option `bizgrowhub_site_audit_backups` as JSON array of entries:
 *   [ 'id', 'fix_action', 'files' => [], 'db_dumps' => [], 'mu_plugins' => [],
 *     'created_at', 'restored_at' ]
 *
 * Backup dir: wp-content/bizgrowhub-backups/  (contains .htaccess Deny from all + index.php)
 */
class BackupManager {

    const OPT_MANIFEST = 'bizgrowhub_site_audit_backups';

    /** Absolute backup directory, created on first use. */
    public function dir(): string {
        $dir = WP_CONTENT_DIR . '/bizgrowhub-backups';
        if ( ! is_dir( $dir ) ) {
            wp_mkdir_p( $dir );
            @file_put_contents( $dir . '/.htaccess', "Deny from all\n" );
            @file_put_contents( $dir . '/index.php', "<?php // silence\n" );
        }
        return $dir;
    }

    /** @return array<int, array<string, mixed>> */
    public function manifest(): array {
        $raw = get_option( self::OPT_MANIFEST, [] );
        return is_array( $raw ) ? $raw : [];
    }

    /**
     * Phase 2: implement file copy + option snapshot + manifest insert.
     * Returns backup_id string.
     */
    public function backup( string $fixAction, array $files = [], array $options = [] ): string {
        // TODO Phase 2
        return '';
    }

    /** Phase 2: restore files + options, mark manifest entry restored_at. */
    public function restore( string $backupId ): bool {
        // TODO Phase 2
        return false;
    }
}
