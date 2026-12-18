<?php
/**
 * Log Model - Handles all log-related database operations
 * 
 * This class provides methods for interacting with the SystemEvents table
 * in the database, including retrieving, filtering, inserting, and deleting log entries.
 * Updated to match the improved MySQL schema with all new columns.
 */
class LogModel {
    // Two entries are duplicates when they are the same event: same device time, host, program,
    // facility, severity and message. "Received At" is ignored because an import changes it.
    private const DUPLICATE_KEY = "DeviceReportedTime, FromHost, ProgramName, Facility, Priority, "
        . "LEFT(TRIM(REPLACE(REPLACE(Message, '\\r', ' '), '\\n', ' ')), 1000)";
    
    /**
     * @var mysqli Database connection instance
     */
    private $db;
    
    /**
     * Constructor - initializes the LogModel with a database connection
     * 
     * @param Database $database Database connection object
     */
    public function __construct($database) {
        // Match your existing constructor - get connection from database object
        $this->db = $database->getConnection();
    }

    /**
     * Set autocommit mode for database transactions
     * 
     * @param bool $mode True to enable autocommit, false to disable
     * @return bool True on success, false on failure
     */
    public function autocommit($mode) {
        return $this->db->autocommit($mode);
    }

    /**
     * Commit the current transaction
     * 
     * @return bool True on success, false on failure
     */
    public function commit() {
        return $this->db->commit();
    }

    /**
     * Rollback the current transaction
     * 
     * @return bool True on success, false on failure
     */
    public function rollback() {
        return $this->db->rollback();
    }
    

    /**
     * Get database statistics - enhanced to use new schema columns
     * 
     * Retrieves statistics about the log database including total entries,
     * oldest and newest entries, database size, duplicate count, and unique hosts/programs.
     * 
     * @return array Associative array of database statistics
     */
    public function getDatabaseStats() {
        $stats = [
            'total' => 0,
            'oldest' => 'No entries',
            'newest' => 'No entries',
            'size_mb' => '0',
            'duplicates' => 0,
            'unique_hosts' => 0,
            'unique_programs' => 0
        ];
        
        try {
            // Total entries
            $result = $this->db->query("SELECT COUNT(*) as total FROM SystemEvents");
            if ($result) {
                $row = $result->fetch_assoc();
                $stats['total'] = $row['total'] ?? 0;
                $result->free();
            }
            
            // Only get additional stats if we have entries
            if ($stats['total'] > 0) {
                // Oldest entry
                $result = $this->db->query("SELECT MIN(DeviceReportedTime) as oldest FROM SystemEvents");
                if ($result) {
                    $row = $result->fetch_assoc();
                    $stats['oldest'] = $row['oldest'] ?? 'No entries';
                    $result->free();
                }
                
                // Newest entry
                $result = $this->db->query("SELECT MAX(DeviceReportedTime) as newest FROM SystemEvents");
                if ($result) {
                    $row = $result->fetch_assoc();
                    $stats['newest'] = $row['newest'] ?? 'No entries';
                    $result->free();
                }
                
                // Duplicate messages count
                $result = $this->db->query("SELECT SUM(DuplicateCount - 1) as duplicates FROM SystemEvents WHERE DuplicateCount > 1");
                if ($result) {
                    $row = $result->fetch_assoc();
                    $stats['duplicates'] = $row['duplicates'] ?? 0;
                    $result->free();
                }
                
                // Unique hosts
                $result = $this->db->query("SELECT COUNT(DISTINCT FromHost) as unique_hosts FROM SystemEvents WHERE FromHost IS NOT NULL");
                if ($result) {
                    $row = $result->fetch_assoc();
                    $stats['unique_hosts'] = $row['unique_hosts'] ?? 0;
                    $result->free();
                }
                
                // Unique programs
                $result = $this->db->query("SELECT COUNT(DISTINCT ProgramName) as unique_programs FROM SystemEvents WHERE ProgramName IS NOT NULL AND ProgramName != ''");
                if ($result) {
                    $row = $result->fetch_assoc();
                    $stats['unique_programs'] = $row['unique_programs'] ?? 0;
                    $result->free();
                }
            }
            
            // Database size
            $result = $this->db->query("SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size_mb FROM information_schema.tables WHERE table_schema = DATABASE()");
            if ($result) {
                $row = $result->fetch_assoc();
                $stats['size_mb'] = $row['size_mb'] ?? '0';
                $result->free();
            }
            
        } catch (Exception $e) {
            error_log("Database stats error: " . $e->getMessage());
        }
        
        return $stats;
    }
    
