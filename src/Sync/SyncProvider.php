<?php
namespace BizGrowHub\Sync;

if ( ! defined( 'ABSPATH' ) ) exit;

use League\Container\Container;
use BizGrowHub\Options;
use BizGrowHub\Core\ApiClient;

class SyncProvider {

    private Container $container;

    public function __construct( Container $container ) {
        $this->container = $container;
    }

    public function register(): void {
        $this->container->addShared( DataSync::class )
            ->addArgument( Options::class );

        $this->container->addShared( AuditData::class )
            ->addArgument( ApiClient::class );

        $this->container->get( DataSync::class )->registerHooks();
        // AuditData registers hooks in its constructor — just instantiate it
        $this->container->get( AuditData::class );
    }
}
