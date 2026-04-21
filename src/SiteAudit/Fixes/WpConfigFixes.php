<?php
namespace BizGrowHub\SiteAudit\Fixes;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Fixes that modify wp-config.php directly.
 * Every change is preceded by a timestamped backup in wp-content/bizgrowhub-backups/.
 * Validated with token_get_all() before writing, atomic via rename().
 */
class WpConfigFixes {

    const BACKUP_DIR = 'bizgrowhub-backups';
    const OPT_TRACKER = 'bizgrowhub_wpconfig_backups';

    /** @param array<string, mixed> $params */
    public function disableDebug( array $params ): array {
        return $this->setConstants( 'fix_disable_debug', [
            'WP_DEBUG'         => false,
            'WP_DEBUG_DISPLAY' => false,
            'SCRIPT_DEBUG'     => false,
        ] );
    }

    /** @param array<string, mixed> $params */
    public function disableFileEdit( array $params ): array {
        return $this->setConstants( 'fix_disable_file_edit', [
            'DISALLOW_FILE_EDIT' => true,
        ] );
    }

    /** @param array<string, mixed> $params */
    public function disableDebugLog( array $params ): array {
        return $this->setConstants( 'fix_disable_debug_log', [
            'WP_DEBUG_LOG' => false,
        ] );
    }

    /**
     * Replace `$table_prefix = 'wp_';` with the new prefix. Internal — called by DatabaseFixes
     * after tables have been renamed. Returns { status, backup?, error? }.
     */
    public function updateTablePrefix( string $oldPrefix, string $newPrefix ): array {
        $path = ABSPATH . 'wp-config.php';
        if ( ! is_readable( $path ) || ! is_writable( $path ) ) {
            return [ 'status' => 'failed', 'error' => 'wp-config.php is not writable.' ];
        }
        $original = (string) file_get_contents( $path );
        if ( $original === '' ) {
            return [ 'status' => 'failed', 'error' => 'wp-config.php is empty.' ];
        }

        $pattern = '/^[ \t]*\$table_prefix\s*=\s*[\'"]' . preg_quote( $oldPrefix, '/' ) . '[\'"]\s*;[ \t]*$/m';
        $replacement = "\$table_prefix = '{$newPrefix}';";
        $modified = preg_replace( $pattern, $replacement, $original, 1, $count );
        if ( $count === 0 ) {
            // Fall back to any $table_prefix assignment
            $loosePattern = '/^[ \t]*\$table_prefix\s*=\s*[\'"][^\'"]+[\'"]\s*;[ \t]*$/m';
            $modified = preg_replace( $loosePattern, $replacement, $original, 1, $count );
        }
        if ( $count === 0 || $modified === null || $modified === $original ) {
            return [ 'status' => 'failed', 'error' => 'Could not locate $table_prefix assignment in wp-config.php.' ];
        }

        try {
            token_get_all( $modified, TOKEN_PARSE );
        } catch ( \ParseError $e ) {
            return [ 'status' => 'failed', 'error' => 'Modified wp-config.php has syntax errors: ' . $e->getMessage() ];
        }

        $backupPath = $this->backup( $path, $original );
        if ( ! $backupPath ) {
            return [ 'status' => 'failed', 'error' => 'Could not create wp-config.php backup.' ];
        }

        $tmp = tempnam( dirname( $path ), '.wpcfg-' );
        if ( $tmp === false ) {
            return [ 'status' => 'failed', 'error' => 'Cannot allocate temp file.' ];
        }
        if ( file_put_contents( $tmp, $modified ) === false ) {
            @unlink( $tmp );
            return [ 'status' => 'failed', 'error' => 'Failed to write temp file.' ];
        }
        if ( ! @rename( $tmp, $path ) ) {
            @unlink( $tmp );
            return [ 'status' => 'failed', 'error' => 'Could not replace wp-config.php. Original at: ' . $backupPath ];
        }
        @chmod( $path, 0644 );

        $tracker = get_option( self::OPT_TRACKER, [] );
        if ( ! is_array( $tracker ) ) $tracker = [];
        $tracker[] = [
            'fix_id'     => 'change_table_prefix',
            'backup'     => $backupPath,
            'old_prefix' => $oldPrefix,
            'new_prefix' => $newPrefix,
            'created_at' => current_time( 'c' ),
        ];
        update_option( self::OPT_TRACKER, $tracker, false );

        return [ 'status' => 'success', 'backup' => str_replace( ABSPATH, '', $backupPath ) ];
    }

