<?php
namespace BizGrowHub\Actions;

if ( ! defined( 'ABSPATH' ) ) exit;

use League\Container\Container;
use BizGrowHub\Options;
use BizGrowHub\Core\ApiClient;
use BizGrowHub\Health\SiteHealthCollector;

class ActionsProvider {

    private Container $container;

    public function __construct( Container $container ) {
        $this->container = $container;
    }

    public function register(): void {
        $this->container->addShared( RemoteActionsManager::class )
            ->addArguments( [ ApiClient::class, Options::class, SiteHealthCollector::class ] );

        $this->container->get( RemoteActionsManager::class )->registerHooks();
    }
}
