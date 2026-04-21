<?php
namespace BizGrowHub\Optimization;

if ( ! defined( 'ABSPATH' ) ) exit;

use League\Container\Container;

class OptimizationProvider {

    private Container $container;

    public function __construct( Container $container ) {
        $this->container = $container;
    }

    public function register(): void {
        $this->container->addShared( ImageOptimizer::class );
        $this->container->addShared( OptimizationManager::class );

        $this->container->get( ImageOptimizer::class )->registerHooks();
        $this->container->get( OptimizationManager::class )->registerHooks();
    }
}
