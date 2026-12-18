<?php
// Enable debug mode for troubleshooting timestamp parsing issues if not already defined
if (!defined('DEBUG_MODE')) {
    define('DEBUG_MODE', true);
}

/**
 * Utility Functions
 */

// CSRF validation function
function validateCSRF() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            die('CSRF token validation failed. Please refresh the page and try again.');
        }
    }
}

// Function to build URL with all current parameters
function buildUrl($newParams = []) {
    // global $search, $facilityFilter, $levelFilter, $sortOrder, $perPage, $page;
    global $search, $facilityFilter, $levelFilter, $programFilter, $sortOrder, $perPage, $page;
    
    $params = [
        'search' => $search,
        'facility' => $facilityFilter,
        'level' => $levelFilter,
        'program' => $programFilter,
        'sort' => $sortOrder,
        'per_page' => $perPage,
        'page' => $page
    ];
    
    // Override with new parameters
    $params = array_merge($params, $newParams);
    
    // Remove empty values
    $params = array_filter($params, function($value) {
        return $value !== '' && $value !== -1;
    });
    
    return '?' . http_build_query($params);
}

// Functions to convert facility and priority codes to human-readable text
function facilityToText($facility) {
    $facilities = [
        0 => 'kern', 1 => 'user', 2 => 'mail', 3 => 'daemon',
        4 => 'auth', 5 => 'syslog', 6 => 'lpr', 7 => 'news',
        8 => 'uucp', 9 => 'cron', 10 => 'authpriv', 11 => 'ftp',
        12 => 'ntp', 13 => 'security', 14 => 'console', 15 => 'solaris-cron',
        16 => 'local0', 17 => 'local1', 18 => 'local2', 19 => 'local3',
        20 => 'local4', 21 => 'local5', 22 => 'local6', 23 => 'local7'
    ];
    return isset($facilities[$facility]) ? $facilities[$facility] : "unknown($facility)";
}

function priorityToText($priority) {
    $priorities = [
        0 => 'emerg', 1 => 'alert', 2 => 'crit', 3 => 'err',
        4 => 'warning', 5 => 'notice', 6 => 'info', 7 => 'debug'
    ];
    return isset($priorities[$priority]) ? $priorities[$priority] : "unknown($priority)";
}

// Function to handle data cleanup
function handleDataCleanup($action, $mysqli) {
    // Validate cleanup action
    $allowedActions = ['1week', '2weeks', '1month', '3months', '6months', 'all'];
    if (!in_array($action, $allowedActions)) {
        error_log('Invalid cleanup action attempted: ' . $action);
        return "Invalid cleanup action selected.";
    }

    $deletedCount = 0;
    
    switch ($action) {
        case '1week':
            $cutoffDate = date('Y-m-d H:i:s', strtotime('-1 week'));
            $query = "DELETE FROM SystemEvents WHERE ReceivedAt < ?";
            break;
        case '2weeks':
            $cutoffDate = date('Y-m-d H:i:s', strtotime('-2 weeks'));
            $query = "DELETE FROM SystemEvents WHERE ReceivedAt < ?";
            break;
        case '1month':
            $cutoffDate = date('Y-m-d H:i:s', strtotime('-1 month'));
            $query = "DELETE FROM SystemEvents WHERE ReceivedAt < ?";
            break;
        case '3months':
            $cutoffDate = date('Y-m-d H:i:s', strtotime('-3 months'));
            $query = "DELETE FROM SystemEvents WHERE ReceivedAt < ?";
            break;
        case '6months':
            $cutoffDate = date('Y-m-d H:i:s', strtotime('-6 months'));
            $query = "DELETE FROM SystemEvents WHERE ReceivedAt < ?";
            break;
        case 'all':
            $query = "DELETE FROM SystemEvents";
            $cutoffDate = null;
            break;
        default:
            return "Invalid cleanup action selected.";
    }
    
    try {
        if ($cutoffDate !== null) {
            $stmt = $mysqli->prepare($query);
            $stmt->bind_param('s', $cutoffDate);
        } else {
            $stmt = $mysqli->prepare($query);
        }
        
        if ($stmt->execute()) {
            $deletedCount = $mysqli->affected_rows;
            $stmt->close();
            
            // Optimize table after large deletions
            if ($deletedCount > 1000) {
                $mysqli->query("OPTIMIZE TABLE SystemEvents");
            }
            
            if ($action === 'all') {
                return "All log entries have been deleted. Total deleted: $deletedCount entries.";
            } else {
                $timeframe = str_replace(['weeks', 'months'], [' weeks', ' months'], $action);
                $timeframe = str_replace('week', ' week', $timeframe);
                $timeframe = str_replace('month', ' month', $timeframe);
                return "Deleted $deletedCount entries older than $timeframe.";
            }
        } else {
            error_log('Database deletion failed: ' . $mysqli->error);
            return "Failed to delete entries. Please contact the administrator.";
        }
    } catch (Exception $e) {
        error_log('Cleanup error: ' . $e->getMessage());
        return "Error during cleanup. Please contact the administrator.";
    }
}

