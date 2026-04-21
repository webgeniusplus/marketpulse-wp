<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

class WordPressAudit extends AbstractAudit {

    public function id(): string { return 'wordpress'; }
    public function title(): string { return 'WordPress Core'; }

    protected function collect(): void {
        global $wp_version;

        if ( ! function_exists( 'get_core_updates' ) ) {
            require_once ABSPATH . 'wp-admin/includes/update.php';
        }
        $updates  = function_exists( 'get_core_updates' ) ? get_core_updates() : [];
        $upToDate = empty( $updates ) || ( isset( $updates[0]->response ) && $updates[0]->response === 'latest' );
        $latest   = $upToDate ? $wp_version : ( $updates[0]->current ?? 'latest' );

        $this->add( [
            'id'          => 'wordpress.version',
            'title'       => 'WordPress Version',
            'status'      => $upToDate ? 'pass' : 'warn',
            'value'       => $wp_version,
            'expected'    => $latest,
            'description' => $upToDate
                ? 'WordPress is up to date.'
                : 'A newer WordPress release is available. Keep core up to date for security fixes.',
            'fix_action'  => $upToDate ? null : 'update_core',
            'fix_label'   => $upToDate ? null : 'Update Core',
            'weight'      => 3,
        ] );

        $structure = get_option( 'permalink_structure', '' );
        $this->add( [
            'id'          => 'wordpress.permalinks',
            'title'       => 'Permalink Structure',
            'status'      => ! empty( $structure ) ? 'pass' : 'fail',
            'value'       => $structure ?: 'Plain (?p=123)',
            'expected'    => 'Custom permalink',
            'description' => ! empty( $structure )
                ? 'Using SEO-friendly permalink structure.'
                : 'Pretty permalinks are required for SEO-friendly URLs.',
            'fix_action'  => ! empty( $structure ) ? null : 'set_pretty_permalinks',
            'fix_label'   => ! empty( $structure ) ? null : 'Fix Permalinks',
            'weight'      => 3,
        ] );

        $locale = get_locale();
        $this->add( [
            'id'          => 'wordpress.language',
            'title'       => 'Site Language',
            'status'      => 'info',
            'value'       => $locale,
            'expected'    => null,
            'description' => 'Site language is set to ' . $locale . '.',
            'weight'      => 1,
        ] );

        $named = (string) get_option( 'timezone_string', '' );
        $tz    = $named ?: sprintf( 'UTC%+d', (int) get_option( 'gmt_offset', 0 ) );
        $this->add( [
            'id'          => 'wordpress.timezone',
            'title'       => 'Timezone',
            'status'      => $named ? 'pass' : 'warn',
            'value'       => $named ? $tz : 'Not set',
            'expected'    => 'Named timezone',
            'description' => $named
                ? 'Named timezone set — good for DST handling.'
                : 'Consider setting a named timezone instead of UTC offset.',
            'fix_action'  => $named ? null : 'set_timezone',
            'fix_label'   => $named ? null : 'Set Timezone',
            'weight'      => 1,
        ] );

        $minor = get_site_option( 'auto_update_core_minor', 'enabled' );
        $this->add( [
            'id'          => 'wordpress.auto_minor',
            'title'       => 'Auto Updates',
            'status'      => $minor === 'enabled' ? 'pass' : 'warn',
            'value'       => $minor === 'enabled' ? 'Enabled' : 'Disabled',
            'expected'    => 'Enabled',
            'description' => $minor === 'enabled'
                ? 'Core auto-updates are enabled.'
                : 'Enable auto-updates for minor releases to receive security fixes automatically.',
            'fix_action'  => $minor === 'enabled' ? null : 'enable_auto_updates',
            'fix_label'   => $minor === 'enabled' ? null : 'Enable Auto Updates',
            'weight'      => 2,
        ] );
    }
}
