<?php
namespace BizGrowHub\Core;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Options;

/**
 * Base HTTP client for all outbound API calls to the BizGrowHub dashboard.
 * Automatically injects license_key + domain into every request.
 */
class ApiClient {

    /** @var Options */
    private $options;

    public function __construct( Options $options ) {
        $this->options = $options;
    }

    /**
     * Check if the plugin has an active license.
     */
    public function isActive(): bool {
        return $this->options->isLicenseActive();
    }

    /**
     * Make an authenticated request to the BizGrowHub API.
     *
     * @param string $endpoint Relative endpoint (e.g. '/license/heartbeat')
     * @param array  $data     Request body (license_key + domain auto-injected)
     * @param string $method   HTTP method
     * @return array|\WP_Error Decoded JSON array on success, WP_Error on failure
     */
    public function request( string $endpoint, array $data = [], string $method = 'POST' ) {
        $url = Config::API_BASE . $endpoint;

        if ( ! isset( $data['license_key'] ) ) {
            $data['license_key'] = $this->options->getLicenseKey();
        }
        if ( ! isset( $data['domain'] ) ) {
            $data['domain'] = $this->getDomain();
        }

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            $log = $data;
            if ( isset( $log['license_key'] ) ) {
                $log['license_key'] = substr( $log['license_key'], 0, 10 ) . '...';
            }
            error_log( 'BizGrowHub API: ' . $method . ' ' . $endpoint . ' | ' . wp_json_encode( $log ) );
        }

        $args = [
            'method'  => $method,
            'headers' => [ 'Content-Type' => 'application/json' ],
            'body'    => $method !== 'GET' ? wp_json_encode( $data ) : '',
            'timeout' => 30,
        ];

        $response = wp_remote_request( $url, $args );

        if ( is_wp_error( $response ) ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( 'BizGrowHub API error: ' . $response->get_error_message() );
            }
            return $response;
        }

        $body = wp_remote_retrieve_body( $response );
        $code = wp_remote_retrieve_response_code( $response );

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'BizGrowHub API: Response ' . $code . ' from ' . $endpoint );
        }

        if ( $code >= 200 && $code < 300 ) {
            return json_decode( $body, true ) ?: [];
        }

        $decoded = json_decode( $body, true );
        $message = ( $decoded && ! empty( $decoded['error'] ) )
            ? $decoded['error']
            : 'API request failed with code ' . $code;

        return new \WP_Error( 'api_error', $message, [ 'body' => $body, 'code' => $code ] );
    }

    /**
     * Get normalized site domain (lowercase, strip www).
     */
    public function getDomain(): string {
        $host = wp_parse_url( get_site_url(), PHP_URL_HOST );
        if ( ! $host ) return '';
        if ( strpos( $host, 'www.' ) === 0 ) {
            $host = substr( $host, 4 );
        }
        return strtolower( $host );
    }
}