// Function to get database statistics
function getDatabaseStats($mysqli) {
    $stats = [
        'total' => 0,
        'oldest' => 'No entries',
        'newest' => 'No entries',
        'size_mb' => '0'
    ];
    
    try {
        // Total entries
        $result = $mysqli->query("SELECT COUNT(*) as total FROM SystemEvents");
        if ($result) {
            $row = $result->fetch_assoc();
            $stats['total'] = $row['total'] ?? 0;
            $result->free();
        }
        
        // Only get date ranges if we have entries
        if ($stats['total'] > 0) {
            // Oldest entry
            $result = $mysqli->query("SELECT MIN(DeviceReportedTime) as oldest FROM SystemEvents");
            if ($result) {
                $row = $result->fetch_assoc();
                $stats['oldest'] = $row['oldest'] ?? 'Unknown';
                $result->free();
            }
            
            // Newest entry
            $result = $mysqli->query("SELECT MAX(DeviceReportedTime) as newest FROM SystemEvents");
            if ($result) {
                $row = $result->fetch_assoc();
                $stats['newest'] = $row['newest'] ?? 'Unknown';
                $result->free();
            }
        }
        
        // Database size estimation
        $dbName = $mysqli->real_escape_string($mysqli->get_server_info());
        $result = $mysqli->query("SELECT 
            ROUND(((data_length + index_length) / 1024 / 1024), 2) AS 'size_mb'
            FROM information_schema.TABLES 
            WHERE table_schema = DATABASE() AND table_name = 'SystemEvents'");
        
        if ($result) {
            $row = $result->fetch_assoc();
            $stats['size_mb'] = $row['size_mb'] ?? '0';
            $result->free();
        }
        
    } catch (Exception $e) {
        error_log("Error getting database stats: " . $e->getMessage());
        // Return default stats on error
    }
    
    return $stats;
}

// Function to handle file upload and parsing
function handleFileUpload($file, $logModel, $config = null) {
    // Use defaults if config not provided
    if ($config === null) {
        $config = [
            'upload' => [
                'max_size' => 10 * 1024 * 1024,
                'allowed_extensions' => ['txt', 'log'],
                'rate_limit_seconds' => 60
            ]
        ];
    }
    
    // Rate limiting
    $rateLimitSeconds = $config['upload']['rate_limit_seconds'] ?? 60;
    $uploadKey = 'last_upload_' . hash('sha256', $_SERVER['REMOTE_ADDR'] . ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    
    if (isset($_SESSION[$uploadKey]) && time() - $_SESSION[$uploadKey] < $rateLimitSeconds) {
        $remainingTime = $rateLimitSeconds - (time() - $_SESSION[$uploadKey]);
        return "Please wait $remainingTime more seconds before uploading another file.";
    }
    $_SESSION[$uploadKey] = time();
    
    // Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errorMessages = [
            UPLOAD_ERR_INI_SIZE => 'File exceeds PHP upload_max_filesize setting.',
            UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE directive.',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
            UPLOAD_ERR_EXTENSION => 'Upload stopped by extension.'
        ];
        
        $errorMsg = $errorMessages[$file['error']] ?? "Upload failed with error code: " . $file['error'];
        error_log("File upload error: $errorMsg for file: " . ($file['name'] ?? 'unknown'));
        return $errorMsg;
    }
    
    // Validate file size
    if ($file['size'] > $config['upload']['max_size']) {
        $maxSizeMB = round($config['upload']['max_size'] / 1024 / 1024, 1);
        return "File too large. Maximum size is {$maxSizeMB}MB.";
    }
    
    if ($file['size'] == 0) {
        return "Empty file uploaded.";
    }
    
    // Validate file extension
    $allowedExtensions = $config['upload']['allowed_extensions'];
    $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($fileExtension, $allowedExtensions)) {
        $allowedList = implode(', ', array_map(function($ext) { return ".$ext"; }, $allowedExtensions));
        return "Invalid file extension. Only $allowedList files are allowed.";
    }
    
    // Read and validate file content
    $content = file_get_contents($file['tmp_name']);
    if ($content === false) {
        error_log("Failed to read uploaded file: " . $file['name']);
        return "Failed to read file content.";
    }
    
    // Validate encoding
    if (!mb_check_encoding($content, 'UTF-8') && !mb_check_encoding($content, 'ASCII')) {
        return "Invalid file content. Only text files with UTF-8 or ASCII encoding are allowed.";
    }
    
    // Check for binary content
    if (substr_count($content, "\0") > 0) {
        return "Binary files are not allowed.";
    }
    
    // Process file in chunks to avoid memory issues
    $lines = explode("\n", $content);
    $totalLines = count($lines);
    $insertedCount = 0;
    $skippedCount = 0;
    $batchSize = 100; // Process in batches
    
    // Start transaction for better performance and consistency
    $logModel->autocommit(false);
    
    try {
        // Parse lines and prepare entries array
        $entries = [];
        $batchCount = 0;
        
        foreach ($lines as $lineNum => $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            // Skip very long lines that might cause issues
            if (strlen($line) > 2000) {
                $skippedCount++;
                continue;
            }
            
            $parsed = parseSyslogLine($line);
            if ($parsed) {
                $receivedAt = date('Y-m-d H:i:s'); // Current time when log is received by the system
                $deviceReportedTime = $parsed['timestamp']; // Original timestamp from the log entry
                
                if (defined('DEBUG_MODE') && DEBUG_MODE) {
                    debug_log([
                        'line_num' => $lineNum + 1,
                        'raw_line' => $line,
                        'received_at' => $receivedAt,
                        'device_reported_time' => $deviceReportedTime,
                        'time_difference' => strtotime($receivedAt) - strtotime($deviceReportedTime)
                    ], 'processFileContent timestamp comparison');
                }
                
                $entries[] = [
                    'ReceivedAt' => $receivedAt,
                    'DeviceReportedTime' => $deviceReportedTime,
                    'Facility' => $parsed['facility'],
                    'Priority' => $parsed['priority'],
                    'FromHost' => $parsed['hostname'],
                    'SysLogTag' => $parsed['tag'],
                    'Message' => $parsed['message'],
                    'RawMessage' => $line
                ];
                
                $batchCount++;
                
                // Process in batches to avoid memory issues
                if ($batchCount >= $batchSize) {
                    $result = $logModel->insertLogEntries($entries);
                    $insertedCount += $result['success'];
                    $skippedCount += $result['errors'];
                    
                    // Commit batch and start new transaction
                    $logModel->commit();
                    $logModel->autocommit(false);
                    
                    // Reset for next batch
                    $entries = [];
                    $batchCount = 0;
                }
            } else {
                $skippedCount++;
            }
        }
        
        // Process final batch if any entries remain
        if (!empty($entries)) {
            $result = $logModel->insertLogEntries($entries);
            $insertedCount += $result['success'];
            $skippedCount += $result['errors'];
        }
        
        // Commit final transaction
        $logModel->commit();
        $logModel->autocommit(true);
        
        return "Upload completed successfully. Inserted: $insertedCount entries, Skipped: $skippedCount entries from $totalLines total lines.";
        
    } catch (Exception $e) {
        // Rollback on error
        $logModel->rollback();
        $logModel->autocommit(true);
        
        error_log("File upload processing error: " . $e->getMessage());
        return "Error processing file: " . $e->getMessage();
    }
}

