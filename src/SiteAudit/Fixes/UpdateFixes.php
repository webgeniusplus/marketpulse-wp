<?php
namespace BizGrowHub\SiteAudit\Fixes;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * WordPress core / theme / plugin update handlers.
 * Uses the WP Upgrader APIs directly — no file backup needed because WP's own
 * upgrader rolls back on failure.
 */
class UpdateFixes {

    /** @param array<string, mixed> $params */
    public function updatePlugins( array $params ): array {
        $this->bootstrapUpgrader();

        // Force-refresh update transient so stale data isn't used
        wp_update_plugins();
        $transient = get_site_transient( 'update_plugins' );
        $pending   = isset( $transient->response ) && is_array( $transient->response ) ? array_keys( $transient->response ) : [];

        if ( empty( $pending ) ) {
            return [ 'status' => 'success', 'changes' => [ 'updated' => [] ], 'error' => null ];
        }

        $upgrader = new \Plugin_Upgrader( new \WP_Ajax_Upgrader_Skin() );
        $results  = $upgrader->bulk_upgrade( $pending );

        $ok = []; $failed = [];
        foreach ( (array) $results as $slug => $res ) {
            if ( is_wp_error( $res ) )        $failed[ $slug ] = $res->get_error_message();
            elseif ( $res === false )         $failed[ $slug ] = 'upgrade returned false';
            elseif ( $res === null )          $failed[ $slug ] = 'upgrade returned null';
            else                              $ok[]           = $slug;
        }

        return [
            'status'  => empty( $failed ) ? 'success' : ( empty( $ok ) ? 'failed' : 'partial' ),
            'changes' => [ 'updated' => $ok, 'failed' => $failed ],
            'error'   => empty( $failed ) ? null : count( $failed ) . ' plugin(s) failed to update',
        ];
    }

    /** @param array<string, mixed> $params */
    public function updateTheme( array $params ): array {
        $this->bootstrapUpgrader();

        wp_update_themes();
        $transient = get_site_transient( 'update_themes' );
        $stylesheet = get_option( 'stylesheet' );
        if ( ! isset( $transient->response[ $stylesheet ] ) ) {
            return [ 'status' => 'success', 'changes' => [ 'message' => 'Theme already up to date' ] ];
        }

        $upgrader = new \Theme_Upgrader( new \WP_Ajax_Upgrader_Skin() );
        $result   = $upgrader->upgrade( $stylesheet );

        if ( is_wp_error( $result ) ) {
            return [ 'status' => 'failed', 'error' => $result->get_error_message() ];
        }
        return [
            'status'  => $result ? 'success' : 'failed',
            'changes' => [ 'theme' => $stylesheet ],
            'error'   => $result ? null : 'Theme upgrade returned false',
        ];
    }

    /** @param array<string, mixed> $params */
    public function updateCore( array $params ): array {
        $this->bootstrapUpgrader();
        require_once ABSPATH . 'wp-admin/includes/update.php';

        $updates = get_core_updates();
        if ( empty( $updates ) || ! isset( $updates[0] ) || $updates[0]->response === 'latest' ) {
            return [ 'status' => 'success', 'changes' => [ 'message' => 'Core already up to date' ] ];
        }

        $upgrader = new \Core_Upgrader( new \WP_Ajax_Upgrader_Skin() );
        $result   = $upgrader->upgrade( $updates[0] );

        if ( is_wp_error( $result ) ) {
            return [ 'status' => 'failed', 'error' => $result->get_error_message() ];
        }
        return [
            'status'  => 'success',
            'changes' => [ 'upgraded_to' => $updates[0]->current ?? 'latest' ],
        ];
    }

    private function bootstrapUpgrader(): void {
        if ( ! class_exists( 'WP_Upgrader' ) ) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        }
        if ( ! class_exists( 'WP_Ajax_Upgrader_Skin' ) ) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader-skins.php';
        }
        if ( ! function_exists( 'request_filesystem_credentials' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        // Fake credentials for direct filesystem (LocalWP / most hosts accept)
        if ( ! WP_Filesystem() ) {
            // continue anyway — Upgrader may still work
        }
    }
}
