<?php
namespace BizGrowHub\Commerce;

if ( ! defined( 'ABSPATH' ) ) exit;

use League\Container\Container;
use BizGrowHub\Options;
use BizGrowHub\Core\ApiClient;

class CommerceProvider {

    private Container $container;

    public function __construct( Container $container ) {
        $this->container = $container;
    }

    public function register(): void {
        $this->container->addShared( WooGuard::class )
            ->addArguments( [ ApiClient::class, Options::class ] );

        $this->container->addShared( OrderSync::class )
            ->addArgument( Options::class );

        $this->container->addShared( IncompleteCheckout::class )
            ->addArgument( Options::class );

        $this->container->get( WooGuard::class )->registerHooks();
        $this->container->get( OrderSync::class )->registerHooks();
        $this->container->get( IncompleteCheckout::class )->registerHooks();
    }
}