// Function to parse a syslog line
function parseSyslogLine($line) {
    // Debug log for troubleshooting
    if (defined('DEBUG_MODE') && DEBUG_MODE) {
        debug_log(['parsing_line' => $line], 'parseSyslogLine input');
    }
    
    // Check if facility.severity format should be used
    $useFacilitySeverityFormat = isset($_POST['use_facility_severity_format']) && $_POST['use_facility_severity_format'] === '1';
    
    if ($useFacilitySeverityFormat) {
        $parsed = parseFacilitySeverityFormat($line);
        if ($parsed) {
            if (defined('DEBUG_MODE') && DEBUG_MODE) {
                debug_log(['parsed_result' => $parsed], 'parseSyslogLine using facility.severity format');
            }
            return $parsed;
        }
    }
    
    $line = trim($line);
    if (empty($line)) return false;
    
    // Try RFC3164 format: <priority>timestamp hostname tag: message
    if (preg_match('/^<(\d+)>(\w{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})\s+(\S+)\s+([^:]+):\s*(.*)$/', $line, $matches)) {
        $priority_facility = (int)$matches[1];
        $facility = $priority_facility >> 3;
        $priority = $priority_facility & 7;
        
        // Use enhanced timestamp parsing
        $timestamp = $matches[2];
        $parsedTime = parseTimestampWithYear($timestamp);
        $formattedTimestamp = date('Y-m-d H:i:s', $parsedTime);
        
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log([
                'format' => 'RFC3164',
                'original_timestamp' => $timestamp,
                'parsed_timestamp' => $formattedTimestamp
            ], 'parseSyslogLine timestamp parsing');
        }
        
        return [
            'facility' => max(0, min(23, $facility)), // Clamp to valid range
            'priority' => max(0, min(7, $priority)),   // Clamp to valid range
            'timestamp' => $formattedTimestamp,
            'hostname' => substr($matches[3], 0, 255), // Limit length
            'tag' => substr($matches[4], 0, 100),      // Limit length
            'message' => substr($matches[5], 0, 1000)  // Limit length
        ];
    }
    
    // Try RFC5424 format: <priority>version timestamp hostname appname procid msgid structured-data msg
    if (preg_match('/^<(\d+)>1\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(.*)$/', $line, $matches)) {
        $priority_facility = (int)$matches[1];
        $facility = $priority_facility >> 3;
        $priority = $priority_facility & 7;
        
        $timestamp = $matches[2];
        $parsedTime = strtotime($timestamp);
        $formattedTimestamp = $parsedTime ? date('Y-m-d H:i:s', $parsedTime) : date('Y-m-d H:i:s');
        
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log([
                'format' => 'RFC5424',
                'original_timestamp' => $timestamp,
                'parsed_timestamp' => $formattedTimestamp,
                'parsed_time_unix' => $parsedTime
            ], 'parseSyslogLine RFC5424 format timestamp parsing');
        }
        
        return [
            'facility' => max(0, min(23, $facility)),
            'priority' => max(0, min(7, $priority)),
            'timestamp' => $formattedTimestamp,
            // Our export puts the original "Received At" in the MSGID field
            'received' => preg_match('/^\d{4}-\d\d-\d\dT/', $matches[6]) && strtotime($matches[6])
                ? date('Y-m-d H:i:s', strtotime($matches[6])) : null,
            'hostname' => substr($matches[3], 0, 255),
            'tag' => substr($matches[4], 0, 100),
            'message' => substr($matches[8], 0, 1000)
        ];
    }
    
    // Try ISO timestamp format: YYYY-MM-DD HH:MM:SS hostname message
    if (preg_match('/^(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\s+(\S+)\s+(.*)$/', $line, $matches)) {
        $timestamp = $matches[1];
        $parsedTime = strtotime($timestamp);
        $formattedTimestamp = $parsedTime ? date('Y-m-d H:i:s', $parsedTime) : date('Y-m-d H:i:s');
        
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log([
                'format' => 'ISO',
                'original_timestamp' => $timestamp,
                'parsed_timestamp' => $formattedTimestamp,
                'parsed_time_unix' => $parsedTime
            ], 'parseSyslogLine ISO format timestamp parsing');
        }
        
        return [
            'facility' => 1, // default to user
            'priority' => 6, // default to info
            'timestamp' => $formattedTimestamp,
            'hostname' => substr($matches[2], 0, 255),
            'tag' => 'imported',
            'message' => substr($matches[3], 0, 1000)
        ];
    }
    
    // Try simple format: timestamp hostname message (without year)
    if (preg_match('/^(\w{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})\s+(\S+)\s+(.*)$/', $line, $matches)) {
        // Use enhanced timestamp parsing
        $timestamp = $matches[1];
        $parsedTime = parseTimestampWithYear($timestamp);
        $formattedTimestamp = date('Y-m-d H:i:s', $parsedTime);
        
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log([
                'format' => 'Simple',
                'original_timestamp' => $timestamp,
                'parsed_timestamp' => $formattedTimestamp
            ], 'parseSyslogLine simple format timestamp parsing');
        }
        
        return [
            'facility' => 1,
            'priority' => 6,
            'timestamp' => $formattedTimestamp,
            'hostname' => substr($matches[2], 0, 255),
            'tag' => 'imported',
            'message' => substr($matches[3], 0, 1000)
        ];
    }
    
    // Last resort: treat entire line as message
    if (strlen($line) > 0) {
        $currentTimestamp = date('Y-m-d H:i:s');
        
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log([
                'format' => 'Fallback',
                'original_line' => $line,
                'using_current_time' => $currentTimestamp
            ], 'parseSyslogLine fallback format');
        }
        
        return [
            'facility' => 1,
            'priority' => 6,
            'timestamp' => $currentTimestamp,
            'hostname' => 'unknown',
            'tag' => 'imported',
            'message' => substr($line, 0, 1000)
        ];
    }
    
    return false;
}

