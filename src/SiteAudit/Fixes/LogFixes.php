<?php
namespace BizGrowHub\SiteAudit\Fixes;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Log file fixes — always backs up the log before destroying content.
 */
class LogFixes {

    const BACKUP_DIR = 'bizgrowhub-backups';
    const OPT_TRACKER = 'bizgrowhub_log_backups';

    /** @param array<string, mixed> $params */
    public function clearErrorLog( array $params ): array {
        $path = $this->findLog();
        if ( $path === null ) {
            return [ 'status' => 'success', 'changes' => [ 'message' => 'No error log found — nothing to clear' ] ];
        }
        if ( ! is_writable( $path ) ) {
            return [ 'status' => 'failed', 'error' => "Log file not writable: {$path}" ];
        }

        $sizeBytes = (int) @filesize( $path );
        $sizeMb    = round( $sizeBytes / 1048576, 2 );

        // Back up the current log (compressed if large) before truncating
        $backupPath = $this->backup( $path );
        if ( ! $backupPath ) {
            return [ 'status' => 'failed', 'error' => 'Could not back up log before clearing. Aborting.' ];
        }

        // Truncate atomically (open for writing with truncate flag)
        $fh = @fopen( $path, 'w' );
        if ( $fh === false ) {
            return [ 'status' => 'failed', 'error' => 'Could not open log for truncation. Backup kept at: ' . $backupPath ];
        }
        fclose( $fh );
        @chmod( $path, 0644 );

        $tracker = get_option( self::OPT_TRACKER, [] );
        if ( ! is_array( $tracker ) ) $tracker = [];
        $tracker[] = [
            'fix_id'     => 'clear_error_log',
            'source'     => $path,
            'backup'     => $backupPath,
            'size_mb'    => $sizeMb,
            'created_at' => current_time( 'c' ),
        ];
        update_option( self::OPT_TRACKER, $tracker, false );

        return [
            'status'  => 'success',
            'changes' => [
                'cleared_from' => str_replace( ABSPATH, '', $path ),
                'freed_mb'     => $sizeMb,
                'backup'       => str_replace( ABSPATH, '', $backupPath ),
            ],
        ];
    }

    private function findLog(): ?string {
        $candidates = array_filter( [
            (string) ini_get( 'error_log' ),
            WP_CONTENT_DIR . '/debug.log',
            ABSPATH . 'error_log',
            ABSPATH . 'debug.log',
        ] );
        foreach ( $candidates as $p ) {
            if ( $p && file_exists( $p ) && is_readable( $p ) ) return $p;
        }
        return null;
    }

    private function backup( string $path ): ?string {
        $dir = WP_CONTENT_DIR . '/' . self::BACKUP_DIR;
        if ( ! is_dir( $dir ) ) {
            if ( ! wp_mkdir_p( $dir ) ) return null;
            @file_put_contents( $dir . '/.htaccess', "Deny from all\n" );
            @file_put_contents( $dir . '/index.php', "<?php // silence\n" );
        }

        $size = (int) @filesize( $path );
        $base = basename( $path );
        $stamp = gmdate( 'Ymd-His' );

        // Gzip anything over 1 MB to save disk
        if ( $size > 1024 * 1024 && function_exists( 'gzopen' ) ) {
            $dest = $dir . "/{$base}-{$stamp}.gz";
            $src  = @fopen( $path, 'rb' );
            $gz   = @gzopen( $dest, 'wb9' );
            if ( ! $src || ! $gz ) {
                if ( $src ) fclose( $src );
                if ( $gz )  gzclose( $gz );
                return $this->copyBackup( $path, $dir, $base, $stamp );
            }
            while ( ! feof( $src ) ) {
                $chunk = fread( $src, 65536 );
                if ( $chunk === false ) break;
                gzwrite( $gz, $chunk );
            }
            fclose( $src );
            gzclose( $gz );
            @chmod( $dest, 0600 );
            return $dest;
        }

        return $this->copyBackup( $path, $dir, $base, $stamp );
    }

    private function copyBackup( string $path, string $dir, string $base, string $stamp ): ?string {
        $dest = $dir . "/{$base}-{$stamp}.bak";
        if ( ! @copy( $path, $dest ) ) return null;
        @chmod( $dest, 0600 );
        return $dest;
    }
}
