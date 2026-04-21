<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Calls Google PageSpeed Insights API for mobile strategy.
 * API key is passed from the dashboard per request (stored in addon_settings Next.js-side).
 * Results are cached as a transient for 1 hour to avoid hammering the quota.
 */
class PagespeedAudit extends AbstractAudit {

    /** @var string */
    private $apiKey;

    public function __construct( string $apiKey = '' ) {
        $this->apiKey = $apiKey;
    }

    public function id(): string { return 'pagespeed'; }
    public function title(): string { return 'PageSpeed (Mobile)'; }

    protected function collect(): void {
        if ( $this->apiKey === '' ) {
            $this->add( [
                'id'          => 'pagespeed.no_key',
                'title'       => 'API Key Not Set',
                'status'      => 'warn',
                'value'       => 'Not configured',
                'expected'    => 'API Key required',
                'description' => 'Add your Google PageSpeed API key in Settings to enable Mobile speed analysis.',
                'weight'      => 1,
            ] );
            return;
        }

        $data = $this->fetch( home_url( '/' ), 'mobile' );
        if ( ! is_array( $data ) ) {
            $this->add( [
                'id'          => 'pagespeed.error',
                'title'       => 'PageSpeed fetch failed',
                'status'      => 'warn',
                'value'       => is_string( $data ) ? $data : 'error',
                'description' => 'Could not reach Google PageSpeed API. Check API key, quota, and network.',
                'weight'      => 1,
            ] );
            return;
        }

        $lh      = $data['lighthouseResult'] ?? [];
        $cats    = $lh['categories'] ?? [];
        $audits  = $lh['audits'] ?? [];
        $perf    = $cats['performance'] ?? [];
        $score   = isset( $perf['score'] ) ? (int) round( ( (float) $perf['score'] ) * 100 ) : 0;

        $scoreStatus = $score >= 90 ? 'pass' : ( $score >= 50 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'pagespeed.score',
            'title'       => 'Performance score',
            'status'      => $scoreStatus,
            'value'       => $score,
            'description' => $scoreStatus === 'pass'
                ? 'Great Lighthouse score on mobile.'
                : ( $scoreStatus === 'warn' ? 'Below 90 — there\'s room for improvement.' : 'Poor performance — page load is slow on mobile.' ),
            'weight'      => 10,
        ] );

        // Core Web Vitals
        $this->vital( $audits, 'first-contentful-paint',   'FCP', 6 );
        $this->vital( $audits, 'largest-contentful-paint', 'LCP', 8 );
        $this->vital( $audits, 'cumulative-layout-shift',  'CLS', 6 );
        $this->vital( $audits, 'total-blocking-time',      'TBT', 5 );
        $this->vital( $audits, 'speed-index',              'SI',  3 );
    }

    /**
     * @param array<string, mixed> $audits
     */
    private function vital( array $audits, string $key, string $shortName, int $weight ): void {
        $entry = $audits[ $key ] ?? null;
        if ( ! is_array( $entry ) ) return;

        $score   = $entry['score'] ?? null;
        $display = (string) ( $entry['displayValue'] ?? '—' );
        $status  = is_numeric( $score )
            ? ( (float) $score >= 0.9 ? 'pass' : ( (float) $score >= 0.5 ? 'warn' : 'fail' ) )
            : 'info';

        $this->add( [
            'id'          => 'pagespeed.' . $key,
            'title'       => $shortName . ' — ' . ( $entry['title'] ?? $key ),
            'status'      => $status,
            'value'       => $display,
            'description' => (string) ( $entry['description'] ?? '' ),
            'weight'      => $weight,
        ] );
    }

    /**
     * @return array<string, mixed>|string|null
     */
    private function fetch( string $url, string $strategy ) {
        $cacheKey = 'bizgrowhub_ps_' . $strategy . '_' . md5( $url );
        $cached = get_transient( $cacheKey );
        if ( is_array( $cached ) ) return $cached;

        $endpoint = add_query_arg(
            [
                'url'      => $url,
                'strategy' => $strategy,
                'category' => 'performance',
                'key'      => $this->apiKey,
            ],
            'https://www.googleapis.com/pagespeedonline/v5/runPagespeed'
        );

        $res = wp_remote_get( $endpoint, [ 'timeout' => 60 ] );
        if ( is_wp_error( $res ) ) return $res->get_error_message();
        $code = wp_remote_retrieve_response_code( $res );
        if ( $code !== 200 ) return "HTTP {$code}";
        $body = json_decode( wp_remote_retrieve_body( $res ), true );
        if ( ! is_array( $body ) ) return 'invalid response';
        set_transient( $cacheKey, $body, HOUR_IN_SECONDS );
        return $body;
    }
}
