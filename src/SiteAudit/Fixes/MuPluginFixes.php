<?php
namespace BizGrowHub\SiteAudit\Fixes;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Fixes implemented by dropping a tiny must-use plugin.
 * Reversible by deleting the mu-plugin file (tracked in option bizgrowhub_mu_fixes).
 */
class MuPluginFixes {

    const OPT_TRACKER = 'bizgrowhub_mu_fixes';

    /** @param array<string, mixed> $params */
    public function disableDebug( array $params ): array {
        $code = <<<'PHP'
<?php
/**
 * Plugin Name: BizGrowHub — Disable Debug
 * Description: Forces WP_DEBUG and display_errors off in production (drop this file to re-enable).
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! defined( 'WP_DEBUG' ) ) define( 'WP_DEBUG', false );
@ini_set( 'display_errors', '0' );
PHP;
        return $this->writeMuPlugin( 'bizgrowhub-disable-debug.php', $code, 'fix_disable_debug' );
    }

    /** @param array<string, mixed> $params */
    public function disableFileEdit( array $params ): array {
        $code = <<<'PHP'
<?php
/**
 * Plugin Name: BizGrowHub — Disable File Edit
 * Description: Blocks the built-in theme/plugin file editor.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) define( 'DISALLOW_FILE_EDIT', true );
PHP;
        return $this->writeMuPlugin( 'bizgrowhub-disable-file-edit.php', $code, 'fix_disable_file_edit' );
    }

    /**
     * Hide PHP errors from visitors. Writes .user.ini (authoritative) AND drops a mu-plugin
     * as belt-and-braces — some PHP-CGI / FPM configs lock display_errors against ini_set().
     * @param array<string, mixed> $params
     */
    public function hideDisplayErrors( array $params ): array {
        $muCode = <<<'PHP'
<?php
/**
 * Plugin Name: BizGrowHub — Hide PHP Errors
 * Description: Suppresses PHP display_errors so visitors never see stack traces.
 *              Errors continue to be logged server-side.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function bgh_hide_display_errors() {
    @ini_set( 'display_errors', '0' );
    @ini_set( 'display_startup_errors', '0' );
    @ini_set( 'log_errors', '1' );
}

// Run once immediately on mu-plugin load
bgh_hide_display_errors();

// Re-apply on WP hooks in case another plugin or wp-config flips it later
if ( function_exists( 'add_action' ) ) {
    add_action( 'muplugins_loaded',  'bgh_hide_display_errors', PHP_INT_MAX );
    add_action( 'plugins_loaded',    'bgh_hide_display_errors', PHP_INT_MAX );
    add_action( 'init',              'bgh_hide_display_errors', PHP_INT_MAX );
    add_action( 'rest_api_init',     'bgh_hide_display_errors', PHP_INT_MAX );
    add_action( 'admin_init',        'bgh_hide_display_errors', PHP_INT_MAX );
}
PHP;
        $muResult = $this->writeMuPlugin( 'bizgrowhub-hide-errors.php', $muCode, 'fix_display_errors' );

        // Also write .user.ini — picked up by PHP-CGI/FPM at request start, before any PHP runs
        $iniResult = $this->writeUserIni( [
            'display_errors'         => 'Off',
            'display_startup_errors' => 'Off',
            'log_errors'             => 'On',
        ] );

        if ( $muResult['status'] !== 'success' && $iniResult['status'] !== 'success' ) {
            return [ 'status' => 'failed', 'error' => 'Both mu-plugin and .user.ini writes failed: ' . ( $iniResult['error'] ?? 'unknown' ) ];
        }

        return [
            'status'  => 'success',
            'changes' => [
                'mu_plugin' => $muResult['changes'] ?? null,
                'user_ini'  => $iniResult['changes'] ?? null,
                'note'      => 'PHP may cache .user.ini for up to 5 minutes (user_ini.cache_ttl). If the check still shows "On", wait briefly or restart the site.',
            ],
        ];
    }

    /**
     * Write a .user.ini file in ABSPATH with merged key/value pairs.
     * Preserves any existing keys not being overridden.
     * @param array<string, string> $pairs
     * @return array{status:string, changes?:array, error?:string}
     */
    private function writeUserIni( array $pairs ): array {
        $path = ABSPATH . '.user.ini';
        $existing = file_exists( $path ) ? (string) @file_get_contents( $path ) : '';

        $merged = $existing;
        $changes = [];
        foreach ( $pairs as $key => $value ) {
            $line = $key . ' = ' . $value;
            $pattern = '/^[ \t]*' . preg_quote( $key, '/' ) . '\s*=.*$/m';
            if ( preg_match( $pattern, $merged ) ) {
                $merged = preg_replace( $pattern, $line, $merged, 1 );
                $changes[ $key ] = 'updated';
            } else {
                $merged = rtrim( $merged ) . ( $merged === '' ? '' : "\n" ) . $line . "\n";
                $changes[ $key ] = 'added';
            }
        }

        if ( $merged === $existing ) {
            return [ 'status' => 'success', 'changes' => [ 'message' => 'No changes needed' ] ];
        }

        // Atomic write via temp + rename
        $tmp = tempnam( dirname( $path ), '.uini-' );
        if ( $tmp === false || file_put_contents( $tmp, $merged ) === false ) {
            @unlink( $tmp );
            return [ 'status' => 'failed', 'error' => 'Could not write .user.ini' ];
        }
        if ( ! @rename( $tmp, $path ) ) {
            @unlink( $tmp );
            return [ 'status' => 'failed', 'error' => 'Could not replace .user.ini' ];
        }
        @chmod( $path, 0644 );

        return [ 'status' => 'success', 'changes' => $changes ];
    }

    private function writeMuPlugin( string $filename, string $code, string $fixId ): array {
        $muDir = WPMU_PLUGIN_DIR;
        if ( ! is_dir( $muDir ) ) {
            if ( ! wp_mkdir_p( $muDir ) ) {
                return [ 'status' => 'failed', 'error' => 'Cannot create mu-plugins directory.' ];
            }
        }
        $path = trailingslashit( $muDir ) . $filename;

        // Validate PHP syntax before writing — token_get_all( …, TOKEN_PARSE ) throws on parse errors
        try {
            token_get_all( $code, TOKEN_PARSE );
        } catch ( \ParseError $e ) {
            return [ 'status' => 'failed', 'error' => 'Generated mu-plugin has PHP syntax errors: ' . $e->getMessage() ];
        }

        // Atomic write: temp file in same directory, then rename
        $tmp = tempnam( $muDir, 'bgh-mu-' );
        if ( $tmp === false ) {
            return [ 'status' => 'failed', 'error' => 'Cannot allocate temp file in mu-plugins dir.' ];
        }
        if ( file_put_contents( $tmp, $code ) === false ) {
            @unlink( $tmp );
            return [ 'status' => 'failed', 'error' => 'Failed to write temp mu-plugin.' ];
        }

        if ( ! @rename( $tmp, $path ) ) {
            // Some FS (e.g. networked) reject rename across inodes even in same dir
            if ( ! @copy( $tmp, $path ) ) {
                @unlink( $tmp );
                return [ 'status' => 'failed', 'error' => 'Could not move mu-plugin into place.' ];
            }
            @unlink( $tmp );
        }
        if ( ! file_exists( $path ) ) {
            return [ 'status' => 'failed', 'error' => 'mu-plugin file was not written.' ];
        }
        @chmod( $path, 0644 );

        // Track for rollback
        $tracker = get_option( self::OPT_TRACKER, [] );
        if ( ! is_array( $tracker ) ) $tracker = [];
        $tracker[ $fixId ] = [
            'file'       => $path,
            'created_at' => current_time( 'c' ),
        ];
        update_option( self::OPT_TRACKER, $tracker, false );

        return [
            'status'  => 'success',
            'changes' => [ 'created' => str_replace( ABSPATH, '', $path ) ],
        ];
    }
}
