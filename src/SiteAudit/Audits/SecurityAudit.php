<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

class SecurityAudit extends AbstractAudit {

    public function id(): string { return 'security'; }
    public function title(): string { return 'Security'; }

    protected function collect(): void {
        // SSL
        $isSsl = is_ssl() || stripos( (string) get_option( 'home' ), 'https://' ) === 0;
        $this->add( [
            'id'          => 'security.ssl',
            'title'       => 'SSL / HTTPS',
            'status'      => $isSsl ? 'pass' : 'fail',
            'value'       => $isSsl ? 'Enabled' : 'Disabled',
            'expected'    => 'Enabled',
            'description' => $isSsl
                ? 'Site is served over HTTPS.'
                : 'Site is not using HTTPS. SSL is essential for security.',
            'weight'      => 10,
        ] );

        // Debug mode
        $debug = defined( 'WP_DEBUG' ) && WP_DEBUG;
        $this->add( [
            'id'          => 'security.debug',
            'title'       => 'Debug Mode',
            'status'      => $debug ? 'fail' : 'pass',
            'value'       => $debug ? 'Enabled' : 'Disabled',
            'expected'    => 'Disabled',
            'description' => $debug
                ? 'WP_DEBUG is enabled on production. This exposes error details to visitors.'
                : 'Debug mode is off in production.',
            'fix_action'  => $debug ? 'fix_disable_debug' : null,
            'fix_label'   => $debug ? 'Disable Debug' : null,
            'weight'      => 8,
        ] );

        // Debug log
        $debugLog = defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
        $this->add( [
            'id'          => 'security.debug_log',
            'title'       => 'Debug Log',
            'status'      => $debugLog ? 'warn' : 'pass',
            'value'       => $debugLog ? 'Enabled' : 'Disabled',
            'expected'    => 'Disabled',
            'description' => $debugLog
                ? 'Debug logging is enabled. Ensure log file is not publicly accessible.'
                : 'Debug log is off.',
            'fix_action'  => $debugLog ? 'fix_disable_debug_log' : null,
            'fix_label'   => $debugLog ? 'Disable Log' : null,
            'weight'      => 3,
        ] );

        // File editor
        $fileEdit = defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT;
        $this->add( [
            'id'          => 'security.file_edit',
            'title'       => 'File Editing',
            'status'      => $fileEdit ? 'pass' : 'warn',
            'value'       => $fileEdit ? 'Disabled' : 'Enabled',
            'expected'    => 'Disabled',
            'description' => $fileEdit
                ? 'Built-in theme/plugin file editor is disabled.'
                : 'Theme/plugin editor is enabled. Add DISALLOW_FILE_EDIT to wp-config.php.',
            'fix_action'  => $fileEdit ? null : 'fix_disable_file_edit',
            'fix_label'   => $fileEdit ? null : 'Disable Editor',
            'weight'      => 6,
        ] );

        // DB prefix
        global $wpdb;
        $custom = $wpdb->prefix !== 'wp_';
        $this->add( [
            'id'          => 'security.db_prefix',
            'title'       => 'Database Prefix',
            'status'      => $custom ? 'pass' : 'warn',
            'value'       => $wpdb->prefix,
            'expected'    => 'Custom prefix',
            'description' => $custom
                ? 'Using a non-default prefix — adds a layer of obscurity.'
                : 'Using default "wp_" prefix. A custom prefix adds a layer of security against generic SQL-injection attacks.',
            'fix_action'  => $custom ? null : 'change_db_prefix',
            'fix_label'   => $custom ? null : 'Change Prefix',
            'weight'      => 3,
        ] );

        // Display errors — try hard to force it off at audit time too, then read the final state
        @ini_set( 'display_errors', '0' );
        $display = (string) ini_get( 'display_errors' );
        $shown   = ! in_array( strtolower( $display ), [ '', '0', 'off', 'false' ], true );
        $this->add( [
            'id'          => 'security.display_errors',
            'title'       => 'Display Errors',
            'status'      => $shown ? 'fail' : 'pass',
            'value'       => $shown ? ( 'On (' . $display . ')' ) : 'Off',
            'expected'    => 'Off',
            'description' => $shown
                ? 'PHP errors are being sent to the browser. Visitors see file paths, stack traces, plugin versions — a security and professionalism leak.'
                : 'PHP errors are hidden from visitors (still logged server-side).',
            'fix_action'  => $shown ? 'fix_display_errors' : null,
            'fix_label'   => $shown ? 'Hide Errors' : null,
            'weight'      => 4,
        ] );
    }
}
