<?php
/**
 * BizGrowHub Security Scanner
 * 
 * Malware detection and file integrity scanning
 * 
 * @package BizGrowHub
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BizGrowHub_Security_Scanner {
    
    /**
     * Malware patterns to detect
     */
    private $patterns = array(
        'eval\s*\('                 => 'Code execution (eval)',
        'base64_decode\s*\('        => 'Encoded payload',
        'gzinflate\s*\('            => 'Compressed code',
        'gzuncompress\s*\('         => 'Compressed code',
        'str_rot13\s*\('            => 'String obfuscation',
        'system\s*\('               => 'System command',
        'exec\s*\('                 => 'Command execution',
        'shell_exec\s*\('           => 'Shell execution',
        'passthru\s*\('             => 'Pass-through execution',
        'assert\s*\('               => 'Assertion execution',
        'create_function\s*\('      => 'Dynamic function creation',
        'preg_replace.*\/e'         => 'Regex code execution',
        'file_put_contents\s*\('    => 'File writing',
        'fwrite\s*\('               => 'File writing',
        'chmod\s*\(\s*[^,]+,\s*0[67]' => 'Suspicious permissions',
        '\$_POST\[.*\]\s*\('        => 'POST execution',
        '\$_GET\[.*\]\s*\('         => 'GET execution',
        'move_uploaded_file'        => 'File upload',
    );
    
    /**
     * Suspicious file names
     */
    private $suspicious_names = array(
        'c99.php',
        'r57.php',
        'shell.php',
        'wso.php',
        'backdoor.php',
        'malware.php',
        'hack.php',
        'webshell.php',
        'bypass.php',
        'admin-ajax-new.php',
        'uploader.php',
        'data.php',
        'wp-content.php',
        'wp-includes.php',
    );
    
    /**
     * Get quick security summary (for audit-data endpoint)
     */
    public function get_security_summary() {
        $last_scan = get_option( 'bizgrowhub_last_security_scan', array() );
        
        if ( empty( $last_scan ) ) {
            return array(
                'status' => 'not_scanned',
                'message' => 'No security scan performed yet',
                'scan_available' => true,
            );
        }
        
        $threats = isset( $last_scan['threats'] ) ? count( $last_scan['threats'] ) : 0;
        $critical = isset( $last_scan['critical'] ) ? $last_scan['critical'] : 0;
        
        return array(
            'status' => $threats > 0 ? ( $critical > 0 ? 'critical' : 'warning' ) : 'clean',
            'last_scan' => isset( $last_scan['timestamp'] ) ? $last_scan['timestamp'] : null,
            'threats_found' => $threats,
            'critical' => $critical,
            'warnings' => $threats - $critical,
            'files_scanned' => isset( $last_scan['files_scanned'] ) ? $last_scan['files_scanned'] : 0,
            'scan_available' => true,
        );
    }
    
    /**
     * Run full security scan
     */
    public function run_full_scan( $options = array() ) {
        set_time_limit( 300 ); // 5 minutes max
        
        $scan_paths = array(
            'root' => ABSPATH,
            'wp-content' => WP_CONTENT_DIR,
            'uploads' => wp_upload_dir()['basedir'],
            'plugins' => WP_PLUGIN_DIR,
            'themes' => get_theme_root(),
        );
        
        $threats = array();
        $files_scanned = 0;
        $start_time = microtime( true );
        
        foreach ( $scan_paths as $location => $path ) {
            if ( ! file_exists( $path ) ) {
                continue;
            }
            
            $files = $this->get_php_files( $path, $location );
            
            foreach ( $files as $file ) {
                $files_scanned++;
                
                $file_threats = $this->scan_file( $file );
                
                if ( ! empty( $file_threats ) ) {
                    $threats = array_merge( $threats, $file_threats );
                }
                
                // Limit scan time
                if ( microtime( true ) - $start_time > 240 ) { // 4 minutes
                    break 2;
                }
            }
        }
        
        // Count severity
        $critical = 0;
        $warnings = 0;
        
        foreach ( $threats as $threat ) {
            if ( $threat['severity'] === 'critical' ) {
                $critical++;
            } else {
                $warnings++;
            }
        }
        
        $scan_result = array(
            'timestamp' => current_time( 'mysql' ),
            'files_scanned' => $files_scanned,
            'threats' => $threats,
            'critical' => $critical,
            'warnings' => $warnings,
            'scan_duration' => round( microtime( true ) - $start_time, 2 ),
        );
        
        update_option( 'bizgrowhub_last_security_scan', $scan_result );
        
        return $scan_result;
    }
    
    /**
     * Get all PHP files in directory
     */
    private function get_php_files( $dir, $location = '' ) {
        $files = array();
        
        // Skip these directories
        $skip_dirs = array(
            'node_modules',
            'vendor',
            'cache',
            '.git',
            'backups',
        );
        
        if ( ! is_readable( $dir ) ) {
            return $files;
        }
        
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ),
                RecursiveIteratorIterator::SELF_FIRST
            );
            
            foreach ( $iterator as $file ) {
                if ( $file->isFile() && $file->getExtension() === 'php' ) {
                    $path = $file->getPathname();
                    
                    // Skip if in skip_dirs
                    $skip = false;
                    foreach ( $skip_dirs as $skip_dir ) {
                        if ( strpos( $path, $skip_dir ) !== false ) {
                            $skip = true;
                            break;
                        }
                    }
                    
                    if ( ! $skip ) {
                        $files[] = array(
                            'path' => $path,
                            'location' => $location,
                            'size' => $file->getSize(),
                            'modified' => $file->getMTime(),
                        );
                    }
                }
            }
        } catch ( Exception $e ) {
            // Handle permission errors silently
        }
        
        return $files;
    }
    
    /**
     * Scan individual file for threats
     */
    private function scan_file( $file ) {
        $threats = array();
        $file_path = $file['path'];
        
        if ( ! is_readable( $file_path ) ) {
            return $threats;
        }
        
        // Check file name
        $file_name = basename( $file_path );
        if ( in_array( strtolower( $file_name ), $this->suspicious_names ) ) {
            $threats[] = array(
                'id' => md5( $file_path . 'suspicious_name' ),
                'file' => $file_path,
                'location' => $file['location'],
                'type' => 'suspicious_filename',
                'severity' => 'critical',
                'description' => 'Suspicious file name: ' . $file_name,
                'line' => null,
                'code' => null,
                'fixable' => true,
            );
        }
        
        // Scan file content
        $content = file_get_contents( $file_path );
        
        if ( empty( $content ) ) {
            return $threats;
        }
        
        // Check each pattern
        foreach ( $this->patterns as $pattern => $description ) {
            if ( preg_match( '/' . $pattern . '/i', $content, $matches, PREG_OFFSET_CAPTURE ) ) {
                // Find line number
                $line_number = substr_count( substr( $content, 0, $matches[0][1] ), "\n" ) + 1;
                
                // Get code snippet
                $lines = explode( "\n", $content );
                $start = max( 0, $line_number - 3 );
                $end = min( count( $lines ), $line_number + 2 );
                $code_snippet = implode( "\n", array_slice( $lines, $start, $end - $start ) );
                
                // Determine severity
                $critical_patterns = array( 'eval', 'system', 'exec', 'shell_exec', 'base64_decode' );
                $is_critical = false;
                
                foreach ( $critical_patterns as $critical ) {
                    if ( stripos( $pattern, $critical ) !== false ) {
                        $is_critical = true;
                        break;
                    }
                }
                
                $threats[] = array(
                    'id' => md5( $file_path . $line_number . $pattern ),
                    'file' => $file_path,
                    'location' => $file['location'],
                    'type' => 'pattern_match',
                    'pattern' => $pattern,
                    'severity' => $is_critical ? 'critical' : 'warning',
                    'description' => $description,
                    'line' => $line_number,
                    'code' => $code_snippet,
                    'fixable' => false, // Pattern matches need manual review
                );
            }
        }
        
        return $threats;
    }
    
    /**
     * Get scan results
     */
    public function get_scan_results() {
        $last_scan = get_option( 'bizgrowhub_last_security_scan', array() );
        
        if ( empty( $last_scan ) ) {
            return array(
                'error' => 'No scan results available',
            );
        }
        
        return $last_scan;
    }
    
    /**
     * Quarantine a file
     */
    public function quarantine_file( $file_path ) {
        if ( ! file_exists( $file_path ) ) {
            return array(
                'success' => false,
                'message' => 'File does not exist',
            );
        }
        
        // Create quarantine directory
        $quarantine_dir = WP_CONTENT_DIR . '/bizgrowhub-quarantine/';
        
        if ( ! file_exists( $quarantine_dir ) ) {
            wp_mkdir_p( $quarantine_dir );
            
            // Add .htaccess to prevent execution
            file_put_contents(
                $quarantine_dir . '.htaccess',
                "Order deny,allow\nDeny from all"
            );
        }
        
        // Generate quarantine file name
        $file_name = basename( $file_path );
        $quarantine_file = $quarantine_dir . $file_name . '.' . time() . '.quarantine';
        
        // Move file
        if ( ! rename( $file_path, $quarantine_file ) ) {
            return array(
                'success' => false,
                'message' => 'Failed to move file to quarantine',
            );
        }
        
        // Log quarantine action
        $quarantine_log = get_option( 'bizgrowhub_quarantine_log', array() );
        
        $quarantine_log[] = array(
            'original_path' => $file_path,
            'quarantine_path' => $quarantine_file,
            'timestamp' => current_time( 'mysql' ),
            'file_name' => $file_name,
        );
        
        update_option( 'bizgrowhub_quarantine_log', $quarantine_log );
        
        return array(
            'success' => true,
            'message' => 'File moved to quarantine successfully',
            'quarantine_path' => $quarantine_file,
        );
    }
    
    /**
     * Delete a file
     */
    public function delete_file( $file_path ) {
        if ( ! file_exists( $file_path ) ) {
            return array(
                'success' => false,
                'message' => 'File does not exist',
            );
        }
        
        // Create backup first
        $backup_dir = WP_CONTENT_DIR . '/bizgrowhub-deleted-backup/';
        
        if ( ! file_exists( $backup_dir ) ) {
            wp_mkdir_p( $backup_dir );
        }
        
        $backup_file = $backup_dir . basename( $file_path ) . '.' . time() . '.backup';
        copy( $file_path, $backup_file );
        
        // Delete file
        if ( ! unlink( $file_path ) ) {
            return array(
                'success' => false,
                'message' => 'Failed to delete file',
            );
        }
        
        return array(
            'success' => true,
            'message' => 'File deleted successfully (backup created)',
            'backup_path' => $backup_file,
        );
    }
}