    /**
     * @param array<string, bool|string|int> $constants
     */
    private function setConstants( string $fixId, array $constants ): array {
        $path = ABSPATH . 'wp-config.php';
        if ( ! file_exists( $path ) || ! is_readable( $path ) ) {
            return [ 'status' => 'failed', 'error' => 'wp-config.php not found or not readable.' ];
        }
        if ( ! is_writable( $path ) ) {
            return [ 'status' => 'failed', 'error' => 'wp-config.php is not writable. Check file permissions.' ];
        }

        $original = (string) file_get_contents( $path );
        if ( $original === '' ) {
            return [ 'status' => 'failed', 'error' => 'wp-config.php is empty.' ];
        }

        $modified = $original;
        $changes  = [];

        foreach ( $constants as $name => $value ) {
            $phpValue = is_bool( $value ) ? ( $value ? 'true' : 'false' ) : var_export( $value, true );

            // Match any existing `define( 'NAME', ... );` with optional whitespace + both quote styles
            $pattern = '/^[ \t]*define\s*\(\s*[\'"]' . preg_quote( $name, '/' ) . '[\'"]\s*,\s*[^)]+\)\s*;[ \t]*$/m';
            $replacement = "define( '{$name}', {$phpValue} );";

            if ( preg_match( $pattern, $modified ) ) {
                $modified = preg_replace( $pattern, $replacement, $modified, 1 );
                $changes[ $name ] = 'replaced';
            } else {
                $modified = $this->insertBeforeStopEditing( $modified, $replacement );
                $changes[ $name ] = 'inserted';
            }
        }

        if ( $modified === $original ) {
            return [ 'status' => 'success', 'changes' => [ 'message' => 'No changes needed' ] ];
        }

        // Validate the new content is parseable PHP before touching disk
        try {
            token_get_all( $modified, TOKEN_PARSE );
        } catch ( \ParseError $e ) {
            return [ 'status' => 'failed', 'error' => 'Modified wp-config.php has PHP syntax errors: ' . $e->getMessage() ];
        }

        // Backup
        $backupPath = $this->backup( $path, $original );
        if ( ! $backupPath ) {
            return [ 'status' => 'failed', 'error' => 'Could not create wp-config.php backup. Aborting.' ];
        }

        // Atomic write in same directory
        $tmp = tempnam( dirname( $path ), '.wpcfg-' );
        if ( $tmp === false ) {
            return [ 'status' => 'failed', 'error' => 'Cannot allocate temp file.' ];
        }
        if ( file_put_contents( $tmp, $modified ) === false ) {
            @unlink( $tmp );
            return [ 'status' => 'failed', 'error' => 'Failed to write temp file.' ];
        }
        if ( ! @rename( $tmp, $path ) ) {
            @unlink( $tmp );
            return [ 'status' => 'failed', 'error' => 'Could not replace wp-config.php. Your original is intact at: ' . $backupPath ];
        }
        @chmod( $path, 0644 );

        // Track for rollback
        $tracker = get_option( self::OPT_TRACKER, [] );
        if ( ! is_array( $tracker ) ) $tracker = [];
        $tracker[] = [
            'fix_id'     => $fixId,
            'backup'     => $backupPath,
            'constants'  => array_keys( $constants ),
            'created_at' => current_time( 'c' ),
        ];
        update_option( self::OPT_TRACKER, $tracker, false );

        return [
            'status'  => 'success',
            'changes' => $changes,
            'backup'  => str_replace( ABSPATH, '', $backupPath ),
        ];
    }

    private function insertBeforeStopEditing( string $content, string $line ): string {
        // WordPress ships with a "/* That's all, stop editing! */" marker — insert just above it
        if ( preg_match( "/\/\*\s*That'?s all,?\s*stop editing[^\/]*\//i", $content, $m, PREG_OFFSET_CAPTURE ) ) {
            $insertAt = $m[0][1];
            return substr( $content, 0, $insertAt ) . $line . "\n\n" . substr( $content, $insertAt );
        }
        // Fallback: append before `require_once ABSPATH . 'wp-settings.php';`
        if ( preg_match( "/require_once\s+ABSPATH\s*\.\s*['\"]wp-settings\.php['\"]\s*;/", $content, $m, PREG_OFFSET_CAPTURE ) ) {
            $insertAt = $m[0][1];
            return substr( $content, 0, $insertAt ) . $line . "\n\n" . substr( $content, $insertAt );
        }
        // Last resort: append at end before closing PHP tag if any, else just append
        return rtrim( $content ) . "\n\n" . $line . "\n";
    }

    private function backup( string $path, string $content ): ?string {
        $dir = WP_CONTENT_DIR . '/' . self::BACKUP_DIR;
        if ( ! is_dir( $dir ) ) {
            if ( ! wp_mkdir_p( $dir ) ) return null;
            @file_put_contents( $dir . '/.htaccess', "Deny from all\n" );
            @file_put_contents( $dir . '/index.php', "<?php // silence\n" );
        }
        $file = $dir . '/wp-config-' . gmdate( 'Ymd-His' ) . '.bak';
        if ( @file_put_contents( $file, $content ) === false ) return null;
        @chmod( $file, 0600 );
        return $file;
    }
}
