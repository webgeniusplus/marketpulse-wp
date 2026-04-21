<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

class CronAudit extends AbstractAudit {

    public function id(): string { return 'cron'; }
    public function title(): string { return 'Cron Health'; }

    protected function collect(): void {
        $crons = _get_cron_array();
        $crons = is_array( $crons ) ? $crons : [];

        $totalJobs = 0; $overdue = 0;
        $threshold = time() - 600;
        foreach ( $crons as $ts => $hooks ) {
            $count = is_array( $hooks ) ? count( $hooks ) : 0;
            $totalJobs += $count;
            if ( $ts < $threshold ) $overdue += $count;
        }

        $totalStatus = $totalJobs < 50 ? 'pass' : ( $totalJobs < 100 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'cron.total',
            'title'       => 'Scheduled Cron Jobs',
            'status'      => $totalStatus,
            'value'       => $totalJobs,
            'expected'    => '< 50',
            'description' => $totalStatus === 'pass'
                ? 'Cron job count is normal.'
                : 'Too many scheduled jobs — often caused by runaway plugins.',
            'weight'      => 3,
        ] );

        $disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
        $this->add( [
            'id'          => 'cron.status',
            'title'       => 'WP-Cron Status',
            'status'      => 'pass',
            'value'       => $disabled ? 'Disabled (system cron)' : 'Active',
            'expected'    => null,
            'description' => $disabled
                ? 'WP-Cron is disabled — ensure system cron hits wp-cron.php every minute.'
                : 'WP-Cron is active and running on page loads.',
            'weight'      => 1,
        ] );

        $overdueStatus = $overdue === 0 ? 'pass' : ( $overdue < 5 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'cron.overdue',
            'title'       => 'Overdue Cron Jobs',
            'status'      => $overdueStatus,
            'value'       => $overdue,
            'expected'    => '0',
            'description' => $overdueStatus === 'pass'
                ? 'No overdue cron jobs.'
                : 'Jobs waiting over 10 minutes. WP-Cron may be stuck.',
            'weight'      => 5,
        ] );
    }
}
