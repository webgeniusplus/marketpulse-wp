<?php
namespace BizGrowHub\Analytics;

if ( ! defined( 'ABSPATH' ) ) exit;

use League\Container\Container;

class AnalyticsProvider {

    private Container $container;

    public function __construct( Container $container ) {
        $this->container = $container;
    }

    public function register(): void {
        $this->container->addShared( GA4Tracker::class );
        $this->container->get( GA4Tracker::class )->registerHooks();
    }
}
