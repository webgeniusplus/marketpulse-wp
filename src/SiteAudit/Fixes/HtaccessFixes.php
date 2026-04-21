<?php
namespace BizGrowHub\SiteAudit\Fixes;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Modify .htaccess with backup-before-write.
 * Changes are wrapped in identifiable BEGIN/END markers so they can be cleanly removed later.
 */
class HtaccessFixes {

    const BACKUP_DIR = 'bizgrowhub-backups';
    const OPT_TRACKER = 'bizgrowhub_htaccess_backups';

    const GZIP_MARKER  = 'BizGrowHub Gzip';
    const CACHE_MARKER = 'BizGrowHub Browser Cache';

    /** @param array<string, mixed> $params */
    public function enableGzip( array $params ): array {
        $block = <<<'HTACCESS'
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css text/javascript
    AddOutputFilterByType DEFLATE application/javascript application/x-javascript application/json
    AddOutputFilterByType DEFLATE application/xml application/rss+xml application/atom+xml
    AddOutputFilterByType DEFLATE image/svg+xml font/otf font/ttf font/woff font/woff2
    AddOutputFilterByType DEFLATE application/vnd.ms-fontobject application/x-font-ttf
</IfModule>
HTACCESS;
        return $this->writeMarkedBlock( self::GZIP_MARKER, $block, 'enable_gzip' );
    }

    /** @param array<string, mixed> $params */
    public function enableBrowserCache( array $params ): array {
        $block = <<<'HTACCESS'
<IfModule mod_expires.c>
    ExpiresActive On
    ExpiresDefault "access plus 1 month"
    ExpiresByType image/jpg "access plus 1 year"
    ExpiresByType image/jpeg "access plus 1 year"
    ExpiresByType image/gif "access plus 1 year"
    ExpiresByType image/png "access plus 1 year"
    ExpiresByType image/webp "access plus 1 year"
    ExpiresByType image/svg+xml "access plus 1 year"
    ExpiresByType image/x-icon "access plus 1 year"
    ExpiresByType text/css "access plus 1 month"
    ExpiresByType text/javascript "access plus 1 month"
    ExpiresByType application/javascript "access plus 1 month"
    ExpiresByType application/x-javascript "access plus 1 month"
    ExpiresByType font/woff "access plus 1 year"
    ExpiresByType font/woff2 "access plus 1 year"
    ExpiresByType application/font-woff "access plus 1 year"
</IfModule>
HTACCESS;
        return $this->writeMarkedBlock( self::CACHE_MARKER, $block, 'fix_browser_cache' );
    }

    private function writeMarkedBlock( string $marker, string $block, string $fixId ): array {
        $path = ABSPATH . '.htaccess';

        // .htaccess may not exist on some hosts — create one if needed
        $original = file_exists( $path ) ? (string) file_get_contents( $path ) : '';

        // If already present, skip (marker + marker is the unique signature)
        $beginRe = '/# BEGIN ' . preg_quote( $marker, '/' ) . '.*?# END ' . preg_quote( $marker, '/' ) . '[ \t]*\n?/s';
        if ( preg_match( $beginRe, $original ) ) {
            return [
                'status'  => 'success',
                'changes' => [ 'message' => 'Block already present in .htaccess' ],
            ];
        }

        $wrapped = "\n# BEGIN {$marker}\n" . trim( $block ) . "\n# END {$marker}\n";

        // WordPress owns its own block; insert our block BEFORE # BEGIN WordPress if present,
        // otherwise append at end
        $modified = $original;
        if ( preg_match( '/# BEGIN WordPress/i', $modified, $m, PREG_OFFSET_CAPTURE ) ) {
            $at = $m[0][1];
            $modified = substr( $modified, 0, $at ) . rtrim( $wrapped ) . "\n\n" . substr( $modified, $at );
        } else {
            $modified = rtrim( $original ) . ( $original === '' ? '' : "\n" ) . $wrapped;
        }

        if ( $modified === $original ) {
            return [ 'status' => 'success', 'changes' => [ 'message' => 'No changes needed' ] ];
        }

        // Backup
        if ( $original !== '' ) {
            $backup = $this->backup( $path, $original );
            if ( ! $backup ) {
                return [ 'status' => 'failed', 'error' => 'Could not create .htaccess backup. Aborting.' ];
            }
        } else {
            $backup = null;
        }

        // Atomic write
        $tmp = tempnam( dirname( $path ), '.ht-' );
        if ( $tmp === false || file_put_contents( $tmp, $modified ) === false ) {
            @unlink( $tmp );
            return [ 'status' => 'failed', 'error' => 'Could not write temp .htaccess.' ];
        }
        if ( ! @rename( $tmp, $path ) ) {
            @unlink( $tmp );
            return [ 'status' => 'failed', 'error' => 'Could not replace .htaccess.' . ( $backup ? ' Original at: ' . $backup : '' ) ];
        }
        @chmod( $path, 0644 );

        // Track
        $tracker = get_option( self::OPT_TRACKER, [] );
        if ( ! is_array( $tracker ) ) $tracker = [];
        $tracker[] = [
            'fix_id'     => $fixId,
            'marker'     => $marker,
            'backup'     => $backup,
            'created_at' => current_time( 'c' ),
        ];
        update_option( self::OPT_TRACKER, $tracker, false );

        return [
            'status'  => 'success',
            'changes' => [
                'block_added' => $marker,
                'backup'      => $backup ? str_replace( ABSPATH, '', $backup ) : null,
            ],
        ];
    }

    private function backup( string $path, string $content ): ?string {
        $dir = WP_CONTENT_DIR . '/' . self::BACKUP_DIR;
        if ( ! is_dir( $dir ) ) {
            if ( ! wp_mkdir_p( $dir ) ) return null;
            @file_put_contents( $dir . '/.htaccess', "Deny from all\n" );
            @file_put_contents( $dir . '/index.php', "<?php // silence\n" );
        }
        $file = $dir . '/htaccess-' . gmdate( 'Ymd-His' ) . '.bak';
        if ( @file_put_contents( $file, $content ) === false ) return null;
        @chmod( $file, 0600 );
        return $file;
    }
}
