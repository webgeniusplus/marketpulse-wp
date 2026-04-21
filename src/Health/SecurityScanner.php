<?php
namespace BizGrowHub\Health;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Security Scanner — malware & backdoor detection.
 *
 * Focuses on REAL threats: obfuscated backdoors, web shells, phishing scripts,
 * injected spam, and PHP files in uploads.  Legitimate plugin code that uses
 * eval/exec/fwrite is NOT flagged — only suspicious *combinations* that
 * indicate actual malware.
 */
class SecurityScanner {

    // ── Critical: definitive malware signatures only ──────────────────────
    // These patterns match SPECIFIC malware constructs, not general PHP usage.
    // A clean WordPress site with legitimate plugins should have ZERO matches.
    private array $criticalPatterns = [
        // Obfuscated execution — the #1 malware fingerprint.
        // Legitimate code NEVER wraps eval around decode/inflate/rot13.
        'eval\s*\(\s*base64_decode\s*\('                          => 'Backdoor: eval(base64_decode(...))',
        'eval\s*\(\s*gzinflate\s*\('                              => 'Backdoor: eval(gzinflate(...))',
        'eval\s*\(\s*gzuncompress\s*\('                            => 'Backdoor: eval(gzuncompress(...))',
        'eval\s*\(\s*str_rot13\s*\('                               => 'Backdoor: eval(str_rot13(...))',
        'eval\s*\(\s*stripslashes\s*\(\s*\$_(POST|GET|REQUEST|COOKIE)' => 'Backdoor: eval from user input',
        'assert\s*\(\s*\$_(POST|GET|REQUEST|COOKIE)'              => 'Backdoor: assert from user input',

        // Direct eval/exec of raw superglobals — no legitimate plugin does this.
        'eval\s*\(\s*\$_(POST|GET|REQUEST|COOKIE)\s*\['           => 'Backdoor: eval($_POST/$_GET)',
        '(system|passthru|shell_exec)\s*\(\s*\$_(POST|GET|REQUEST|COOKIE)' => 'Shell from user input',

        // Superglobal used as callable — e.g. $_GET['func']('arg')
        '\$_(POST|GET|REQUEST|COOKIE)\s*\[\s*[^\]]+\]\s*\('       => 'Backdoor: user input as function call',

        // Known web shell strings (unique identifiers from popular shells)
        'FilesMan|WSO_VERSION|c99shell|r57shell'                   => 'Known web shell detected',
        'b374k\s*shell|p0wny\s*@shell|alfa\s*shell'               => 'Known web shell detected',
        '\$auth_pass\s*=\s*[\'"][a-f0-9]{32}[\'"]'                => 'Web shell password hash',

        // wp-vcd malware (very common WordPress infection)
        'class\.theme-modules\.php|wp-vcd\.php'                    => 'wp-vcd malware signature',
        'if\s*\(\s*isset\s*\(\s*\$_REQUEST\s*\[\s*[\'"]action[\'"]\s*\]\s*\)\s*&&\s*\$_REQUEST\s*\[\s*[\'"]action[\'"]\s*\]\s*==\s*[\'"]theme_' => 'wp-vcd malware pattern',

        // Hidden iframe/redirect injection
        '<iframe[^>]+style\s*=\s*[\'"][^"\']*display\s*:\s*none'   => 'Hidden iframe injection',
        'document\.write\s*\(\s*unescape\s*\('                     => 'Obfuscated JavaScript injection',
    ];

    // ── Warning: highly suspicious, review recommended ─────────────────────
    // These CAN appear in legitimate code but are uncommon enough to flag.
    private array $warningPatterns = [
        // File inclusion from user input — very dangerous
        '(include|require)(_once)?\s*\(\s*\$_(POST|GET|REQUEST)'  => 'File inclusion from user input',
        // Remote file inclusion with URL
        '(include|require)(_once)?\s*\(\s*[\'"]https?://'          => 'Remote file inclusion',
        // Injected code via create_function in wp_head (common malware vector)
        'add_action\s*\(\s*[\'"]wp_head[\'"]\s*,\s*create_function' => 'Injected code in wp_head hook',
        // Disabling security functions
        'ini_set\s*\(\s*[\'"]disable_functions'                     => 'Disabling PHP security restrictions',
    ];

    // Known web shell / backdoor file names
    private array $suspiciousNames = [
        'c99.php', 'r57.php', 'shell.php', 'wso.php', 'backdoor.php',
        'malware.php', 'hack.php', 'webshell.php', 'bypass.php',
        'b374k.php', 'p0wny.php', 'alfashell.php', 'minishell.php',
        'wp-info.php', 'wp-tmp.php', 'wp-feed.php', 'wp-vcd.php',
        'class.theme-modules.php', // wp-vcd malware
    ];

