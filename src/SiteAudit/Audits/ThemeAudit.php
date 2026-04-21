<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

class ThemeAudit extends AbstractAudit {

    public function id(): string { return 'theme'; }
    public function title(): string { return 'Theme'; }

    protected function collect(): void {
        $theme  = wp_get_theme();
        $parent = $theme->parent();

        $this->add( [
            'id'          => 'theme.active',
            'title'       => 'Active Theme',
            'status'      => 'pass',
            'value'       => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
            'expected'    => null,
            'description' => 'Active theme: ' . $theme->get( 'Name' ) . '.',
            'weight'      => 1,
        ] );

        $isChild = $parent !== false;
        $this->add( [
            'id'          => 'theme.child',
            'title'       => 'Child Theme',
            'status'      => $isChild ? 'pass' : 'warn',
            'value'       => $isChild ? 'Yes (Parent: ' . $parent->get( 'Name' ) . ')' : 'No',
            'expected'    => 'Yes',
            'description' => $isChild
                ? 'Using a child theme. Customizations are safe from parent theme updates.'
                : 'Without a child theme, direct edits will be lost on theme updates.',
            'fix_action'  => $isChild ? null : 'create_child_theme',
            'fix_label'   => $isChild ? null : 'Create Child Theme',
            'weight'      => 4,
        ] );

        $transient    = get_site_transient( 'update_themes' );
        $stylesheet   = get_option( 'stylesheet' );
        $updatePending = isset( $transient->response[ $stylesheet ] );
        $this->add( [
            'id'          => 'theme.update',
            'title'       => 'Theme Update',
            'status'      => $updatePending ? 'warn' : 'pass',
            'value'       => $updatePending ? 'Update available' : 'Up to date',
            'expected'    => 'Up to date',
            'description' => $updatePending
                ? 'A newer version of your active theme is available.'
                : 'Theme is up to date.',
            'fix_action'  => $updatePending ? 'update_theme' : null,
            'fix_label'   => $updatePending ? 'Update Theme' : null,
            'weight'      => 3,
        ] );

        $allThemes = wp_get_themes();
        $count     = count( $allThemes ) - 1;
        if ( $isChild ) $count = max( 0, $count - 1 );
        $this->add( [
            'id'          => 'theme.inactive',
            'title'       => 'Inactive Themes',
            'status'      => $count <= 1 ? 'pass' : 'warn',
            'value'       => $count,
            'expected'    => '0-1',
            'description' => $count <= 1
                ? 'Minimal inactive themes.'
                : 'Delete themes you don\'t use. Even inactive ones receive updates.',
            'weight'      => 2,
        ] );
    }
}
