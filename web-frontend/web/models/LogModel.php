<?php
require_once __DIR__ . '/LogStorageException.php';

/**
 * Log Model - Handles all log-related database operations
 *
 * This class provides methods for interacting with the SystemEvents table
 * in the database, including retrieving, filtering, inserting, and deleting log entries.
 * Updated to match the improved MySQL schema with all new columns.
 */
class LogModel {
    /** What an export reads of each entry */
    const EXPORT_COLUMNS = ['ReceivedAt', 'DeviceReportedTime', 'Facility', 'Priority', 'FacilityName',
                            'SeverityName', 'FromHost', 'ProgramName', 'SysLogTag', 'Message'];
    const LOG_ERROR = 'LogModel::getFilteredLogs error';
    const NO_ENTRIES = 'No entries';
    const DATE_FORMAT = 'Y-m-d H:i:s';
    // Cleanup choices that delete by condition: the condition, then what the message calls the entries
    private const CLEANUPS = [
        'older_7d' => ['DeviceReportedTime < DATE_SUB(NOW(), INTERVAL 1 WEEK)', 'records older than 1 week'],
        'older_14d' => ['DeviceReportedTime < DATE_SUB(NOW(), INTERVAL 2 WEEK)', 'records older than 2 weeks'],
        'older_30d' => ['DeviceReportedTime < DATE_SUB(NOW(), INTERVAL 1 MONTH)', 'records older than 1 month'],
        'older_90d' => ['DeviceReportedTime < DATE_SUB(NOW(), INTERVAL 3 MONTH)', 'records older than 3 months'],
        'older_180d' => ['DeviceReportedTime < DATE_SUB(NOW(), INTERVAL 6 MONTH)', 'records older than 6 months'],
        'severity_debug' => ['Priority = 7', 'debug-level records', 'debug records'],
    ];
    private const CLEANUP_ALIASES = [
        '1week' => 'older_7d', '2weeks' => 'older_14d', '1month' => 'older_30d',
        '3months' => 'older_90d', '6months' => 'older_180d', 'debug' => 'severity_debug',
    ];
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
            'oldest' => self::NO_ENTRIES,
            'newest' => self::NO_ENTRIES,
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
                    $stats['oldest'] = $row['oldest'] ?? self::NO_ENTRIES;
                    $result->free();
                }

                // Newest entry
                $result = $this->db->query("SELECT MAX(DeviceReportedTime) as newest FROM SystemEvents");
                if ($result) {
                    $row = $result->fetch_assoc();
                    $stats['newest'] = $row['newest'] ?? self::NO_ENTRIES;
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
        $action = self::CLEANUP_ALIASES[$action] ?? $action;

        try {
            if ($action === 'all') {
                return $this->db->query("TRUNCATE TABLE SystemEvents")
                    ? "✅ All syslog data has been deleted"
                    : "❌ Failed to clear all data";
            }

            if ($action === 'duplicates') {
                // Keep the first copy of each event
                $message = $this->deleteWhere("ID IN (SELECT ID FROM (SELECT ID, "
                    . "ROW_NUMBER() OVER (PARTITION BY " . self::DUPLICATE_KEY . " ORDER BY ID) AS copy "
                    . "FROM SystemEvents) AS d WHERE copy > 1)", 'duplicate records');
            } elseif (isset(self::CLEANUPS[$action])) {
                $message = $this->deleteWhere(...self::CLEANUPS[$action]);
            } else {
                $message = "❌ Unknown cleanup action: $action";
            }

            // Auto-optimize table after cleanup
            if (str_starts_with($message, '✅')) {
                $this->db->query("OPTIMIZE TABLE SystemEvents");
            }

        } catch (Exception $e) {
            $message = "❌ Database error during cleanup: " . $e->getMessage();
            error_log("Cleanup error: " . $e->getMessage());
        }

        return $message;
    }

    /**
     * Delete the entries matching a condition and say how many they were
     */
    private function deleteWhere(string $condition, string $entries, ?string $entriesOnFailure = null): string {
        $stmt = $this->db->prepare("DELETE FROM SystemEvents WHERE $condition");
        if ($stmt && $stmt->execute()) {
            return "✅ Deleted {$stmt->affected_rows} $entries";
        }
        return "❌ Failed to delete " . ($entriesOnFailure ?? $entries);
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

        if (isset($filters['facility']) && $filters['facility'] !== -1) {
            $query .= " AND Facility = ?";
            $params[] = $filters['facility'];
        }

        if (isset($filters['level']) && $filters['level'] !== -1) {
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
        $stmt = $this->db->prepare('SELECT ' . implode(', ', self::EXPORT_COLUMNS) .
            ' FROM SystemEvents WHERE 1=1' . $where . ' ORDER BY DeviceReportedTime, ID');
        if ($params) {
            $stmt->bind_param(str_repeat('s', count($params)), ...$params);
        }
        $stmt->execute();
        $values = array_fill(0, count(self::EXPORT_COLUMNS), null);
        $stmt->bind_result(...$values);
        while ($stmt->fetch()) {
            $row = [];
            foreach (self::EXPORT_COLUMNS as $i => $column) {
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
        $this->trace(['filters' => $filters, 'page' => $page, 'perPage' => $perPage, 'sortOrder' => $sortOrder],
            'parameters');

        // Build the query
        [$where, $params] = $this->buildWhere($filters);
        $query = "SELECT SQL_CALC_FOUND_ROWS * FROM SystemEvents WHERE 1=1" . $where
            . $this->orderBy($filters, $sortOrder) . " LIMIT ?, ?";

        $totalRows = $this->countLogs($where, $params);
        $logs = $this->fetchLogs($query, array_merge($params, [($page - 1) * $perPage, $perPage]));

        $this->trace(['totalRows' => $totalRows, 'logsCount' => count($logs), 'firstLog' => $logs[0] ?? null],
            'results');

        return [
            'logs' => $logs,
            'total' => $totalRows,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => ceil($totalRows / $perPage)
        ];
    }

    private function orderBy(array $filters, $sortOrder): string {
        // Column names cannot be bound as parameters: only these two can reach the query
        $sortField = ($filters['sort_field'] ?? '') === 'ReceivedAt' ? 'ReceivedAt' : 'DeviceReportedTime';
        $order = " ORDER BY " . $sortField . " " . ($sortOrder === 'asc' ? 'ASC' : 'DESC');

        // Keep the copies of an event together
        return empty($filters['duplicates']) ? $order : $order . ", FromHost, ProgramName, Message, ID";
    }

    /**
     * Number of entries matching the conditions, 0 if they cannot be counted
     */
    private function countLogs(string $where, array $params): int {
        $rows = $this->fetchLogs("SELECT COUNT(*) as total FROM SystemEvents WHERE 1=1" . $where, $params);
        return (int)($rows[0]['total'] ?? 0);
    }

    /**
     * The rows of a query, or none if it fails
     */
    private function fetchLogs(string $query, array $params): array {
        $this->trace(['query' => $query, 'params' => $params], 'query');
        $rows = [];

        try {
            $stmt = $this->db->prepare($query);
            if (!$stmt) {
                debug_log("Failed to prepare statement: " . $this->db->error, self::LOG_ERROR);
                return $rows;
            }

            if ($params) {
                $stmt->bind_param(str_repeat('s', count($params)), ...$params);
            }
            $stmt->execute();
            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                $rows[] = $row;
            }
            $stmt->close();
        } catch (Exception $e) {
            debug_log("Exception in query: " . $e->getMessage(), self::LOG_ERROR);
        }

        return $rows;
    }

    private function trace(array $data, string $what): void {
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log($data, "LogModel::getFilteredLogs $what");
        }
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
            throw new LogStorageException("Failed to prepare insert statement: " . $this->db->error);
        }

        $success = 0;
        $errors = 0;

        foreach ($entries as $entry) {
            try {
                // Create variables to hold the values (required for bind_param references)
                $receivedAt = $entry['ReceivedAt'] ?? date(self::DATE_FORMAT);
                $deviceReportedTime = $entry['DeviceReportedTime'] ?? date(self::DATE_FORMAT);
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
            throw new LogStorageException("Failed to execute programs query: " . $this->db->error);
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

}
