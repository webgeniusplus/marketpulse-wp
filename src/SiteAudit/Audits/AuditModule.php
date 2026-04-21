<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Contract for a single audit module. Each module returns a normalized array:
 *
 *   [
 *     'category'    => 'security',
 *     'title'       => 'Security',
 *     'summary'     => '3 issues found',
 *     'checks'      => [
 *        [
 *          'id'          => 'security.ssl',
 *          'title'       => 'SSL / HTTPS',
 *          'status'      => 'pass'|'warn'|'fail'|'info',
 *          'value'       => 'TLS 1.3',
 *          'description' => '…',
 *          'fix_action'  => 'enable_ssl' | null,
 *          'weight'      => 5,   // contribution within category
 *        ],
 *        ...
 *     ],
 *   ]
 */
interface AuditModule {
    public function id(): string;     // e.g. 'security'
    public function title(): string;  // e.g. 'Security'
    public function run(): array;     // shape above
}
