<?php
namespace BizGrowHub\SiteAudit;

if ( ! defined( 'ABSPATH' ) ) exit;

class ScoreCalculator {

    /** Category weight = contribution to the overall score. Must sum to 100. */
    private const WEIGHTS = [
        'wordpress'   => 5,
        'php'         => 10,
        'database'    => 10,
        'security'    => 25,
        'performance' => 20,
        'plugins'     => 5,
        'theme'       => 3,
        'seo'         => 10,
        'cleanup'     => 3,
        'cron'        => 2,
        'errorlog'    => 2,
        'permissions' => 2,
        'phpconfig'         => 2,
        'pagespeed'         => 3,
        'pagespeed_desktop' => 2,
    ];

    /**
     * Score a single category (0-100) from its checks.
     *   pass = full weight, warn = 50%, fail = 0, info = ignored
     *
     * @param array<int, array<string, mixed>> $checks
     */
    public function categoryScore( array $checks ): int {
        $earned = 0; $total = 0;
        foreach ( $checks as $c ) {
            if ( ( $c['status'] ?? 'info' ) === 'info' ) continue;
            $weight  = (int) ( $c['weight'] ?? 1 );
            $total  += $weight;
            if ( $c['status'] === 'pass' )  $earned += $weight;
            elseif ( $c['status'] === 'warn' ) $earned += (int) round( $weight * 0.5 );
        }
        if ( $total === 0 ) return 100;
        return (int) round( ( $earned / $total ) * 100 );
    }

    /**
     * @param array<int, array<string, mixed>> $categories
     * @return array<string, int>
     */
    public function categoryScores( array $categories ): array {
        $out = [];
        foreach ( $categories as $cat ) {
            $out[ $cat['category'] ] = $this->categoryScore( $cat['checks'] ?? [] );
        }
        return $out;
    }

    /** @param array<string, int> $categoryScores */
    public function overall( array $categoryScores ): int {
        $sumWeight = 0; $sumScore = 0;
        foreach ( $categoryScores as $id => $score ) {
            $w         = self::WEIGHTS[ $id ] ?? 0;
            if ( $w === 0 ) continue;
            $sumWeight += $w;
            $sumScore  += $score * $w;
        }
        if ( $sumWeight === 0 ) return 0;
        return (int) round( $sumScore / $sumWeight );
    }
}
