<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

class PhpConfigAudit extends AbstractAudit {

    public function id(): string { return 'phpconfig'; }
    public function title(): string { return 'PHP Configuration'; }

    protected function collect(): void {
        $miv = (int) ini_get( 'max_input_vars' );
        $mivStatus = $miv >= 3000 ? 'pass' : ( $miv >= 1000 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'phpconfig.max_input_vars',
            'title'       => 'Max Input Vars',
            'status'      => $mivStatus,
            'value'       => $miv ?: 'unknown',
            'expected'    => '3000+',
            'description' => $mivStatus === 'pass'
                ? 'Max input vars is adequate.'
                : 'Large forms (long menus, big posts) may silently drop fields.',
            'fix_action'  => $mivStatus === 'pass' ? null : 'fix_php_limits',
            'fix_label'   => $mivStatus === 'pass' ? null : 'Fix PHP Limits',
            'weight'      => 3,
        ] );

        $fopen = (bool) ini_get( 'allow_url_fopen' );
        $this->add( [
            'id'          => 'phpconfig.allow_url_fopen',
            'title'       => 'Allow URL fopen',
            'status'      => $fopen ? 'pass' : 'warn',
            'value'       => $fopen ? 'Enabled' : 'Disabled',
            'expected'    => 'Enabled',
            'description' => $fopen
                ? 'URL fopen is enabled. Remote resources accessible.'
                : 'Some plugins can\'t fetch remote data without this.',
            'weight'      => 1,
        ] );

        $exts = [
            'curl'     => [ 'cURL Extension',           true,  5, 'cURL extension is available.',            'cURL is required for outgoing HTTP.' ],
            'openssl'  => [ 'OpenSSL Extension',        true,  5, 'OpenSSL is available for secure connections.', 'OpenSSL missing — HTTPS calls will fail.' ],
            'mbstring' => [ 'mbstring Extension',       true,  3, 'Multi-byte string handling available.',   'mbstring missing — Bengali/Arabic strings may break.' ],
            'intl'     => [ 'Intl Extension',           false, 1, 'Internationalization extension is available.', 'Intl recommended for proper locale formatting.' ],
            'json'     => [ 'JSON Extension',           true,  3, 'JSON extension is available.',            'JSON extension missing — WordPress will break.' ],
        ];
        foreach ( $exts as $name => [ $title, $required, $weight, $descOn, $descOff ] ) {
            $loaded = extension_loaded( $name );
            $status = $loaded ? 'pass' : ( $required ? 'fail' : 'warn' );
            $this->add( [
                'id'          => 'phpconfig.' . $name,
                'title'       => $title,
                'status'      => $status,
                'value'       => $loaded ? 'Loaded' : 'Missing',
                'expected'    => 'Loaded',
                'description' => $loaded ? $descOn : $descOff,
                'weight'      => $weight,
            ] );
        }

        $gd = extension_loaded( 'gd' );
        $im = extension_loaded( 'imagick' );
        $imgOk = $gd || $im;
        $this->add( [
            'id'          => 'phpconfig.image',
            'title'       => 'Image Processing',
            'status'      => $imgOk ? 'pass' : 'fail',
            'value'       => $im ? 'Imagick' : ( $gd ? 'GD' : 'None' ),
            'expected'    => 'GD or Imagick',
            'description' => $imgOk
                ? 'Image processing library available.'
                : 'No image library — WordPress can\'t resize uploads.',
            'weight'      => 4,
        ] );
    }
}
