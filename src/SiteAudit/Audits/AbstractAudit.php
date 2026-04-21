<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

abstract class AbstractAudit implements AuditModule {

    /** @var array<int, array<string, mixed>> */
    protected $checks = [];

    /**
     * Build a single check entry. Centralises the shape so every module is consistent.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    protected function check( array $fields ): array {
        return array_merge( [
            'id'          => '',
            'title'       => '',
            'status'      => 'info',   // pass | warn | fail | info
            'value'       => null,
            'expected'    => null,
            'description' => '',
            'fix_action'  => null,
            'fix_label'   => null,
            'weight'      => 1,
        ], $fields );
    }

    protected function add( array $fields ): void {
        $this->checks[] = $this->check( $fields );
    }

    public function run(): array {
        $this->checks = [];
        $this->collect();
        return [
            'category' => $this->id(),
            'title'    => $this->title(),
            'summary'  => $this->summary(),
            'checks'   => $this->checks,
        ];
    }

    abstract protected function collect(): void;

    protected function summary(): string {
        $fail = 0; $warn = 0; $total = count( $this->checks );
        foreach ( $this->checks as $c ) {
            if ( $c['status'] === 'fail' ) $fail++;
            elseif ( $c['status'] === 'warn' ) $warn++;
        }
        if ( $fail === 0 && $warn === 0 ) return 'All checks passed';
        if ( $fail > 0 ) return sprintf( '%d critical, %d warnings', $fail, $warn );
        return sprintf( '%d warnings out of %d', $warn, $total );
    }
}
