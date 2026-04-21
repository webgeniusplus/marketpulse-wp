<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

class DatabaseAudit extends AbstractAudit {

    public function id(): string { return 'database'; }
    public function title(): string { return 'Database Health'; }

    protected function collect(): void {
        global $wpdb;

        $version = (string) $wpdb->get_var( 'SELECT VERSION()' );
        $this->add( [
            'id'          => 'database.version',
            'title'       => 'Database Version',
            'status'      => 'pass',
            'value'       => $version,
            'expected'    => null,
            'description' => 'MySQL/MariaDB version ' . $version . '.',
            'weight'      => 1,
        ] );

        $rows       = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->prefix . '%' ) );
        $totalBytes = 0; $tableCount = 0;
        if ( is_array( $rows ) ) {
            $tableCount = count( $rows );
            foreach ( $rows as $r ) {
                $totalBytes += (int) ( $r->Data_length ?? 0 ) + (int) ( $r->Index_length ?? 0 );
            }
        }
        $sizeMb = round( $totalBytes / 1048576, 2 );

        $sizeStatus = $sizeMb < 500 ? 'pass' : ( $sizeMb < 1000 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'database.size',
            'title'       => 'Database Size',
            'status'      => $sizeStatus,
            'value'       => $sizeMb . ' MB',
            'expected'    => '< 500 MB',
            'description' => $sizeStatus === 'pass'
                ? 'Database size is healthy.'
                : 'Approaching 1 GB — plan cleanup.',
            'fix_action'  => $sizeStatus === 'pass' ? null : 'cleanup_database',
            'fix_label'   => $sizeStatus === 'pass' ? null : 'Clean Database',
            'weight'      => 6,
        ] );

        $countStatus = $tableCount < 100 ? 'pass' : ( $tableCount < 200 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'database.tables',
            'title'       => 'Total Tables',
            'status'      => $countStatus,
            'value'       => $tableCount,
            'expected'    => '< 100',
            'description' => $countStatus === 'pass'
                ? 'Table count within normal range.'
                : 'Too many tables. Deactivated plugins may have left orphan tables.',
            'weight'      => 3,
        ] );

        $posts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish'" );
        $this->add( [
            'id'          => 'database.posts',
            'title'       => 'Published Posts',
            'status'      => 'pass',
            'value'       => $posts,
            'expected'    => null,
            'description' => $posts . ' published posts.',
            'weight'      => 1,
        ] );

        $autoload = (int) $wpdb->get_var( "SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload = 'yes'" );
        $autoMb   = round( $autoload / 1048576, 2 );
        $autoStatus = $autoMb < 1 ? 'pass' : ( $autoMb < 3 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'database.autoload',
            'title'       => 'Autoloaded Options',
            'status'      => $autoStatus,
            'value'       => $autoMb . ' MB',
            'expected'    => '< 1 MB',
            'description' => $autoStatus === 'pass'
                ? 'Autoloaded data is within limits.'
                : 'Large autoload slows every page load. Clean old plugin options.',
            'fix_action'  => $autoStatus === 'pass' ? null : 'cleanup_database',
            'fix_label'   => $autoStatus === 'pass' ? null : 'Clean Database',
            'weight'      => 8,
        ] );
    }
}