// Function to parse facility.severity format logs
function parseFacilitySeverityFormat($line) {
    $line = trim($line);
    if (empty($line)) return false;
    
    // Debug log for troubleshooting
    if (defined('DEBUG_MODE') && DEBUG_MODE) {
        debug_log(['parsing_line' => $line], 'parseFacilitySeverityFormat input');
    }
    
    // Pattern: "May 30 18:34:25 facility.severity program: message"
    if (preg_match('/^(\w{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})\s+([^.]+)\.([^\s]+)\s+([^:]+):\s*(.*)$/', $line, $matches)) {
        $timestamp = $matches[1];
        $facilityName = strtolower(trim($matches[2]));
        $severityName = strtolower(trim($matches[3]));
        $programName = trim($matches[4]);
        $message = trim($matches[5]);
        
        // Convert facility name to numeric value
        $facilityMap = [
            'kern' => 0, 'user' => 1, 'mail' => 2, 'daemon' => 3,
            'auth' => 4, 'syslog' => 5, 'lpr' => 6, 'news' => 7,
            'uucp' => 8, 'cron' => 9, 'authpriv' => 10, 'ftp' => 11,
            'ntp' => 12, 'security' => 13, 'console' => 14, 'solaris-cron' => 15,
            'local0' => 16, 'local1' => 17, 'local2' => 18, 'local3' => 19,
            'local4' => 20, 'local5' => 21, 'local6' => 22, 'local7' => 23
        ];
        
        // Convert severity name to numeric value
        $severityMap = [
            'emerg' => 0, 'alert' => 1, 'crit' => 2, 'err' => 3,
            'warning' => 4, 'notice' => 5, 'info' => 6, 'debug' => 7,
            'error' => 3, 'warn' => 4  // Common aliases
        ];
        
        $facility = isset($facilityMap[$facilityName]) ? $facilityMap[$facilityName] : 1; // default to user
        $severity = isset($severityMap[$severityName]) ? $severityMap[$severityName] : 6; // default to info
        
        // Enhanced timestamp parsing logic
        $parsedTime = parseTimestampWithYear($timestamp);
        $formattedTimestamp = date('Y-m-d H:i:s', $parsedTime);
        
        // Debug log for troubleshooting
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log([
                'original_timestamp' => $timestamp,
                'parsed_timestamp' => $formattedTimestamp,
                'facility' => $facilityName . ' (' . $facility . ')',
                'severity' => $severityName . ' (' . $severity . ')'
            ], 'parseFacilitySeverityFormat result');
        }
        
        return [
            'facility' => $facility,
            'priority' => $severity,
            'timestamp' => $formattedTimestamp,
            'hostname' => 'imported', // Use 'imported' as default hostname
            'tag' => substr($programName, 0, 100),
            'message' => substr($message, 0, 1000)
        ];
    }
    
    // Fallback pattern without program name: "May 30 18:34:25 facility.severity message"
    if (preg_match('/^(\w{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})\s+([^.]+)\.([^\s]+)\s+(.*)$/', $line, $matches)) {
        $timestamp = $matches[1];
        $facilityName = strtolower(trim($matches[2]));
        $severityName = strtolower(trim($matches[3]));
        $message = trim($matches[4]);
        
        // Use same mapping as above
        $facilityMap = [
            'kern' => 0, 'user' => 1, 'mail' => 2, 'daemon' => 3,
            'auth' => 4, 'syslog' => 5, 'lpr' => 6, 'news' => 7,
            'uucp' => 8, 'cron' => 9, 'authpriv' => 10, 'ftp' => 11,
            'ntp' => 12, 'security' => 13, 'console' => 14, 'solaris-cron' => 15,
            'local0' => 16, 'local1' => 17, 'local2' => 18, 'local3' => 19,
            'local4' => 20, 'local5' => 21, 'local6' => 22, 'local7' => 23
        ];
        
        $severityMap = [
            'emerg' => 0, 'alert' => 1, 'crit' => 2, 'err' => 3,
            'warning' => 4, 'notice' => 5, 'info' => 6, 'debug' => 7,
            'error' => 3, 'warn' => 4
        ];
        
        $facility = isset($facilityMap[$facilityName]) ? $facilityMap[$facilityName] : 1;
        $severity = isset($severityMap[$severityName]) ? $severityMap[$severityName] : 6;
        
        // Enhanced timestamp parsing logic
        $parsedTime = parseTimestampWithYear($timestamp);
        $formattedTimestamp = date('Y-m-d H:i:s', $parsedTime);
        
        // Debug log for troubleshooting
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log([
                'original_timestamp' => $timestamp,
                'parsed_timestamp' => $formattedTimestamp,
                'facility' => $facilityName . ' (' . $facility . ')',
                'severity' => $severityName . ' (' . $severity . ')'
            ], 'parseFacilitySeverityFormat fallback result');
        }
        
        return [
            'facility' => $facility,
            'priority' => $severity,
            'timestamp' => $formattedTimestamp,
            'hostname' => 'imported',
            'tag' => 'imported',
            'message' => substr($message, 0, 1000)
        ];
    }
    
    // Try to match other common formats
    // Pattern: "YYYY-MM-DD HH:MM:SS facility.severity program: message"
    if (preg_match('/^(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\s+([^.]+)\.([^\s]+)\s+([^:]+):\s*(.*)$/', $line, $matches)) {
        $timestamp = $matches[1];
        $facilityName = strtolower(trim($matches[2]));
        $severityName = strtolower(trim($matches[3]));
        $programName = trim($matches[4]);
        $message = trim($matches[5]);
        
        // Use same facility/severity mappings
        $facilityMap = [
            'kern' => 0, 'user' => 1, 'mail' => 2, 'daemon' => 3,
            'auth' => 4, 'syslog' => 5, 'lpr' => 6, 'news' => 7,
            'uucp' => 8, 'cron' => 9, 'authpriv' => 10, 'ftp' => 11,
            'ntp' => 12, 'security' => 13, 'console' => 14, 'solaris-cron' => 15,
            'local0' => 16, 'local1' => 17, 'local2' => 18, 'local3' => 19,
            'local4' => 20, 'local5' => 21, 'local6' => 22, 'local7' => 23
        ];
        
        $severityMap = [
            'emerg' => 0, 'alert' => 1, 'crit' => 2, 'err' => 3,
            'warning' => 4, 'notice' => 5, 'info' => 6, 'debug' => 7,
            'error' => 3, 'warn' => 4
        ];
        
        $facility = isset($facilityMap[$facilityName]) ? $facilityMap[$facilityName] : 1;
        $severity = isset($severityMap[$severityName]) ? $severityMap[$severityName] : 6;
        
        // Parse ISO format timestamp
        $parsedTime = strtotime($timestamp);
        $formattedTimestamp = $parsedTime ? date('Y-m-d H:i:s', $parsedTime) : date('Y-m-d H:i:s');
        
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log([
                'original_timestamp' => $timestamp,
                'parsed_timestamp' => $formattedTimestamp,
                'facility' => $facilityName . ' (' . $facility . ')',
                'severity' => $severityName . ' (' . $severity . ')'
            ], 'parseFacilitySeverityFormat ISO format result');
        }
        
        return [
            'facility' => $facility,
            'priority' => $severity,
            'timestamp' => $formattedTimestamp,
            'hostname' => 'imported',
            'tag' => substr($programName, 0, 100),
            'message' => substr($message, 0, 1000)
        ];
    }
    
    return false;
}

