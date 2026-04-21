<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

class PhpAudit extends AbstractAudit {

    public function id(): string { return 'php'; }
    public function title(): string { return 'PHP Environment'; }

    protected function collect(): void {
        $version = phpversion();
        $status  = version_compare( $version, '8.1', '>=' ) ? 'pass'
                : ( version_compare( $version, '8.0', '>=' ) ? 'warn' : 'fail' );

        $this->add( [
            'id'          => 'php.version',
            'title'       => 'PHP Version',
            'status'      => $status,
            'value'       => $version,
            'expected'    => '8.0+',
            'description' => $status === 'pass'
                ? 'Running a modern PHP version.'
                : ( $status === 'warn'
                    ? 'PHP 8.0 works but 8.1+ is recommended for performance.'
                    : 'Running an unsupported PHP version. Upgrade immediately.' ),
            'fix_action'  => $status === 'fail' ? 'upgrade_php' : null,
            'fix_label'   => $status === 'fail' ? 'Upgrade PHP' : null,
            'weight'      => 5,
        ] );

        $specs = [
            'memory_limit'        => [ 'Memory Limit',       '256M',  '256M+', 5 ],
            'max_execution_time'  => [ 'Max Execution Time', 120,     '120s+', 3 ],
            'upload_max_filesize' => [ 'Upload Max Filesize','64M',   '64M+',  3 ],
            'post_max_size'       => [ 'Post Max Size',      '64M',   '64M+',  3 ],
        ];
        foreach ( $specs as $key => [ $title, $target, $expected, $weight ] ) {
            $current = ini_get( $key );
            $ok      = $this->meets( $key, $current, $target );
            $this->add( [
                'id'          => 'php.' . $key,
                'title'       => $title,
                'status'      => $ok ? 'pass' : 'warn',
                'value'       => $current ?: 'unknown',
                'expected'    => $expected,
                'description' => $ok
                    ? strtolower( $title ) . ' is adequate.'
                    : 'Recommended minimum is ' . $expected . '.',
                'fix_action'  => $ok ? null : 'fix_php_limits',
                'fix_label'   => $ok ? null : 'Fix PHP Limits',
                'weight'      => $weight,
            ] );
        }
    }

    /** @param int|string $current @param int|string $target */
    private function meets( string $key, $current, $target ): bool {
        if ( $key === 'max_execution_time' ) return (int) $current >= (int) $target;
        return $this->toBytes( (string) $current ) >= $this->toBytes( (string) $target );
    }

    private function toBytes( string $v ): int {
        $v = trim( $v );
        if ( $v === '' || $v === '-1' ) return PHP_INT_MAX;
        $unit = strtolower( substr( $v, -1 ) );
        $num  = (int) $v;
        return match ( $unit ) {
            'g' => $num * 1073741824,
            'm' => $num * 1048576,
            'k' => $num * 1024,
            default => $num,
        };
    }
}
