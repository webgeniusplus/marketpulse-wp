<?php
namespace BizGrowHub\SiteAudit;

if ( ! defined( 'ABSPATH' ) ) exit;

use League\Container\Container;
use BizGrowHub\Options;
use BizGrowHub\SiteAudit\Rest\RunController;
use BizGrowHub\SiteAudit\Rest\FixController;
use BizGrowHub\SiteAudit\Rest\BackupController;

/**
 * Registers the SiteAudit module:
 *   - AuditEngine (orchestrates 14 audit classes)
 *   - ScoreCalculator (weighted overall + per-category scores)
 *   - BackupManager (file + option snapshots before every fix)
 *   - FixExecutor (dispatches fix_action => handler)
 *   - REST controllers under /wp-json/bizgrowhub/v1/site-audit/*
 */
class SiteAuditProvider {

    /** @var Container */
    private $container;

    public function __construct( Container $container ) {
        $this->container = $container;
    }

    public function register(): void {
        // Core services — explicit constructor args (League Container does not auto-wire registered definitions)
        $this->container->addShared( ScoreCalculator::class );
        $this->container->addShared( BackupManager::class );
        $this->container->addShared( AuditEngine::class )
            ->addArgument( ScoreCalculator::class );
        $this->container->addShared( FixExecutor::class )
            ->addArgument( BackupManager::class );

        // REST controllers
        $this->container->addShared( RunController::class )
            ->addArguments( [ Options::class, AuditEngine::class ] );
        $this->container->addShared( FixController::class )
            ->addArguments( [ Options::class, FixExecutor::class ] );
        $this->container->addShared( BackupController::class )
            ->addArguments( [ Options::class, BackupManager::class ] );

        // Boot REST routes
        $this->container->get( RunController::class )->registerHooks();
        $this->container->get( FixController::class )->registerHooks();
        $this->container->get( BackupController::class )->registerHooks();
    }
}
