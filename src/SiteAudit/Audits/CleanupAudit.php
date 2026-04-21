<?php
namespace BizGrowHub\SiteAudit\Audits;

if ( ! defined( 'ABSPATH' ) ) exit;

class CleanupAudit extends AbstractAudit {

    public function id(): string { return 'cleanup'; }
    public function title(): string { return 'Database Cleanup'; }

    protected function collect(): void {
        global $wpdb;

        $revs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
        $revStatus = $revs < 50 ? 'pass' : ( $revs < 200 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'cleanup.revisions',
            'title'       => 'Post Revisions',
            'status'      => $revStatus,
            'value'       => $revs,
            'expected'    => '< 50',
            'description' => $revStatus === 'pass'
                ? 'Revision count is low.'
                : $revs . ' revisions found. Clean them up to reduce database size.',
            'fix_action'  => $revStatus === 'pass' ? null : 'cleanup_database',
            'fix_label'   => $revStatus === 'pass' ? null : 'Clean Database',
            'weight'      => 3,
        ] );

        $drafts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" );
        $this->add( [
            'id'          => 'cleanup.auto_drafts',
            'title'       => 'Auto-Draft Posts',
            'status'      => $drafts < 5 ? 'pass' : 'warn',
            'value'       => $drafts,
            'expected'    => '< 5',
            'description' => $drafts < 5 ? 'Auto-drafts are minimal.' : 'Auto-drafts pile up when editors abandon the editor.',
            'fix_action'  => $drafts < 5 ? null : 'cleanup_database',
            'fix_label'   => $drafts < 5 ? null : 'Clean Database',
            'weight'      => 1,
        ] );

        $trash = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'" );
        $this->add( [
            'id'          => 'cleanup.trash',
            'title'       => 'Trashed Posts',
            'status'      => $trash === 0 ? 'pass' : 'warn',
            'value'       => $trash,
            'expected'    => '0',
            'description' => $trash === 0 ? 'No trashed posts.' : 'Empty the trash to free DB space.',
            'fix_action'  => $trash > 0 ? 'cleanup_database' : null,
            'fix_label'   => $trash > 0 ? 'Clean Database' : null,
            'weight'      => 1,
        ] );

        $spam = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'" );
        $spamStatus = $spam === 0 ? 'pass' : ( $spam < 50 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'cleanup.spam',
            'title'       => 'Spam Comments',
            'status'      => $spamStatus,
            'value'       => $spam,
            'expected'    => '0',
            'description' => $spamStatus === 'pass'
                ? 'No spam comments.'
                : 'Clear spam regularly — they bloat the comments table.',
            'fix_action'  => $spamStatus === 'pass' ? null : 'cleanup_database',
            'fix_label'   => $spamStatus === 'pass' ? null : 'Clean Database',
            'weight'      => 2,
        ] );

        $expired = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->options}
             WHERE option_name LIKE '\\_transient\\_timeout\\_%' AND option_value < UNIX_TIMESTAMP()"
        );
        $this->add( [
            'id'          => 'cleanup.transients',
            'title'       => 'Expired Transients',
            'status'      => $expired < 10 ? 'pass' : 'warn',
            'value'       => $expired,
            'expected'    => '< 10',
            'description' => $expired < 10
                ? 'Minimal expired transients.'
                : 'Expired transients still on disk. Purge them to shrink the options table.',
            'fix_action'  => $expired < 10 ? null : 'cleanup_database',
            'fix_label'   => $expired < 10 ? null : 'Clean Database',
            'weight'      => 2,
        ] );

        $orphanMeta = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} pm
             LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE p.ID IS NULL"
        );
        $orphanStatus = $orphanMeta < 100 ? 'pass' : ( $orphanMeta < 500 ? 'warn' : 'fail' );
        $this->add( [
            'id'          => 'cleanup.orphan_meta',
            'title'       => 'Orphaned Post Meta',
            'status'      => $orphanStatus,
            'value'       => $orphanMeta,
            'expected'    => '< 100',
            'description' => $orphanStatus === 'pass'
                ? 'Minimal orphaned metadata.'
                : 'Orphaned meta rows reference deleted posts. Safe to delete.',
            'fix_action'  => $orphanStatus === 'pass' ? null : 'cleanup_database',
            'fix_label'   => $orphanStatus === 'pass' ? null : 'Clean Database',
            'weight'      => 3,
        ] );
    }
}
