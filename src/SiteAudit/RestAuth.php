<?php
namespace BizGrowHub\SiteAudit;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Options;
use WP_REST_Request;

/**
 * Shared REST auth for site-audit endpoints.
 * Accepts the same header patterns used by DataSync/AdminSettings:
 *   - X-License-Key: <raw_license_key>
 *   - X-Dashboard-Key-Hash: <sha256(license_key)>
 * Falls back to WordPress admin (manage_options) for in-browser testing.
 */
class RestAuth {

    public static function check( Options $options, WP_REST_Request $request ): bool {
        if ( current_user_can( 'manage_options' ) ) return true;

        $stored = (string) $options->getLicenseKey();
        if ( empty( $stored ) || ! $options->isLicenseActive() ) return false;

        $raw = $request->get_header( 'X-License-Key' ) ?: $request->get_param( 'license_key' );
        if ( $raw && hash_equals( $stored, (string) $raw ) ) return true;

        $hash = $request->get_header( 'X-Dashboard-Key-Hash' );
        if ( $hash && hash_equals( hash( 'sha256', $stored ), (string) $hash ) ) return true;

        return false;
    }
}
