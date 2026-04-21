<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Same as PagespeedAudit but strategy=desktop. Kept as a separate module so it
 * shows up as its own category card in the dashboard.
 */
class PagespeedDesktopAudit extends AbstractAudit {

    /** @var string */
    private $apiKey;

    public function __construct( string $apiKey = '' ) {
        $this->apiKey = $apiKey;
    }

    public function id(): string { return 'pagespeed_desktop'; }
    public function title(): string { return 'PageSpeed Desktop'; }

    protected function collect(): void {
        if ( $this->apiKey === '' ) {
            $this->add( [
                'id'          => 'pagespeed_desktop.no_key',
                'title'       => 'API Key Not Set',
                'status'      => 'warn',
                'value'       => 'Not configured',
                'expected'    => 'API Key required',
                'description' => 'Add your Google PageSpeed API key in Settings to enable Desktop speed analysis.',
                'weight'      => 1,
            ] );
            return;
        }

        $data = $this->fetch( home_url( '/' ), 'desktop' );
        if ( ! is_array( $data ) ) {
            $this->add( [
                'id'          => 'pagespeed_desktop.error',
                'title'       => 'PageSpeed fetch failed',
                'status'      => 'warn',
                'value'       => is_string( $data ) ? $data : 'error',
                'expected'    => null,
                'description' => 'Could not reach Google PageSpeed API for desktop. Check API key, quota, and network.',
                'weight'      => 1,
            ] );
            return;
        }

        $lh     = $data['lighthouseResult'] ?? [];
        $cats   = $lh['categories'] ?? [];
        $audits = $lh['audits'] ?? [];
        $perf   = $cats['performance'] ?? [];
        $score  = isset( $perf['score'] ) ? (int) round( ( (float) $perf['score'] ) * 100 ) : 0;

        $scoreStatus = $score >= 90 ? 'pass' : ( $score >= 50 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'pagespeed_desktop.score',
            'title'       => 'Desktop Performance Score',
            'status'      => $scoreStatus,
            'value'       => $score,
            'expected'    => '90+',
            'description' => $scoreStatus === 'pass'
                ? 'Great Lighthouse desktop score.'
                : ( $scoreStatus === 'warn' ? 'Below 90 — room for improvement on desktop.' : 'Poor desktop performance.' ),
            'weight'      => 8,
        ] );

        $this->vital( $audits, 'first-contentful-paint',   'FCP', '< 1.8s', 5 );
        $this->vital( $audits, 'largest-contentful-paint', 'LCP', '< 2.5s', 6 );
        $this->vital( $audits, 'cumulative-layout-shift',  'CLS', '< 0.1',  5 );
        $this->vital( $audits, 'total-blocking-time',      'TBT', '< 200ms',4 );
        $this->vital( $audits, 'speed-index',              'SI',  '< 3.4s', 3 );
    }

    /** @param array<string, mixed> $audits */
    private function vital( array $audits, string $key, string $shortName, string $expected, int $weight ): void {
        $entry = $audits[ $key ] ?? null;
        if ( ! is_array( $entry ) ) return;
        $score   = $entry['score'] ?? null;
        $display = (string) ( $entry['displayValue'] ?? '—' );
        $status  = is_numeric( $score )
            ? ( (float) $score >= 0.9 ? 'pass' : ( (float) $score >= 0.5 ? 'warn' : 'fail' ) )
            : 'info';
        $this->add( [
            'id'          => 'pagespeed_desktop.' . $key,
            'title'       => $shortName . ' — ' . ( $entry['title'] ?? $key ),
            'status'      => $status,
            'value'       => $display,
            'expected'    => $expected,
            'description' => (string) ( $entry['description'] ?? '' ),
            'weight'      => $weight,
        ] );
    }

    /** @return array<string, mixed>|string|null */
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