/**
 * Enhanced helper function to parse timestamp and determine the correct year
 * This function handles various syslog timestamp formats properly
 */
function parseTimestampWithYear($timestamp) {
    $currentTime = time();
    $currentYear = date('Y');
    
    // First, check if the timestamp already includes a year (YYYY-MM-DD format or similar)
    if (preg_match('/^\d{4}[-\/]\d{1,2}[-\/]\d{1,2}/', $timestamp)) {
        $parsedTime = strtotime($timestamp);
        if ($parsedTime !== false) {
            return $parsedTime;
        }
    }
    
    // Check for RFC3164 format: "MMM DD HH:MM:SS"
    if (preg_match('/^(\w{3})\s+(\d{1,2})\s+(\d{2}):(\d{2}):(\d{2})$/', $timestamp, $matches)) {
        $month = $matches[1];
        $day = intval($matches[2]);
        $hour = intval($matches[3]);
        $minute = intval($matches[4]);
        $second = intval($matches[5]);
        
        // Convert month name to number
        $monthMap = [
            'Jan' => 1, 'Feb' => 2, 'Mar' => 3, 'Apr' => 4,
            'May' => 5, 'Jun' => 6, 'Jul' => 7, 'Aug' => 8,
            'Sep' => 9, 'Oct' => 10, 'Nov' => 11, 'Dec' => 12
        ];
        
        $monthNum = isset($monthMap[$month]) ? $monthMap[$month] : 1;
        
        // Try current year first
        $currentYearTime = mktime($hour, $minute, $second, $monthNum, $day, $currentYear);
        
        // Try previous year
        $previousYearTime = mktime($hour, $minute, $second, $monthNum, $day, $currentYear - 1);
        
        // Validate the created timestamps
        if ($currentYearTime === false) {
            if ($previousYearTime !== false) {
                return $previousYearTime;
            } else {
                error_log("Failed to create valid timestamp for: $timestamp");
                return $currentTime;
            }
        }
        
        if ($previousYearTime === false) {
            return $currentYearTime;
        }
        
        // Both timestamps are valid, choose the most appropriate one
        $currentYearDiff = abs($currentYearTime - $currentTime);
        $previousYearDiff = abs($previousYearTime - $currentTime);
        
        // If current year timestamp is more than 6 months in the future, prefer previous year
        if ($currentYearTime > $currentTime + (6 * 30 * 24 * 60 * 60)) {
            return $previousYearTime;
        }
        
        // If previous year timestamp is more than 18 months in the past, prefer current year
        if ($previousYearTime < $currentTime - (18 * 30 * 24 * 60 * 60)) {
            return $currentYearTime;
        }
        
        // Choose the timestamp that is closest to current time
        return ($currentYearDiff <= $previousYearDiff) ? $currentYearTime : $previousYearTime;
    }
    
    // Try other common formats as a fallback
    $parsedTime = strtotime($timestamp);
    if ($parsedTime !== false) {
        return $parsedTime;
    }
    
    // If all parsing attempts fail, return current time
    error_log("Failed to parse timestamp format: $timestamp");
    return $currentTime;
}

