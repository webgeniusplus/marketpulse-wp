<?php
namespace BizGrowHub\Tracking;

if ( ! defined( 'ABSPATH' ) ) exit;

use League\Container\Container;
use BizGrowHub\Options;
use BizGrowHub\Core\ApiClient;

class TrackingProvider {

    private Container $container;

    public function __construct( Container $container ) {
        $this->container = $container;
    }

    public function register(): void {
        $this->container->addShared( EventTracker::class )
            ->addArguments( [ ApiClient::class, Options::class ] );

        $this->container->addShared( ActivityLogger::class )
            ->addArguments( [ ApiClient::class, Options::class ] );

        $this->container->get( EventTracker::class )->registerHooks();
        $this->container->get( ActivityLogger::class )->registerHooks();
    }
}
