<?php
namespace BizGrowHub\Core;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Contracts\Hookable;

/**
 * Manages the hourly heartbeat WP-Cron job.
 */
class CronManager implements Hookable {

    /** @var LicenseManager */
    private $licenseManager;

    public function __construct( LicenseManager $licenseManager ) {
        $this->licenseManager = $licenseManager;
    }

    public function registerHooks(): void {
        add_action( 'init', [ $this, 'scheduleHeartbeat' ] );
        add_action( Config::CRON_HEARTBEAT, [ $this, 'runHeartbeat' ] );
    }

    public function scheduleHeartbeat(): void {
        if ( ! wp_next_scheduled( Config::CRON_HEARTBEAT ) ) {
            wp_schedule_event( time(), 'hourly', Config::CRON_HEARTBEAT );
        }
    }

    public function runHeartbeat(): void {
        if ( $this->licenseManager->getStatus() === 'active' ) {
            $this->licenseManager->heartbeat();
        }
    }
}
