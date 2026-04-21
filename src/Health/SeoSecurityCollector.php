<?php
namespace BizGrowHub\Health;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Contracts\Hookable;
use BizGrowHub\Core\ApiClient;

class SeoSecurityCollector implements Hookable {

    private ApiClient $api;

    public function __construct( ApiClient $api ) {
        $this->api = $api;
    }

    public function registerHooks(): void {
        add_action( Config::CRON_HEARTBEAT, [ $this, 'collectAndSendSignals' ] );
    }

    public function collectAndSendSignals(): void {
        $signals = $this->collectSignals();
        $this->api->request( Config::EP_SEO_SECURITY, $signals );
    }

    private function collectSignals(): array {
        return [
            'seo'          => $this->collectSeoSignals(),
            'security'     => $this->collectSecuritySignals(),
            'optimization' => $this->collectOptimizationSignals(),
        ];
    }

    private function collectSeoSignals(): array {
        return [
            'missing_meta_descriptions' => 0,
            'missing_alt_text'          => 0,
            'noindex_pages'             => 0,
            'robots_txt_status'         => 'unknown',
            'sitemap_status'            => 'unknown',
        ];
    }

    private function collectSecuritySignals(): array {
        return [
            'failed_login_attempts' => 0,
            'admin_user_count'      => count( get_users( [ 'role' => 'administrator' ] ) ),
            'xmlrpc_status'         => $this->checkXmlrpcStatus(),
            'file_permissions'      => 'unknown',
        ];
    }

    private function collectOptimizationSignals(): array {
        return [
            'large_images'    => 0,
            'unused_plugins'  => 0,
            'outdated_plugins' => 0,
            'database_bloat'  => 0,
        ];
    }

    private function checkXmlrpcStatus(): string {
        return ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ? 'enabled' : 'disabled';
    }
}
