<?php
namespace BizGrowHub\SiteAudit\Fixes;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * High-risk database mutations with step-by-step rollback.
 * Each renamed table is tracked; if any subsequent step fails, we RENAME BACK.
 */
class DatabaseFixes {

    /** @param array<string, mixed> $params */
    public function changeTablePrefix( array $params ): array {
        global $wpdb;

        $oldPrefix = $wpdb->prefix;
        $newPrefix = isset( $params['prefix'] ) && is_string( $params['prefix'] )
            ? $params['prefix']
            : $this->generatePrefix();

        if ( ! preg_match( '/^[a-z][a-z0-9_]{1,20}_$/i', $newPrefix ) ) {
            return [ 'status' => 'failed', 'error' => "Invalid prefix '{$newPrefix}'. Must match [a-z][a-z0-9_]*_ and be 2-22 chars." ];
        }
        if ( $oldPrefix === $newPrefix ) {
            return [ 'status' => 'success', 'changes' => [ 'message' => 'Prefix already set' ] ];
        }

        // Safety check: make sure no tables with new prefix exist yet
        $existing = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $newPrefix ) . '%' ) );
        if ( ! empty( $existing ) ) {
            return [
                'status' => 'failed',
                'error'  => 'Tables already exist with prefix "' . $newPrefix . '": ' . implode( ', ', array_slice( $existing, 0, 5 ) ),
            ];
        }

        // Gather all tables with old prefix
        $oldTables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $oldPrefix ) . '%' ) );
        if ( empty( $oldTables ) ) {
            return [ 'status' => 'failed', 'error' => 'No tables found with current prefix ' . $oldPrefix ];
        }

        // Update wp-config.php FIRST so if site loads mid-way it still works.
        // We only update after tables rename actually succeed, so hold off — flipping
        // the config before tables exist is worse. Keep this order:
        //   1. rename tables (track)
        //   2. update options/usermeta keys
        //   3. update wp-config.php
        //   4. if wp-config.php fails → rollback tables

        // Step 1: rename tables
        $renamed = [];
        foreach ( $oldTables as $oldTable ) {
            $suffix   = substr( $oldTable, strlen( $oldPrefix ) );
            $newTable = $newPrefix . $suffix;
            $ok = $wpdb->query( "RENAME TABLE `" . esc_sql( $oldTable ) . "` TO `" . esc_sql( $newTable ) . "`" );
            if ( $ok === false ) {
                $this->rollbackRenames( $renamed );
                return [ 'status' => 'failed', 'error' => "Failed renaming '{$oldTable}'. All tables restored. Error: " . $wpdb->last_error ];
            }
            $renamed[] = [ $oldTable, $newTable ];
        }

        // Point $wpdb at the new tables for the next steps
        $wpdb->set_prefix( $newPrefix );

        // Step 2: update options.option_name entries prefixed with old prefix (e.g. wp_user_roles)
        $optionsTable  = $newPrefix . 'options';
        $usermetaTable = $newPrefix . 'usermeta';
        $oldLen        = strlen( $oldPrefix );

        $optResult = $wpdb->query(
            $wpdb->prepare(
                "UPDATE `{$optionsTable}` SET option_name = CONCAT(%s, SUBSTRING(option_name, %d))
                 WHERE option_name LIKE %s",
                $newPrefix,
                $oldLen + 1,
                $wpdb->esc_like( $oldPrefix ) . '%'
            )
        );
        $umResult = $wpdb->query(
            $wpdb->prepare(
                "UPDATE `{$usermetaTable}` SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d))
                 WHERE meta_key LIKE %s",
                $newPrefix,
                $oldLen + 1,
                $wpdb->esc_like( $oldPrefix ) . '%'
            )
        );

        if ( $optResult === false || $umResult === false ) {
            $this->rollbackRenames( $renamed );
            $wpdb->set_prefix( $oldPrefix );
            return [ 'status' => 'failed', 'error' => 'Options/usermeta update failed. Tables restored. Error: ' . $wpdb->last_error ];
        }

        // Step 3: update wp-config.php $table_prefix
        $cfgResult = ( new WpConfigFixes() )->updateTablePrefix( $oldPrefix, $newPrefix );
        if ( $cfgResult['status'] !== 'success' ) {
            // Rollback options/usermeta, then tables
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE `{$optionsTable}` SET option_name = CONCAT(%s, SUBSTRING(option_name, %d))
                     WHERE option_name LIKE %s",
                    $oldPrefix,
                    strlen( $newPrefix ) + 1,
                    $wpdb->esc_like( $newPrefix ) . '%'
                )
            );
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE `{$usermetaTable}` SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d))
                     WHERE meta_key LIKE %s",
                    $oldPrefix,
                    strlen( $newPrefix ) + 1,
                    $wpdb->esc_like( $newPrefix ) . '%'
                )
            );
            $this->rollbackRenames( $renamed );
            $wpdb->set_prefix( $oldPrefix );
            return [ 'status' => 'failed', 'error' => 'wp-config.php update failed, full rollback done: ' . ( $cfgResult['error'] ?? 'unknown' ) ];
        }

        return [
            'status'  => 'success',
            'changes' => [
                'old_prefix'     => $oldPrefix,
                'new_prefix'     => $newPrefix,
                'tables_renamed' => count( $renamed ),
                'options_fixed'  => (int) $optResult,
                'usermeta_fixed' => (int) $umResult,
                'wpconfig_backup'=> $cfgResult['backup'] ?? null,
            ],
        ];
    }

    /** @param array<int, array{0:string,1:string}> $renamed */
    private function rollbackRenames( array $renamed ): void {
        global $wpdb;
        foreach ( array_reverse( $renamed ) as $pair ) {
            [ $old, $new ] = $pair;
            $wpdb->query( "RENAME TABLE `" . esc_sql( $new ) . "` TO `" . esc_sql( $old ) . "`" );
        }
    }

    private function generatePrefix(): string {
        $rand = strtolower( substr( bin2hex( random_bytes( 3 ) ), 0, 4 ) );
        return 'bgh_' . $rand . '_';
    }
}