    /**
     * Handle data cleanup operations - enhanced with new options
     * 
     * Deletes log entries based on the specified cleanup action (time period).
     * 
     * @param string $action The cleanup action to perform (older_7d, 1week, older_14d, etc.)
     * @return string Message indicating the result of the cleanup operation
     */
    public function handleDataCleanup($action) {
        $message = '';
        
        try {
            switch ($action) {
                case 'older_7d':
                case '1week':
                    $stmt = $this->db->prepare("DELETE FROM SystemEvents WHERE DeviceReportedTime < DATE_SUB(NOW(), INTERVAL 1 WEEK)");
                    if ($stmt && $stmt->execute()) {
                        $affected = $stmt->affected_rows;
                        $message = "✅ Deleted $affected records older than 1 week";
                    } else {
                        $message = "❌ Failed to delete records older than 1 week";
                    }
                    break;
                    
                case 'older_14d':
                case '2weeks':
                    $stmt = $this->db->prepare("DELETE FROM SystemEvents WHERE DeviceReportedTime < DATE_SUB(NOW(), INTERVAL 2 WEEK)");
                    if ($stmt && $stmt->execute()) {
                        $affected = $stmt->affected_rows;
                        $message = "✅ Deleted $affected records older than 2 weeks";
                    } else {
                        $message = "❌ Failed to delete records older than 2 weeks";
                    }
                    break;
                    
                case 'older_30d':
                case '1month':
                    $stmt = $this->db->prepare("DELETE FROM SystemEvents WHERE DeviceReportedTime < DATE_SUB(NOW(), INTERVAL 1 MONTH)");
                    if ($stmt && $stmt->execute()) {
                        $affected = $stmt->affected_rows;
                        $message = "✅ Deleted $affected records older than 1 month";
                    } else {
                        $message = "❌ Failed to delete records older than 1 month";
                    }
                    break;
                    
                case 'older_90d':
                case '3months':
                    $stmt = $this->db->prepare("DELETE FROM SystemEvents WHERE DeviceReportedTime < DATE_SUB(NOW(), INTERVAL 3 MONTH)");
                    if ($stmt && $stmt->execute()) {
                        $affected = $stmt->affected_rows;
                        $message = "✅ Deleted $affected records older than 3 months";
                    } else {
                        $message = "❌ Failed to delete records older than 3 months";
                    }
                    break;
                    
                case 'older_180d':
                case '6months':
                    $stmt = $this->db->prepare("DELETE FROM SystemEvents WHERE DeviceReportedTime < DATE_SUB(NOW(), INTERVAL 6 MONTH)");
                    if ($stmt && $stmt->execute()) {
                        $affected = $stmt->affected_rows;
                        $message = "✅ Deleted $affected records older than 6 months";
                    } else {
                        $message = "❌ Failed to delete records older than 6 months";
                    }
                    break;
                    
                case 'duplicates':
                    // Keep the first copy of each event
                    $stmt = $this->db->prepare("DELETE FROM SystemEvents WHERE ID IN (SELECT ID FROM (SELECT ID, "
                        . "ROW_NUMBER() OVER (PARTITION BY " . self::DUPLICATE_KEY . " ORDER BY ID) AS copy "
                        . "FROM SystemEvents) AS d WHERE copy > 1)");
                    if ($stmt && $stmt->execute()) {
                        $affected = $stmt->affected_rows;
                        $message = "✅ Deleted $affected duplicate records";
                    } else {
                        $message = "❌ Failed to delete duplicate records";
                    }
                    break;
                    
                    
                case 'severity_debug':
                case 'debug':
                    // Remove debug level messages (severity 7)
                    $stmt = $this->db->prepare("DELETE FROM SystemEvents WHERE Priority = 7");
                    if ($stmt && $stmt->execute()) {
                        $affected = $stmt->affected_rows;
                        $message = "✅ Deleted $affected debug-level records";
                    } else {
                        $message = "❌ Failed to delete debug records";
                    }
                    break;
                    
                case 'all':
                    if ($this->db->query("TRUNCATE TABLE SystemEvents")) {
                        $message = "✅ All syslog data has been deleted";
                    } else {
                        $message = "❌ Failed to clear all data";
                    }
                    break;
                    
                default:
                    $message = "❌ Unknown cleanup action: $action";
            }
            
            // Auto-optimize table after cleanup (except for 'all' which truncates)
            if ($action !== 'all' && strpos($message, '✅') === 0) {
                $this->db->query("OPTIMIZE TABLE SystemEvents");
            }
            
        } catch (Exception $e) {
            $message = "❌ Database error during cleanup: " . $e->getMessage();
            error_log("Cleanup error: " . $e->getMessage());
        }
        
        return $message;
    }
    
