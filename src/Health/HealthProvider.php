<?php
namespace BizGrowHub\Health;

if ( ! defined( 'ABSPATH' ) ) exit;

use League\Container\Container;
use BizGrowHub\Options;
use BizGrowHub\Core\ApiClient;

class HealthProvider {

    private Container $container;

    public function __construct( Container $container ) {
        $this->container = $container;
    }

    public function register(): void {
        $this->container->addShared( SiteHealthCollector::class )
            ->addArguments( [ ApiClient::class, Options::class ] );

        $this->container->addShared( SecurityScanner::class );

        $this->container->addShared( SeoSecurityCollector::class )
            ->addArgument( ApiClient::class );

        $this->container->get( SiteHealthCollector::class )->registerHooks();
        $this->container->get( SeoSecurityCollector::class )->registerHooks();
    }
}
