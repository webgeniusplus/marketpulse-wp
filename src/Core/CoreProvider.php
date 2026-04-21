<?php
namespace BizGrowHub\Core;

if ( ! defined( 'ABSPATH' ) ) exit;

use League\Container\Container;
use BizGrowHub\Options;

/**
 * Registers core services and boots hookable ones.
 */
class CoreProvider {

    /** @var Container */
    private $container;

    public function __construct( Container $container ) {
        $this->container = $container;
    }

    public function register(): void {
        $this->container->addShared( ApiClient::class )
            ->addArgument( Options::class );

        $this->container->addShared( LicenseManager::class )
            ->addArguments( [ ApiClient::class, Options::class ] );

        $this->container->addShared( CronManager::class )
            ->addArgument( LicenseManager::class );

        // Boot hookable services
        $this->container->get( CronManager::class )->registerHooks();
    }
}
