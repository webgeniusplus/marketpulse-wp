<?php
namespace BizGrowHub\Admin;

if ( ! defined( 'ABSPATH' ) ) exit;

use League\Container\Container;
use BizGrowHub\Options;
use BizGrowHub\Core\LicenseManager;

class AdminProvider {

    private Container $container;

    public function __construct( Container $container ) {
        $this->container = $container;
    }

    public function register(): void {
        $this->container->addShared( AdminSettings::class )
            ->addArguments( [ LicenseManager::class, Options::class ] );

        $this->container->get( AdminSettings::class )->registerHooks();
    }
}
