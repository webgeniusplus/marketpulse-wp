<?php
namespace BizGrowHub\SiteAudit\Rest;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Contracts\Hookable;
use BizGrowHub\Options;
use BizGrowHub\SiteAudit\FixExecutor;
use BizGrowHub\SiteAudit\RestAuth;
use WP_REST_Request;
use WP_REST_Response;

class FixController implements Hookable {

    private Options $options;
    private FixExecutor $executor;

    public function __construct( Options $options, FixExecutor $executor ) {
        $this->options  = $options;
        $this->executor = $executor;
    }

    public function registerHooks(): void {
        add_action( 'rest_api_init', [ $this, 'register' ] );
    }

    public function register(): void {
        register_rest_route( 'bizgrowhub/v1', '/site-audit/fix', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'apply' ],
            'permission_callback' => [ $this, 'auth' ],
        ] );
    }

    public function auth( WP_REST_Request $req ): bool {
        return RestAuth::check( $this->options, $req );
    }

    public function apply( WP_REST_Request $req ): WP_REST_Response {
        $action = (string) $req->get_param( 'fix_action' );
        if ( $action === '' ) {
            return new WP_REST_Response( [ 'status' => 'failed', 'error' => 'fix_action required' ], 400 );
        }
        $params = $req->get_param( 'params' );
        $result = $this->executor->run( $action, is_array( $params ) ? $params : [] );
        $http   = $result['status'] === 'success' ? 200 : ( $result['status'] === 'locked' ? 409 : 422 );
        return new WP_REST_Response( $result, $http );
    }
}
