<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

class PermissionsAudit extends AbstractAudit {

    public function id(): string { return 'permissions'; }
    public function title(): string { return 'File Permissions'; }

    protected function collect(): void {
        $uploads   = function_exists( 'wp_upload_dir' ) ? ( wp_upload_dir()['basedir'] ?? '' ) : '';
        $isWindows = defined( 'PHP_OS_FAMILY' ) ? PHP_OS_FAMILY === 'Windows' : stripos( PHP_OS, 'win' ) === 0;

        $dirs = [
            'Wp content Directory' => WP_CONTENT_DIR,
            'Uploads Directory'    => $uploads,
            'Plugins Directory'    => defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : WP_CONTENT_DIR . '/plugins',
            'Themes Directory'     => function_exists( 'get_theme_root' ) ? get_theme_root() : WP_CONTENT_DIR . '/themes',
        ];

        foreach ( $dirs as $label => $path ) {
            if ( ! $path || ! file_exists( $path ) ) continue;
            $writable = @is_writable( $path );
            $perm     = substr( sprintf( '%o', @fileperms( $path ) ), -4 );

            // On Windows, POSIX bits are meaningless — only report writability
            if ( $isWindows ) {
                $this->add( [
                    'id'          => 'permissions.' . sanitize_key( $label ),
                    'title'       => $label,
                    'status'      => $writable ? 'pass' : 'warn',
                    'value'       => $writable ? 'Writable' : 'Read-only',
                    'expected'    => 'Writable',
                    'description' => $writable
                        ? strtolower( $label ) . ' is writable (Windows ACL).'
                        : strtolower( $label ) . ' is not writable — uploads and auto-updates will fail.',
                    'weight'      => 2,
                ] );
                continue;
            }

            $this->add( [
                'id'          => 'permissions.' . sanitize_key( $label ),
                'title'       => $label,
                'status'      => $writable ? 'pass' : 'warn',
                'value'       => ( $writable ? 'Writable' : 'Read-only' ) . ' (' . $perm . ')',
                'expected'    => 'Writable (0755)',
                'description' => $writable
                    ? strtolower( $label ) . ' is writable.'
                    : strtolower( $label ) . ' is not writable — uploads and auto-updates will fail.',
                'weight'      => 2,
            ] );
        }

        $wpConfig = ABSPATH . 'wp-config.php';
        if ( file_exists( $wpConfig ) ) {
            $isWindows = defined( 'PHP_OS_FAMILY' ) ? PHP_OS_FAMILY === 'Windows' : stripos( PHP_OS, 'win' ) === 0;

            if ( $isWindows ) {
                // Windows uses NTFS ACLs — POSIX fileperms() always returns 0666. Check is meaningless here.
                $this->add( [
                    'id'          => 'permissions.wpconfig',
                    'title'       => 'wp-config.php',
                    'status'      => 'info',
                    'value'       => 'Windows (NTFS ACLs)',
                    'expected'    => 'n/a',
                    'description' => 'Windows doesn\'t use POSIX permission bits. Security relies on NTFS ACLs which this audit can\'t read. Your production Linux host will show the real value.',
                    'weight'      => 1,
                ] );
            } else {
                $perm  = substr( sprintf( '%o', @fileperms( $wpConfig ) ), -4 );
                $tight = in_array( substr( $perm, 1 ), [ '400', '440', '444', '600', '640', '644' ], true );
                $this->add( [
                    'id'          => 'permissions.wpconfig',
                    'title'       => 'wp-config.php',
                    'status'      => $tight ? 'pass' : 'warn',
                    'value'       => $perm,
                    'expected'    => '0644 or stricter',
                    'description' => $tight
                        ? 'wp-config.php permissions are locked down.'
                        : 'wp-config.php permissions are too open. Set to 644 or stricter.',
                    'fix_action'  => $tight ? null : 'fix_wpconfig_perms',
                    'fix_label'   => $tight ? null : 'Fix Permissions',
                    'weight'      => 6,
                ] );
            }
        }
    }
}
