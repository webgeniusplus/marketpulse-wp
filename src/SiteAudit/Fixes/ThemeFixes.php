<?php
namespace BizGrowHub\SiteAudit\Fixes;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Theme-related fixes: creates a proper child theme and switches to it.
 */
class ThemeFixes {

    /** @param array<string, mixed> $params */
    public function createChildTheme( array $params ): array {
        $parent = wp_get_theme();

        // If already a child theme, nothing to do
        if ( $parent->parent() ) {
            return [ 'status' => 'success', 'changes' => [ 'message' => 'Already using a child theme' ] ];
        }

        $parentSlug   = $parent->get_stylesheet();
        $parentName   = $parent->get( 'Name' );
        $childSlug    = $parentSlug . '-child';
        $themeRoot    = get_theme_root();
        $childPath    = trailingslashit( $themeRoot ) . $childSlug;

        if ( is_dir( $childPath ) ) {
            // Folder exists — just switch to it if it has a valid child style.css
            if ( file_exists( $childPath . '/style.css' ) ) {
                switch_theme( $childSlug );
                return [
                    'status'  => 'success',
                    'changes' => [ 'message' => 'Existing child theme activated', 'theme' => $childSlug ],
                ];
            }
            return [ 'status' => 'failed', 'error' => "A folder at {$childPath} exists but is not a valid child theme. Manual cleanup needed." ];
        }

        if ( ! wp_mkdir_p( $childPath ) ) {
            return [ 'status' => 'failed', 'error' => "Could not create {$childPath}. Check themes directory permissions." ];
        }

        $styleCss = $this->styleCss( $parentName, $parentSlug );
        if ( file_put_contents( $childPath . '/style.css', $styleCss ) === false ) {
            @rmdir( $childPath );
            return [ 'status' => 'failed', 'error' => 'Could not write child theme style.css' ];
        }

        $functions = $this->functionsPhp( $parentSlug );
        if ( file_put_contents( $childPath . '/functions.php', $functions ) === false ) {
            @unlink( $childPath . '/style.css' );
            @rmdir( $childPath );
            return [ 'status' => 'failed', 'error' => 'Could not write child theme functions.php' ];
        }

        // Copy screenshot from parent if present — gives a nice admin preview
        $parentScreenshot = null;
        foreach ( [ 'screenshot.png', 'screenshot.jpg' ] as $name ) {
            $src = trailingslashit( $parent->get_stylesheet_directory() ) . $name;
            if ( file_exists( $src ) ) { $parentScreenshot = $src; break; }
        }
        if ( $parentScreenshot ) {
            @copy( $parentScreenshot, $childPath . '/' . basename( $parentScreenshot ) );
        }

        @chmod( $childPath . '/style.css', 0644 );
        @chmod( $childPath . '/functions.php', 0644 );

        // Activate the child theme
        switch_theme( $childSlug );

        return [
            'status'  => 'success',
            'changes' => [
                'created'    => str_replace( ABSPATH, '', $childPath ),
                'parent'     => $parentSlug,
                'child_slug' => $childSlug,
                'activated'  => true,
            ],
        ];
    }

    private function styleCss( string $parentName, string $parentSlug ): string {
        $site = home_url();
        return <<<CSS
/*
Theme Name:     {$parentName} Child
Theme URI:      {$site}
Description:    Child theme for {$parentName}. Created by BizGrowHub Site Audit — customizations here survive parent theme updates.
Author:         BizGrowHub
Template:       {$parentSlug}
Version:        1.0.0
Text Domain:    {$parentSlug}-child
*/

/* Add your custom CSS below */

CSS;
    }

    private function functionsPhp( string $parentSlug ): string {
        $safeHandle = preg_replace( '/[^a-z0-9_-]/i', '_', $parentSlug ) . '-parent-style';
        return <<<PHP
<?php
/**
 * {$parentSlug}-child functions and definitions
 * Created by BizGrowHub Site Audit.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'wp_enqueue_scripts', function () {
    wp_enqueue_style(
        '{$safeHandle}',
        get_template_directory_uri() . '/style.css',
        array(),
        wp_get_theme()->parent() ? wp_get_theme()->parent()->get( 'Version' ) : null
    );
    wp_enqueue_style(
        '{$parentSlug}-child-style',
        get_stylesheet_uri(),
        array( '{$safeHandle}' ),
        wp_get_theme()->get( 'Version' )
    );
} );

PHP;
    }
}
