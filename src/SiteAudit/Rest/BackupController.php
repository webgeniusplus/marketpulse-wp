<?php
namespace BizGrowHub\SiteAudit\Rest;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Contracts\Hookable;
use BizGrowHub\Options;
use BizGrowHub\SiteAudit\BackupManager;
use BizGrowHub\SiteAudit\RestAuth;
use WP_REST_Request;
use WP_REST_Response;

class BackupController implements Hookable {

    private Options $options;
    private BackupManager $backups;

    public function __construct( Options $options, BackupManager $backups ) {
        $this->options = $options;
        $this->backups = $backups;
    }

    public function registerHooks(): void {
        add_action( 'rest_api_init', [ $this, 'register' ] );
    }

    public function register(): void {
        register_rest_route( 'bizgrowhub/v1', '/site-audit/backups', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'list' ],
            'permission_callback' => [ $this, 'auth' ],
        ] );
        register_rest_route( 'bizgrowhub/v1', '/site-audit/restore', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'restore' ],
            'permission_callback' => [ $this, 'auth' ],
        ] );
    }

    public function auth( WP_REST_Request $req ): bool {
        return RestAuth::check( $this->options, $req );
    }

    public function list( WP_REST_Request $req ): WP_REST_Response {
        return new WP_REST_Response( [ 'backups' => $this->backups->manifest() ], 200 );
    }

    public function restore( WP_REST_Request $req ): WP_REST_Response {
        $id = (string) $req->get_param( 'backup_id' );
        if ( $id === '' ) {
            return new WP_REST_Response( [ 'error' => 'backup_id required' ], 400 );
        }
        $ok = $this->backups->restore( $id );
        return new WP_REST_Response( [ 'restored' => $ok ], $ok ? 200 : 422 );
    }
}