    public function getSecuritySummary(): array {
        $lastScan = get_option( 'bizgrowhub_last_security_scan', [] );

        if ( empty( $lastScan ) ) {
            return [
                'status'         => 'not_scanned',
                'message'        => 'No security scan performed yet',
                'scan_available' => true,
            ];
        }

        $threats  = isset( $lastScan['threats'] ) ? count( $lastScan['threats'] ) : 0;
        $critical = $lastScan['critical'] ?? 0;

        return [
            'status'        => $threats > 0 ? ( $critical > 0 ? 'critical' : 'warning' ) : 'clean',
            'last_scan'     => $lastScan['timestamp'] ?? null,
            'threats_found' => $threats,
            'critical'      => $critical,
            'warnings'      => $threats - $critical,
            'files_scanned' => $lastScan['files_scanned'] ?? 0,
            'scan_available' => true,
        ];
    }

    public function runFullScan( array $options = [] ): array {
        set_time_limit( 300 );

        $scanPaths = [
            'plugins'    => WP_PLUGIN_DIR,
            'themes'     => get_theme_root(),
            'uploads'    => wp_upload_dir()['basedir'],
            'mu-plugins' => WPMU_PLUGIN_DIR,
        ];

        $threats      = [];
        $filesScanned = 0;
        $startTime    = microtime( true );

        foreach ( $scanPaths as $location => $path ) {
            if ( ! file_exists( $path ) ) continue;

            $files = $this->getPhpFiles( $path, $location );
            foreach ( $files as $file ) {
                $filesScanned++;
                $fileThreats = $this->scanFile( $file );
                if ( ! empty( $fileThreats ) ) {
                    $threats = array_merge( $threats, $fileThreats );
                }
                if ( microtime( true ) - $startTime > 240 ) break 2;
            }
        }

        $critical = 0;
        $warnings = 0;
        foreach ( $threats as $threat ) {
            if ( $threat['severity'] === 'critical' ) $critical++;
            else $warnings++;
        }

        $scanResult = [
            'timestamp'     => current_time( 'mysql' ),
            'files_scanned' => $filesScanned,
            'threats'       => $threats,
            'critical'      => $critical,
            'warnings'      => $warnings,
            'scan_duration' => round( microtime( true ) - $startTime, 2 ),
        ];

        update_option( 'bizgrowhub_last_security_scan', $scanResult );
        return $scanResult;
    }

    private function getPhpFiles( string $dir, string $location ): array {
        $files    = [];
        $skipDirs = [
            'node_modules', 'vendor', 'cache', '.git', 'backups',
            'bizgrowhub-quarantine', 'bizgrowhub-deleted-backup',
            'bizgrowhub-wp', // Skip our own plugin
        ];

        if ( ! is_readable( $dir ) ) return $files;

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator( $dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
                \RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ( $iterator as $file ) {
                $path = $file->getPathname();
                $ext  = strtolower( $file->getExtension() );

                // In uploads: flag ANY PHP/PHTML file (should never be there)
                if ( $location === 'uploads' ) {
                    if ( $file->isFile() && in_array( $ext, [ 'php', 'phtml', 'php5', 'php7', 'phar' ], true ) ) {
                        $files[] = [
                            'path'     => $path,
                            'location' => $location,
                            'size'     => $file->getSize(),
                            'modified' => $file->getMTime(),
                            'in_uploads' => true,
                        ];
                    }
                    continue;
                }

                if ( ! $file->isFile() || $ext !== 'php' ) continue;

                $skip = false;
                foreach ( $skipDirs as $skipDir ) {
                    if ( strpos( $path, DIRECTORY_SEPARATOR . $skipDir . DIRECTORY_SEPARATOR ) !== false
                      || strpos( $path, '/' . $skipDir . '/' ) !== false ) {
                        $skip = true;
                        break;
                    }
                }

                if ( ! $skip ) {
                    $files[] = [
                        'path'     => $path,
                        'location' => $location,
                        'size'     => $file->getSize(),
                        'modified' => $file->getMTime(),
                    ];
                }
            }
        } catch ( \Exception $e ) {
            // Permission errors — skip silently
        }

        return $files;
    }

