<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

class ErrorLogAudit extends AbstractAudit {

    public function id(): string { return 'errorlog'; }
    public function title(): string { return 'Error Log'; }

    protected function collect(): void {
        $path = $this->findLog();

        if ( $path === null ) {
            $this->add( [
                'id'          => 'errorlog.missing',
                'title'       => 'Error Log',
                'status'      => 'pass',
                'value'       => 'None found',
                'expected'    => null,
                'description' => 'No accessible error log — either no errors or logging is off.',
                'weight'      => 1,
            ] );
            return;
        }

        $bytes = (int) @filesize( $path );
        $mb    = round( $bytes / 1048576, 2 );
        $sizeStatus = $mb < 10 ? 'pass' : ( $mb < 100 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'errorlog.size',
            'title'       => 'Error Log Size',
            'status'      => $sizeStatus,
            'value'       => $mb . ' MB',
            'expected'    => '< 10 MB',
            'description' => $sizeStatus === 'pass'
                ? 'Error log size is manageable.'
                : 'Large log indicates many errors. Investigate and clear.',
            'fix_action'  => $sizeStatus === 'pass' ? null : 'clear_error_log',
            'fix_label'   => $sizeStatus === 'pass' ? null : 'Clear Log',
            'weight'      => 3,
        ] );

        $tail = $this->tail( $path, 512 * 1024 );
        $lines = $tail === '' ? [] : explode( "\n", $tail );

        $fatal = 0; $warn = 0; $notice = 0; $db = 0;
        foreach ( $lines as $line ) {
            $l = strtolower( $line );
            if ( $l === '' ) continue;
            if ( strpos( $l, 'fatal' ) !== false || strpos( $l, 'uncaught' ) !== false ) $fatal++;
            elseif ( strpos( $l, 'warning' ) !== false ) $warn++;
            elseif ( strpos( $l, 'notice' ) !== false || strpos( $l, 'deprecated' ) !== false ) $notice++;
            if ( strpos( $l, 'wpdb' ) !== false || strpos( $l, 'mysql' ) !== false || preg_match( '/database\s+error/', $l ) ) $db++;
        }

        $this->add( [
            'id'          => 'errorlog.fatal',
            'title'       => 'Critical / Fatal Errors (' . $fatal . ')',
            'status'      => $fatal === 0 ? 'pass' : 'fail',
            'value'       => $fatal,
            'expected'    => '0',
            'description' => $fatal === 0
                ? 'No critical errors in recent log.'
                : 'Fatal errors crash pages. Investigate stack traces immediately.',
            'fix_action'  => $fatal > 0 ? 'clear_error_log' : null,
            'fix_label'   => $fatal > 0 ? 'Clear Log' : null,
            'weight'      => 8,
        ] );

        $this->add( [
            'id'          => 'errorlog.warnings',
            'title'       => 'PHP Warnings (' . $warn . ')',
            'status'      => $warn < 5 ? 'pass' : 'warn',
            'value'       => $warn,
            'expected'    => '< 5',
            'description' => $warn < 5 ? 'Few warnings in recent log.' : 'Repeated warnings suggest deprecated code.',
            'weight'      => 2,
        ] );

        $this->add( [
            'id'          => 'errorlog.notices',
            'title'       => 'Notices / Deprecated (' . $notice . ')',
            'status'      => $notice < 10 ? 'pass' : 'warn',
            'value'       => $notice,
            'expected'    => '< 10',
            'description' => $notice < 10
                ? ( $notice === 0 ? 'No notices found.' : $notice . ' notice(s) found. Usually minor issues.' )
                : 'Many notices. Deprecated warnings mean code uses outdated functions.',
            'weight'      => 1,
        ] );

        $this->add( [
            'id'          => 'errorlog.db',
            'title'       => 'Database Errors (' . $db . ')',
            'status'      => $db === 0 ? 'pass' : 'fail',
            'value'       => $db,
            'expected'    => '0',
            'description' => $db === 0
                ? 'No DB errors detected.'
                : 'DB errors in log — possible schema corruption or plugin conflict.',
            'weight'      => 4,
        ] );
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

    private function tail( string $path, int $maxBytes = 524288 ): string {
        $size = @filesize( $path );
        if ( ! $size ) return '';
        $fh = @fopen( $path, 'rb' );
        if ( ! $fh ) return '';
        $start = $size > $maxBytes ? $size - $maxBytes : 0;
        fseek( $fh, $start );
        $data = stream_get_contents( $fh );
        fclose( $fh );
        return (string) $data;
    }
}
