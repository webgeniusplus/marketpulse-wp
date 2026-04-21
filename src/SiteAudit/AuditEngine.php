<?php
namespace BizGrowHub\SiteAudit;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\SiteAudit\Audits\AuditModule;
use BizGrowHub\SiteAudit\Audits\WordPressAudit;
use BizGrowHub\SiteAudit\Audits\PhpAudit;
use BizGrowHub\SiteAudit\Audits\SecurityAudit;
use BizGrowHub\SiteAudit\Audits\DatabaseAudit;
use BizGrowHub\SiteAudit\Audits\PerformanceAudit;
use BizGrowHub\SiteAudit\Audits\PluginAudit;
use BizGrowHub\SiteAudit\Audits\ThemeAudit;
use BizGrowHub\SiteAudit\Audits\SeoAudit;
use BizGrowHub\SiteAudit\Audits\CleanupAudit;
use BizGrowHub\SiteAudit\Audits\CronAudit;
use BizGrowHub\SiteAudit\Audits\ErrorLogAudit;
use BizGrowHub\SiteAudit\Audits\PermissionsAudit;
use BizGrowHub\SiteAudit\Audits\PhpConfigAudit;
use BizGrowHub\SiteAudit\Audits\PagespeedAudit;
use BizGrowHub\SiteAudit\Audits\PagespeedDesktopAudit;

/**
 * Runs every registered audit module and composes a normalized report.
 *
 * Report shape:
 *   [
 *     'generated_at'     => '2026-04-20T10:30:00+06:00',
 *     'overall_score'    => 84,
 *     'category_scores'  => [ 'wordpress' => 92, 'security' => 60, ... ],
 *     'categories'       => [ <AuditModule::run() output>, ... ],
 *     'stats'            => [ 'total' => 45, 'passed' => 30, 'warning' => 10, 'failed' => 5 ],
 *   ]
 */
class AuditEngine {

    /** @var ScoreCalculator */
    private $scorer;

    public function __construct( ScoreCalculator $scorer ) {
        $this->scorer = $scorer;
    }

    /**
     * @param array<string, mixed> $options
     * @return array<int, AuditModule>
     */
    public function modules( array $options = [] ): array {
        $pagespeedKey = (string) ( $options['pagespeed_key'] ?? '' );
        return [
            new WordPressAudit(),
            new PhpAudit(),
            new PhpConfigAudit(),
            new DatabaseAudit(),
            new SecurityAudit(),
            new PermissionsAudit(),
            new PerformanceAudit(),
            new PluginAudit(),
            new ThemeAudit(),
            new SeoAudit(),
            new CleanupAudit(),
            new CronAudit(),
            new ErrorLogAudit(),
            new PagespeedAudit( $pagespeedKey ),
            new PagespeedDesktopAudit( $pagespeedKey ),
        ];
    }

    /**
     * @param array<string, mixed> $options  ['pagespeed_key' => string|null]
     * @return array<string, mixed>
     */
    public function run( array $options = [] ): array {
        // Prevent PHP timeouts on slow audits
        if ( function_exists( 'set_time_limit' ) ) @set_time_limit( 180 );

        $categories = [];
        $stats      = [ 'total' => 0, 'passed' => 0, 'warning' => 0, 'failed' => 0, 'info' => 0 ];

        foreach ( $this->modules( $options ) as $module ) {
            $result       = $module->run();
            $categories[] = $result;
            foreach ( $result['checks'] as $c ) {
                $stats['total']++;
                $key = $c['status'] === 'pass' ? 'passed'
                     : ( $c['status'] === 'warn' ? 'warning'
                     : ( $c['status'] === 'fail' ? 'failed' : 'info' ) );
                $stats[ $key ]++;
            }
        }

        $categoryScores = $this->scorer->categoryScores( $categories );
        $overall        = $this->scorer->overall( $categoryScores );

        $report = [
            'generated_at'     => current_time( 'c' ),
            'overall_score'    => $overall,
            'category_scores'  => $categoryScores,
            'categories'       => $categories,
            'stats'            => $stats,
            'site'             => [
                'url'     => get_site_url(),
                'domain'  => wp_parse_url( get_site_url(), PHP_URL_HOST ),
                'title'   => get_bloginfo( 'name' ),
                'wp'      => get_bloginfo( 'version' ),
                'php'     => phpversion(),
            ],
        ];

        update_option( 'bizgrowhub_site_audit_last_report', $report, false );
        return $report;
    }

    public function lastReport(): ?array {
        $r = get_option( 'bizgrowhub_site_audit_last_report', null );
        return is_array( $r ) ? $r : null;
    }
}
