<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

class PerformanceAudit extends AbstractAudit {

    public function id(): string { return 'performance'; }
    public function title(): string { return 'Performance'; }

    protected function collect(): void {
        $active = (array) get_option( 'active_plugins', [] );
        $cachePlugins = [
            'wp-super-cache/wp-cache.php',
            'w3-total-cache/w3-total-cache.php',
            'litespeed-cache/litespeed-cache.php',
            'wp-fastest-cache/wpFastestCache.php',
            'autoptimize/autoptimize.php',
            'breeze/breeze.php',
            'sg-cachepress/sg-cachepress.php',
            'cache-enabler/cache-enabler.php',
            'wp-optimize/wp-optimize.php',
        ];
        $hasCache = false; $cacheName = null;
        foreach ( $cachePlugins as $p ) {
            if ( in_array( $p, $active, true ) ) { $hasCache = true; $cacheName = dirname( $p ); break; }
        }
        $this->add( [
            'id'          => 'performance.page_cache',
            'title'       => 'Page Cache Plugin',
            'status'      => $hasCache ? 'pass' : 'fail',
            'value'       => $hasCache ? $cacheName : 'None detected',
            'expected'    => 'Active cache plugin',
            'description' => $hasCache
                ? 'A page cache plugin is active.'
                : 'No caching plugin detected. Install a caching plugin to improve speed.',
            'fix_action'  => $hasCache ? null : 'install_cache',
            'fix_label'   => $hasCache ? null : 'Install Cache Plugin',
            'weight'      => 10,
        ] );

        $hasObjectCache = file_exists( WP_CONTENT_DIR . '/object-cache.php' );
        $this->add( [
            'id'          => 'performance.object_cache',
            'title'       => 'Object Cache',
            'status'      => $hasObjectCache ? 'pass' : 'warn',
            'value'       => $hasObjectCache ? 'Active' : 'Not active',
            'expected'    => 'Active',
            'description' => $hasObjectCache
                ? 'Persistent object cache is active.'
                : 'No persistent object cache. Install the Redis Object Cache plugin (server must also have Redis running).',
            'fix_action'  => $hasObjectCache ? null : 'install_object_cache',
            'fix_label'   => $hasObjectCache ? null : 'Install Redis',
            'weight'      => 4,
        ] );

        $gzip = $this->detectGzip();
        $this->add( [
            'id'          => 'performance.gzip',
            'title'       => 'Gzip Compression',
            'status'      => $gzip ? 'pass' : 'warn',
            'value'       => $gzip ? 'Enabled' : 'Disabled',
            'expected'    => 'Enabled',
            'description' => $gzip
                ? 'Gzip compression is active.'
                : 'Enable gzip compression to reduce response sizes.',
            'fix_action'  => $gzip ? null : 'enable_gzip',
            'fix_label'   => $gzip ? null : 'Enable Gzip',
            'weight'      => 5,
        ] );

        $emojiRemoved = (bool) get_option( 'bizgrowhub_bloat_emojis_disabled', false );
        $this->add( [
            'id'          => 'performance.emoji',
            'title'       => 'Emoji Scripts',
            'status'      => $emojiRemoved ? 'pass' : 'warn',
            'value'       => $emojiRemoved ? 'Removed' : 'Loading',
            'expected'    => 'Removed',
            'description' => $emojiRemoved
                ? 'Emoji scripts are removed.'
                : 'WordPress emoji script adds ~15 KB. Disable if unused.',
            'fix_action'  => $emojiRemoved ? null : 'remove_bloat',
            'fix_label'   => $emojiRemoved ? null : 'Remove Bloat',
            'weight'      => 2,
        ] );

        $this->add( [
            'id'          => 'performance.heartbeat',
            'title'       => 'Heartbeat API',
            'status'      => 'pass',
            'value'       => 'Active',
            'expected'    => null,
            'description' => 'Heartbeat API is running. Consider limiting it on frontend for better performance.',
            'weight'      => 1,
        ] );
    }

    private function detectGzip(): bool {
        if ( function_exists( 'apache_get_modules' ) ) {
            $mods = apache_get_modules();
            if ( is_array( $mods ) && in_array( 'mod_deflate', $mods, true ) ) return true;
        }
        if ( ini_get( 'zlib.output_compression' ) ) return true;
        if ( strtolower( (string) ini_get( 'output_handler' ) ) === 'ob_gzhandler' ) return true;
        $ht = ABSPATH . '.htaccess';
        if ( file_exists( $ht ) && strpos( (string) @file_get_contents( $ht ), 'mod_deflate' ) !== false ) return true;
        return false;
    }
}
