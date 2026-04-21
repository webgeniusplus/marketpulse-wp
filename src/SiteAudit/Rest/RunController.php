<?php
namespace BizGrowHub\SiteAudit\Rest;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Contracts\Hookable;
use BizGrowHub\Options;
use BizGrowHub\SiteAudit\AuditEngine;
use BizGrowHub\SiteAudit\RestAuth;
use WP_REST_Request;
use WP_REST_Response;

class RunController implements Hookable {

    private Options $options;
    private AuditEngine $engine;

    public function __construct( Options $options, AuditEngine $engine ) {
        $this->options = $options;
        $this->engine  = $engine;
    }

    public function registerHooks(): void {
        add_action( 'rest_api_init', [ $this, 'register' ] );
    }

    public function register(): void {
        register_rest_route( 'bizgrowhub/v1', '/site-audit/run', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'run' ],
            'permission_callback' => [ $this, 'auth' ],
        ] );
        register_rest_route( 'bizgrowhub/v1', '/site-audit/results', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'results' ],
            'permission_callback' => [ $this, 'auth' ],
        ] );
    }

    public function auth( WP_REST_Request $req ): bool {
        return RestAuth::check( $this->options, $req );
    }

    public function run( WP_REST_Request $req ): WP_REST_Response {
        $pagespeedKey = (string) $req->get_param( 'pagespeed_key' );
        $report = $this->engine->run( [ 'pagespeed_key' => $pagespeedKey ] );
        return new WP_REST_Response( $report, 200 );
    }

    public function results( WP_REST_Request $req ): WP_REST_Response {
        $report = $this->engine->lastReport();
        if ( $report === null ) {
            return new WP_REST_Response( [ 'message' => 'No audit run yet' ], 404 );
        }
        return new WP_REST_Response( $report, 200 );
    }
}
