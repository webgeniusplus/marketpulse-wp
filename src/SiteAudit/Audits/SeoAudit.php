<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

class SeoAudit extends AbstractAudit {

    public function id(): string { return 'seo'; }
    public function title(): string { return 'SEO'; }

    protected function collect(): void {
        $structure = (string) get_option( 'permalink_structure', '' );
        $ugly      = $structure === '' || $structure === '/?p=%post_id%';
        $this->add( [
            'id'          => 'seo.permalinks',
            'title'       => 'SEO-Friendly Permalinks',
            'status'      => $ugly ? 'fail' : 'pass',
            'value'       => $ugly ? 'Plain' : $structure,
            'expected'    => '/%postname%/ or similar',
            'description' => $ugly
                ? 'Ugly URLs hurt SEO and sharing. Switch to Post Name structure.'
                : 'Using SEO-friendly permalink structure.',
            'fix_action'  => $ugly ? 'set_pretty_permalinks' : null,
            'fix_label'   => $ugly ? 'Fix Permalinks' : null,
            'weight'      => 10,
        ] );

        $visible = (bool) get_option( 'blog_public', 1 );
        $this->add( [
            'id'          => 'seo.visibility',
            'title'       => 'Search Engine Visibility',
            'status'      => $visible ? 'pass' : 'fail',
            'value'       => $visible ? 'Visible' : 'Discouraged',
            'expected'    => 'Visible',
            'description' => $visible
                ? 'Site is visible to search engines.'
                : 'Site blocks search engines. Your site will not rank.',
            'fix_action'  => $visible ? null : 'enable_search_visibility',
            'fix_label'   => $visible ? null : 'Enable Visibility',
            'weight'      => 10,
        ] );

        $title   = (string) get_bloginfo( 'name' );
        $genericTitle = $title === '' || stripos( $title, 'Just another WordPress site' ) !== false;
        $this->add( [
            'id'          => 'seo.title',
            'title'       => 'Site Title',
            'status'      => $genericTitle ? 'warn' : 'pass',
            'value'       => $title ?: '(empty)',
            'expected'    => 'Custom title',
            'description' => $genericTitle
                ? 'Generic site title hurts brand recognition and search snippets.'
                : 'Site title is set.',
            'fix_action'  => $genericTitle ? 'set_site_title' : null,
            'fix_label'   => $genericTitle ? 'Set Title' : null,
            'weight'      => 3,
        ] );

        $tagline = (string) get_bloginfo( 'description' );
        $genericTag = stripos( $tagline, 'Just another WordPress site' ) !== false;
        $tagStatus = $genericTag || $tagline === '' ? 'warn' : 'pass';
        $this->add( [
            'id'          => 'seo.tagline',
            'title'       => 'Site Tagline',
            'status'      => $tagStatus,
            'value'       => $tagline ?: '(empty)',
            'expected'    => 'Custom tagline',
            'description' => $tagStatus === 'pass'
                ? 'Site tagline is customized.'
                : 'Replace the default tagline with a real description.',
            'fix_action'  => $tagStatus === 'pass' ? null : 'set_site_tagline',
            'fix_label'   => $tagStatus === 'pass' ? null : 'Set Tagline',
            'weight'      => 2,
        ] );

        $active = (array) get_option( 'active_plugins', [] );
        $seoPlugins = [
            'wordpress-seo/wp-seo.php'                    => 'Yoast SEO',
            'all-in-one-seo-pack/all_in_one_seo_pack.php' => 'All in One SEO',
            'seo-by-rank-math/rank-math.php'              => 'Rank Math',
            'seopress/seopress.php'                       => 'SEOPress',
        ];
        $foundSeo = null;
        foreach ( $seoPlugins as $slug => $name ) {
            if ( in_array( $slug, $active, true ) ) { $foundSeo = $name; break; }
        }
        $this->add( [
            'id'          => 'seo.plugin',
            'title'       => 'SEO Plugin',
            'status'      => $foundSeo ? 'pass' : 'warn',
            'value'       => $foundSeo ?: 'Not detected',
            'expected'    => 'Active',
            'description' => $foundSeo
                ? "{$foundSeo} is active."
                : 'No SEO plugin detected. Install Yoast SEO or Rank Math for better optimization.',
            'fix_action'  => $foundSeo ? null : 'install_seo_plugin',
            'fix_label'   => $foundSeo ? null : 'Install SEO Plugin',
            'weight'      => 5,
        ] );
    }
}
