<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

class PluginAudit extends AbstractAudit {

    public function id(): string { return 'plugins'; }
    public function title(): string { return 'Plugins'; }

    protected function collect(): void {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $active = (array) get_option( 'active_plugins', [] );
        $all    = function_exists( 'get_plugins' ) ? get_plugins() : [];
        $activeCount   = count( $active );
        $inactiveCount = max( 0, count( $all ) - $activeCount );

        $activeStatus = $activeCount <= 20 ? 'pass' : ( $activeCount <= 35 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'plugins.active',
            'title'       => 'Active Plugins',
            'status'      => $activeStatus,
            'value'       => $activeCount,
            'expected'    => '< 20',
            'description' => $activeStatus === 'pass'
                ? 'Active plugin count is reasonable.'
                : 'Too many active plugins slow every request. Consolidate where possible.',
            'weight'      => 4,
        ] );

        $inactiveStatus = $inactiveCount === 0 ? 'pass' : ( $inactiveCount <= 3 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'plugins.inactive',
            'title'       => 'Inactive Plugins',
            'status'      => $inactiveStatus,
            'value'       => $inactiveCount,
            'expected'    => '0',
            'description' => $inactiveStatus === 'pass'
                ? 'No inactive plugins.'
                : 'Remove inactive plugins. They can be a security risk even when deactivated.',
            'fix_action'  => $inactiveStatus === 'pass' ? null : 'remove_inactive_plugins',
            'fix_label'   => $inactiveStatus === 'pass' ? null : 'Remove Plugins',
            'weight'      => 3,
        ] );

        $transient = get_site_transient( 'update_plugins' );
        $updates   = isset( $transient->response ) && is_array( $transient->response ) ? count( $transient->response ) : 0;
        $updStatus = $updates === 0 ? 'pass' : ( $updates <= 3 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'plugins.updates',
            'title'       => 'Plugin Updates',
            'status'      => $updStatus,
            'value'       => $updates === 0 ? '0 updates' : $updates . ' updates available',
            'expected'    => '0 updates',
            'description' => $updStatus === 'pass'
                ? 'All plugins are up to date.'
                : $updates . ' plugin(s) need updating. Keep plugins updated for security.',
            'fix_action'  => $updates > 0 ? 'update_plugins' : null,
            'fix_label'   => $updates > 0 ? 'Update Plugins' : null,
            'weight'      => 8,
        ] );
    }
}