    private function scanFile( array $file ): array {
        $threats  = [];
        $filePath = $file['path'];

        if ( ! is_readable( $filePath ) ) return $threats;

        $fileName = strtolower( basename( $filePath ) );

        // ── PHP in uploads = always critical ────────────────────────────────
        if ( ! empty( $file['in_uploads'] ) ) {
            $threats[] = [
                'id'          => md5( $filePath . 'php_in_uploads' ),
                'file'        => $filePath,
                'location'    => $file['location'],
                'type'        => 'php_in_uploads',
                'severity'    => 'critical',
                'description' => 'PHP file in uploads directory (likely backdoor)',
                'line'        => null,
                'code'        => null,
                'fixable'     => true,
            ];
            // Still scan content for details
        }

        // ── Known malware file names ────────────────────────────────────────
        if ( in_array( $fileName, $this->suspiciousNames, true ) ) {
            $threats[] = [
                'id'          => md5( $filePath . 'suspicious_name' ),
                'file'        => $filePath,
                'location'    => $file['location'],
                'type'        => 'suspicious_filename',
                'severity'    => 'critical',
                'description' => 'Known malware/shell filename: ' . $fileName,
                'line'        => null,
                'code'        => null,
                'fixable'     => true,
            ];
        }

        // ── Content scanning ────────────────────────────────────────────────
        // Skip very large files (>2MB) — unlikely to be a simple PHP backdoor
        if ( $file['size'] > 2 * 1024 * 1024 ) return $threats;

        $content = @file_get_contents( $filePath );
        if ( empty( $content ) ) return $threats;

        // Critical patterns (malware signatures)
        foreach ( $this->criticalPatterns as $pattern => $description ) {
            if ( @preg_match( '/' . $pattern . '/is', $content, $matches, PREG_OFFSET_CAPTURE ) ) {
                $threats[] = $this->buildThreat( $filePath, $file, $content, $matches, $pattern, $description, 'critical' );
            }
        }

        // Warning patterns (suspicious but not definitive)
        foreach ( $this->warningPatterns as $pattern => $description ) {
            if ( @preg_match( '/' . $pattern . '/is', $content, $matches, PREG_OFFSET_CAPTURE ) ) {
                $threats[] = $this->buildThreat( $filePath, $file, $content, $matches, $pattern, $description, 'warning' );
            }
        }

        return $threats;
    }

    private function buildThreat( string $filePath, array $file, string $content, array $matches, string $pattern, string $description, string $severity ): array {
        $lineNumber  = substr_count( substr( $content, 0, $matches[0][1] ), "\n" ) + 1;
        $lines       = explode( "\n", $content );
        $start       = max( 0, $lineNumber - 3 );
        $codeSnippet = implode( "\n", array_slice( $lines, $start, 5 ) );

        return [
            'id'          => md5( $filePath . $lineNumber . $pattern ),
            'file'        => $filePath,
            'location'    => $file['location'],
            'type'        => 'pattern_match',
            'pattern'     => $pattern,
            'severity'    => $severity,
            'description' => $description,
            'line'        => $lineNumber,
            'code'        => $codeSnippet,
            'fixable'     => true,
        ];
    }

    public function getScanResults(): array {
        $lastScan = get_option( 'bizgrowhub_last_security_scan', [] );
        return empty( $lastScan ) ? [ 'error' => 'No scan results available' ] : $lastScan;
    }

    public function quarantineFile( string $filePath ): array {
        if ( ! file_exists( $filePath ) ) {
            return [ 'success' => false, 'message' => 'File does not exist' ];
        }

        $quarantineDir = WP_CONTENT_DIR . '/bizgrowhub-quarantine/';
        if ( ! file_exists( $quarantineDir ) ) {
            wp_mkdir_p( $quarantineDir );
            @file_put_contents( $quarantineDir . '.htaccess', "Order deny,allow\nDeny from all" );
            @file_put_contents( $quarantineDir . 'index.php', '<?php // Silence is golden.' );
        }

        $quarantineFile = $quarantineDir . basename( $filePath ) . '.' . time() . '.quarantine';
        if ( ! @rename( $filePath, $quarantineFile ) ) {
            return [ 'success' => false, 'message' => 'Failed to move file to quarantine' ];
        }

        $log   = get_option( 'bizgrowhub_quarantine_log', [] );
        $log[] = [
            'original_path'   => $filePath,
            'quarantine_path' => $quarantineFile,
            'timestamp'       => current_time( 'mysql' ),
            'file_name'       => basename( $filePath ),
        ];
        update_option( 'bizgrowhub_quarantine_log', $log );

        return [ 'success' => true, 'message' => 'File moved to quarantine successfully', 'quarantine_path' => $quarantineFile ];
    }

    public function deleteFile( string $filePath ): array {
        if ( ! file_exists( $filePath ) ) {
            return [ 'success' => false, 'message' => 'File does not exist' ];
        }

        $backupDir = WP_CONTENT_DIR . '/bizgrowhub-deleted-backup/';
        if ( ! file_exists( $backupDir ) ) wp_mkdir_p( $backupDir );

        $backupFile = $backupDir . basename( $filePath ) . '.' . time() . '.backup';
        @copy( $filePath, $backupFile );

        if ( ! @unlink( $filePath ) ) {
            return [ 'success' => false, 'message' => 'Failed to delete file' ];
        }

        return [ 'success' => true, 'message' => 'File deleted successfully (backup created)', 'backup_path' => $backupFile ];
    }
}