    /**
     * Number of entries that "Remove all duplicates" would delete
     */
    public function countDuplicates() {
        $result = $this->db->query("SELECT COALESCE(SUM(copies - 1), 0) FROM (SELECT COUNT(*) AS copies FROM SystemEvents GROUP BY "
            . self::DUPLICATE_KEY . ") AS d");
        return (int)$result->fetch_row()[0];
    }
    
    /**
     * WHERE clause and parameters for the given filters
     */
    private function buildWhere($filters) {
        $query = '';
        $params = [];
        
        // Apply filters
        if (!empty($filters['search'])) {
            $query .= " AND (Message LIKE ? OR FromHost LIKE ? OR SysLogTag LIKE ?)";
            $searchTerm = '%' . $filters['search'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        if (!empty($filters['facility']) && $filters['facility'] !== -1) {
            $query .= " AND Facility = ?";
            $params[] = $filters['facility'];
        }
        
        if (!empty($filters['level']) && $filters['level'] !== -1) {
            $query .= " AND Priority = ?";
            $params[] = $filters['level'];
        }
        
        if (!empty($filters['program']) && $filters['program'] !== -1) {
            $query .= " AND SysLogTag LIKE ?";
            $params[] = $filters['program'] . '%';
        }
        
        if (!empty($filters['host'])) {
            $query .= " AND FromHost LIKE ?";
            $params[] = '%' . $filters['host'] . '%';
        }
        
        if (!empty($filters['date_from'])) {
            $query .= " AND DeviceReportedTime >= ?";
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        
        if (!empty($filters['date_to'])) {
            $query .= " AND DeviceReportedTime <= ?";
            $params[] = $filters['date_to'] . ' 23:59:59';
        }
        
        if (!empty($filters['duplicates'])) {
            $query .= " AND ID IN (SELECT ID FROM (SELECT ID, COUNT(*) OVER (PARTITION BY "
                . self::DUPLICATE_KEY . ") AS copies FROM SystemEvents) AS d WHERE copies > 1)";
        }
        
        return [$query, $params];
    }
    
    /**
     * Pass every entry matching the filters to $callback, oldest first.
     * Rows are read one at a time so large exports stay within the memory limit.
     */
    public function exportLogs($filters, callable $callback) {
        [$where, $params] = $this->buildWhere($filters);
        $columns = ['ReceivedAt', 'DeviceReportedTime', 'Facility', 'Priority', 'FacilityName',
                    'SeverityName', 'FromHost', 'ProgramName', 'SysLogTag', 'Message'];
        $stmt = $this->db->prepare('SELECT ' . implode(', ', $columns) .
            ' FROM SystemEvents WHERE 1=1' . $where . ' ORDER BY DeviceReportedTime, ID');
        if ($params) {
            $stmt->bind_param(str_repeat('s', count($params)), ...$params);
        }
        $stmt->execute();
        $values = array_fill(0, count($columns), null);
        $stmt->bind_result(...$values);
        while ($stmt->fetch()) {
            $row = [];
            foreach ($columns as $i => $column) {
                $row[$column] = $values[$i];
            }
            $callback($row);
        }
        $stmt->close();
    }
    
    /**
     * Get filtered logs from the database
     * 
     * Retrieves log entries based on specified filters, with pagination and sorting.
     * FIXED: handle bind_param references properly
     * 
     * @param array $filters Associative array of filters (search, facility, level, program, host, date_from, date_to, sort_field)
     * @param int $page Current page number
     * @param int $perPage Number of records per page
     * @param string $sortOrder Sort direction ('asc' or 'desc')
     * @return array Associative array containing logs, total count, page info, and pagination details
     */
    public function getFilteredLogs($filters = [], $page = 1, $perPage = 50, $sortOrder = 'DESC') {
        // Debug the input parameters
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log([
                'filters' => $filters,
                'page' => $page,
                'perPage' => $perPage,
                'sortOrder' => $sortOrder
            ], 'LogModel::getFilteredLogs parameters');
        }
        
        // Build the query
        [$where, $params] = $this->buildWhere($filters);
        $query = "SELECT SQL_CALC_FOUND_ROWS * FROM SystemEvents WHERE 1=1" . $where;
        
        // Add sorting
        $sortField = !empty($filters['sort_field']) ? $filters['sort_field'] : 'DeviceReportedTime';
        $query .= " ORDER BY " . $sortField . " " . ($sortOrder === 'asc' ? 'ASC' : 'DESC');
        
        if (!empty($filters['duplicates'])) {
            $query .= ", FromHost, ProgramName, Message, ID";
        }
        
        // Add pagination
        $offset = ($page - 1) * $perPage;
        $query .= " LIMIT ?, ?";
        $params[] = $offset;
        $params[] = $perPage;
        
        // Debug the final query
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log([
                'query' => $query,
                'params' => $params
            ], 'LogModel::getFilteredLogs query');
        }
        
        // Get total count
        $countQuery = "SELECT COUNT(*) as total FROM SystemEvents WHERE 1=1" . $where;
        
        // Debug the count query
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log([
                'countQuery' => $countQuery,
                'params' => $params
            ], 'LogModel::getFilteredLogs count query');
        }
        
        $totalRows = 0;
        $countParams = array_slice($params, 0, count($params) - 2); // Remove LIMIT parameters
        
        try {
            if (!empty($countParams)) {
                $countStmt = $this->db->prepare($countQuery);
                
                if ($countStmt) {
                    // Prepare types string
                    $types = str_repeat('s', count($countParams)); // Default all to string
                    
                    // Bind parameters
                    $bindParams = array($types);
                    foreach ($countParams as $key => $value) {
                        $bindParams[] = &$countParams[$key]; // Pass by reference
                    }
                    
                    call_user_func_array(array($countStmt, 'bind_param'), $bindParams);
                    $countStmt->execute();
                    $result = $countStmt->get_result();
                    
                    if ($row = $result->fetch_assoc()) {
                        $totalRows = (int)$row['total'];
                    }
                    $countStmt->close();
                } else {
                    debug_log("Failed to prepare count statement: " . $this->db->error, 'LogModel::getFilteredLogs error');
                }
            } else {
                $result = $this->db->query($countQuery);
                if ($result && $row = $result->fetch_assoc()) {
                    $totalRows = (int)$row['total'];
                }
            }
        } catch (Exception $e) {
            debug_log("Exception in count query: " . $e->getMessage(), 'LogModel::getFilteredLogs error');
        }
        
        // Debug the total rows
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log(['totalRows' => $totalRows], 'LogModel::getFilteredLogs count result');
        }
        