/**
 * Debug function that can be called from anywhere in the application
 * 
 * @param mixed $data The data to debug
 * @param string $title Optional title for the debug output
 * @return void
 */
if (!function_exists('debug_log')) {
    function debug_log($data, $title = null) {
        static $debugLog = [];
        // A large import logs every line: stop at 200 so the request cannot run out of memory
        if (count($debugLog) >= 200) {
            return $debugLog;
        }
        
        $debugEntry = [
            'time' => date('Y-m-d H:i:s'),
            'title' => $title,
            'data' => $data
        ];
        
        // Store in static array for later display
        $debugLog[] = $debugEntry;
        
        // Use the new Logger if available
        if (class_exists('Logger')) {
            log_debug($title, ['data' => $data]);
        } else {
            // Log to error_log
            $logMessage = "[DEBUG] ";
            if ($title) {
                $logMessage .= "$title: ";
            }
            $logMessage .= print_r($data, true);
            error_log($logMessage);
            
            // Output to browser if in debug mode
            if (defined('DEBUG_MODE') && DEBUG_MODE) {
                echo "<div class='debug-item' style='background:#f0f0f0;border:1px solid #ccc;padding:10px;margin:5px;'>";
                echo "<strong>DEBUG" . ($title ? ": $title" : "") . "</strong>";
                echo "<pre style='margin:5px 0 0 0;'>" . htmlspecialchars(print_r($data, true)) . "</pre>";
                echo "</div>";
            }
        }
        
        return $debugLog;
    }
}

/**
 * Get all debug logs collected during this request
 * 
 * @return array Array of debug log entries
 */
if (!function_exists('get_debug_logs')) {
    function get_debug_logs() {
        global $debugLog;
        return $debugLog ?? [];
    }
}
?>