        $logs = [];
        
        try {
            // Prepare statement
            $stmt = $this->db->prepare($query);
            
            if ($stmt) {
                // Prepare types string
                $types = str_repeat('s', count($params)); // Default all to string
                
                // Bind parameters
                $bindParams = array($types);
                foreach ($params as $key => $value) {
                    $bindParams[] = &$params[$key]; // Pass by reference
                }
                
                call_user_func_array(array($stmt, 'bind_param'), $bindParams);
                $stmt->execute();
                $result = $stmt->get_result();
                
                while ($row = $result->fetch_assoc()) {
                    $logs[] = $row;
                }
                $stmt->close();
            } else {
                debug_log("Failed to prepare main query statement: " . $this->db->error, 'LogModel::getFilteredLogs error');
            }
        } catch (Exception $e) {
            debug_log("Exception in main query: " . $e->getMessage(), 'LogModel::getFilteredLogs error');
        }
        
        // Debug the results
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log([
                'logsCount' => count($logs),
                'firstLog' => !empty($logs) ? $logs[0] : null
            ], 'LogModel::getFilteredLogs results');
        }
        
        return [
            'logs' => $logs,
            'total' => $totalRows,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => ceil($totalRows / $perPage)
        ];
    }
    
    /**
     * Insert multiple log entries into the database
     * 
     * FIXED VERSION: Updated to handle bind_param reference requirements properly
     * 
     * @param array $entries Array of log entry arrays, each containing log data fields
     * @return array Associative array with success and error counts
     * @throws Exception If statement preparation fails
     */
    public function insertLogEntries($entries) {
        if (empty($entries)) {
            return ['success' => 0, 'errors' => 0];
        }
        
        // The trigger will auto-populate most derived fields
        $stmt = $this->db->prepare("INSERT INTO SystemEvents 
                                (ReceivedAt, DeviceReportedTime, Facility, Priority, 
                                    FromHost, Message, SysLogTag, RawMessage) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        
        if (!$stmt) {
            throw new Exception("Failed to prepare insert statement: " . $this->db->error);
        }
        
        $success = 0;
        $errors = 0;
        
        foreach ($entries as $entry) {
            try {
                // Create variables to hold the values (required for bind_param references)
                $receivedAt = $entry['ReceivedAt'] ?? date('Y-m-d H:i:s');
                $deviceReportedTime = $entry['DeviceReportedTime'] ?? date('Y-m-d H:i:s');
                $facility = $entry['Facility'] ?? 0;
                $priority = $entry['Priority'] ?? 0;
                $fromHost = $entry['FromHost'] ?? 'localhost';
                $message = $entry['Message'] ?? '';
                $sysLogTag = $entry['SysLogTag'] ?? '';
                $rawMessage = $entry['RawMessage'] ?? $entry['Message'] ?? '';
                
                $stmt->bind_param("ssiissss", 
                    $receivedAt,
                    $deviceReportedTime,
                    $facility,
                    $priority,
                    $fromHost,
                    $message,
                    $sysLogTag,
                    $rawMessage
                );
                
                if ($stmt->execute()) {
                    $success++;
                } else {
                    $errors++;
                    error_log("Failed to insert log entry: " . $stmt->error);
                }
            } catch (Exception $e) {
                $errors++;
                log_error("Failed to insert log entries", [
                    'message' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                    'count' => count($entries)
                ]);
            }
        }
        
        $stmt->close();
        
        return ['success' => $success, 'errors' => $errors];
    }
    
    /**
     * Handle duplicate messages - merge or update existing entries
     * 
     * Updates an existing log entry with the same message hash by incrementing
     * the duplicate count and updating the timestamp if newer.
     * 
     * @param string $messageHash The hash of the message to check for duplicates
     * @param array $newEntry The new log entry data
     * @return bool True if a duplicate was found and updated, false otherwise
     */
    public function handleDuplicateMessage($messageHash, $newEntry) {
        $stmt = $this->db->prepare("
            UPDATE SystemEvents 
            SET DuplicateCount = DuplicateCount + 1,
                ReceivedAt = GREATEST(ReceivedAt, ?)
            WHERE MessageHash = ?
        ");
        
        if ($stmt) {
            $stmt->bind_param("ss", 
                $newEntry['ReceivedAt'] ?? date('Y-m-d H:i:s'),
                $messageHash
            );
            $result = $stmt->execute();
            $affected = $stmt->affected_rows;
            $stmt->close();
            return $affected > 0;
        }
        
        return false;
    }
    
    /**
     * Get distinct program names for dropdowns
     * 
     * Retrieves a list of unique program names from the logs with their occurrence count.
     * 
     * @return array Array of program names with their counts
     * @throws Exception If query execution fails
     */
    public function getDistinctPrograms() {
        $query = "SELECT DISTINCT ProgramName, COUNT(*) as count 
                  FROM SystemEvents 
                  WHERE ProgramName IS NOT NULL AND ProgramName != '' 
                  GROUP BY ProgramName 
                  ORDER BY count DESC, ProgramName";
        
        $result = $this->db->query($query);
        if ($result === false) {
            throw new Exception("Failed to execute programs query: " . $this->db->error);
        }
        
        $programs = [];
        while ($row = $result->fetch_assoc()) {
            $programs[] = $row;
        }
        $result->free();
        
        return $programs;
    }
    
    /**
     * Get distinct facilities from logs
     * 
     * Retrieves a list of unique facilities from the logs.
     * 
     * @return array Array of facility IDs and names
     */
    public function getFacilities() {
        $facilities = [];
        
        try {
            $query = "SELECT DISTINCT Facility, FacilityName FROM SystemEvents WHERE Facility IS NOT NULL ORDER BY FacilityName";
            $result = $this->db->query($query);
            
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $facilities[] = $row;
                }
                $result->free();
            }
        } catch (Exception $e) {
            error_log("Error getting facilities: " . $e->getMessage());
        }
        
        return $facilities;
    }
    
    /**
     * Get distinct hosts from logs
     * 
     * Retrieves a list of unique host names from the logs.
     * 
     * @return array Array of host names
     */
    public function getHosts() {
        $hosts = [];
        
        try {
            $query = "SELECT DISTINCT FromHost FROM SystemEvents WHERE FromHost IS NOT NULL AND FromHost != '' ORDER BY FromHost";
            $result = $this->db->query($query);
            
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $hosts[] = $row;
                }
                $result->free();
            }
        } catch (Exception $e) {
            error_log("Error getting hosts: " . $e->getMessage());
        }
        
        return $hosts;
    }

    /**
     * Insert a single log entry into the database
     * 
     * Parses a raw log line and inserts it into the database.
     * 
     * @param string $logLine The raw log line to parse and insert
     * @param bool $useFacilitySeverityParser Whether to use facility.severity format parser
     * @return bool True on success, false on failure
     */
    public function insertLogEntry($logLine, $useFacilitySeverityParser = false) {
        // Default values
        $receivedAt = date('Y-m-d H:i:s'); // Current time when log is received
        $deviceReportedTime = date('Y-m-d H:i:s'); // Will be overridden if timestamp is parsed
        $facility = 1; // Default facility (user-level messages)
        $priority = 6; // Default severity (info)
        $fromHost = 'localhost';
        $message = $logLine;
        $sysLogTag = '';
        $rawMessage = $logLine;

        if ($useFacilitySeverityParser) {
            // Attempt to parse with facility.severity format
            // Example: "May 30 18:34:25 hostname facility.severity program: message"
            $pattern = '/^(\w{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})\s+([^\s]+)\s+([^\s]+)\.([^\s]+)\s+([^:]+):\s*(.*)$/';
            if (preg_match($pattern, $logLine, $matches)) {
                $deviceReportedTime = date('Y-m-d H:i:s', strtotime($matches[1])); // Original timestamp from log
                $fromHost = $matches[2];
                $facility = $this->getFacilityCode($matches[3]);
                $priority = $this->getSeverityCode($matches[4]);
                $sysLogTag = $matches[5];
                $message = $matches[6];
            } else {
                // Fallback for logs without program name: "May 30 18:34:25 hostname facility.severity message"
                $fallbackPattern = '/^(\w{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})\s+([^\s]+)\s+([^\s]+)\.([^\s]+)\s*(.*)$/';
                if (preg_match($fallbackPattern, $logLine, $matches)) {
                    $deviceReportedTime = date('Y-m-d H:i:s', strtotime($matches[1])); // Original timestamp from log
                    $fromHost = $matches[2];
                    $facility = $this->getFacilityCode($matches[3]);
                    $priority = $this->getSeverityCode($matches[4]);
                    $message = $matches[5];
                }
            }
        }

        $stmt = $this->db->prepare("INSERT INTO SystemEvents 
            (ReceivedAt, DeviceReportedTime, Facility, Priority, FromHost, Message, SysLogTag, RawMessage) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

        if (!$stmt) {
            error_log("Failed to prepare insert statement: " . $this->db->error);
            return false;
        }

        $stmt->bind_param("ssiissss", 
            $receivedAt,
            $deviceReportedTime,
            $facility,
            $priority,
            $fromHost,
            $message,
            $sysLogTag,
            $rawMessage
        );

        return $stmt->execute();
    }

    /**
     * Helper function to convert facility name to code
     * 
     * @param string $facilityName The name of the syslog facility
     * @return int The numeric code for the facility
     */
    private function getFacilityCode($facilityName) {
        $facilities = [
            'kern' => 0, 'user' => 1, 'mail' => 2, 'daemon' => 3, 'auth' => 4, 
            'syslog' => 5, 'lpr' => 6, 'news' => 7, 'uucp' => 8, 'cron' => 9, 
            'authpriv' => 10, 'ftp' => 11, 'ntp' => 12, 'audit' => 13, 'alert' => 14, 
            'clock' => 15, 'local0' => 16, 'local1' => 17, 'local2' => 18, 'local3' => 19, 
            'local4' => 20, 'local5' => 21, 'local6' => 22, 'local7' => 23
        ];
        return $facilities[strtolower($facilityName)] ?? 1; // Default to 'user' facility
    }

    /**
     * Helper function to convert severity name to code
     * 
     * @param string $severityName The name of the syslog severity level
     * @return int The numeric code for the severity level
     */
    private function getSeverityCode($severityName) {
        $severities = [
            'emerg' => 0, 'alert' => 1, 'crit' => 2, 'err' => 3, 'warning' => 4, 
            'notice' => 5, 'info' => 6, 'debug' => 7
        ];
        return $severities[strtolower($severityName)] ?? 6; // Default to 'info' severity
    }
}