<?php

require_once 'BaseController.php';
require_once dirname(__DIR__) . '/models/LogModel.php';

/**
 * LogController Class
 * 
 * Handles all log-related operations including displaying, filtering, sorting,
 * uploading, and cleaning up log data. This controller interacts with the LogModel
 * to retrieve and manipulate log data from the database.
 */
class LogController extends BaseController {
    /**
     * @var LogModel Instance of the LogModel for database operations
     */
    private $logModel;
    
    /**
     * Constructor - initializes the LogController with a LogModel instance
     */
    public function __construct() {
        parent::__construct();
        $this->logModel = new LogModel($this->database);
    }
    
    /**
     * Main index method for displaying logs with filtering and pagination
     * 
     * Retrieves logs from the database based on filters and pagination settings,
     * along with statistics and reference data for the view.
     * 
     * @return array Data for the view including logs, pagination, and filter information
     * @throws Exception If an error occurs during data retrieval
     */
    public function index() {
        // Pagination setup
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $perPageOptions = $this->config['pagination']['options'];
        $perPage = isset($_GET['per_page']) && in_array((int)$_GET['per_page'], $perPageOptions) 
            ? (int)$_GET['per_page'] 
            : $this->config['pagination']['default_per_page'];
        
        // Get and validate filters
        $filters = $this->getValidatedFilters();
        
        // Debug filters
        $this->debug('Filters for log display', $filters);
        $this->debug('Pagination', ['page' => $page, 'perPage' => $perPage]);
        
        // Get log data
        try {
            $logData = $this->logModel->getFilteredLogs($filters, $page, $perPage, $filters['sort'] ?? 'desc');
            $this->debug('Log data returned', [
                'count' => count($logData['logs']),
                'total' => $logData['total'],
                'pages' => $logData['totalPages']
            ]);
            
            $dbStats = $this->logModel->getDatabaseStats();
            $programs = $this->logModel->getDistinctPrograms();
            
            // Get facilities and hosts
            $facilities = $this->logModel->getFacilities();
            $hosts = $this->logModel->getHosts();
            
            $this->debug('Additional data retrieved', [
                'facilities_count' => count($facilities),
                'hosts_count' => count($hosts)
            ]);
            
            // Return data for the view
            return [
                'logs' => $logData['logs'],
                'totalRows' => $logData['total'],
                'duplicateCount' => $this->logModel->countDuplicates(),
                'totalPages' => $logData['totalPages'],
                'currentPage' => $page,
                'perPage' => $perPage,
                'dbStats' => $dbStats,
                'programs' => $programs,
                'facilities' => $facilities,
                'hosts' => $hosts,
                'currentFilters' => $filters,
                'perPageOptions' => $perPageOptions
            ];
            
        } catch (Exception $e) {
            $this->error('Exception in index method', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            log_error('Exception in LogController::index', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            
            // Return error data
            return [
                'error' => 'An error occurred while fetching the logs',
                'logs' => [],
                'totalRows' => 0,
                'totalPages' => 0,
                'currentPage' => 1,
                'dbStats' => [],
                'programs' => [],
                'facilities' => [],
                'hosts' => [],
                'currentFilters' => $filters
            ];
        }
    }
    
    /**
     * Display the upload form view
     * 
     * Prepares data for the log file upload form including configuration
     * settings like maximum file size and allowed extensions.
     * 
     * @return array Data for the view including upload configuration
     */
    public function upload() {
        $uploadConfig = $this->config['upload'] ?? [
            'max_size' => 10 * 1024 * 1024, // Default 10MB
            'allowed_extensions' => ['log', 'txt']
        ];
        
        return [
            'title' => 'Upload Log File',
            'max_size' => $uploadConfig['max_size'],
            'allowed_extensions' => $uploadConfig['allowed_extensions']
        ];
    }
    
    /**
     * Handle the log file upload
     * 
     * Processes an uploaded log file, parses each line, and inserts valid log entries
     * into the database. Handles validation, batch processing, and transaction management.
     * 
     * @return array Result of the upload operation with success status and message
     * @throws Exception If an error occurs during file processing or database operations
     */
    public function handleUpload() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['logfile'])) {
            return ['success' => false, 'message' => 'Invalid request'];
        }
        
        $this->validateCSRF();
        
        $file = $_FILES['logfile'];
        $uploadConfig = $this->config['upload'];
        
        // Validate file size
        if ($file['size'] > $uploadConfig['max_size']) {
            return ['success' => false, 'message' => 'File is too large. Maximum size is ' . 
                ($uploadConfig['max_size'] / 1024 / 1024) . 'MB'];
        }
        
        // Debug upload configuration
        $this->debug('Upload config', $uploadConfig);
        $this->debug('File information', $file);
        
        // Validate file type using extension instead of mime_content_type
        $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $this->debug('File extension', $fileExtension);
        
        if (!in_array($fileExtension, $uploadConfig['allowed_extensions'])) {
            return ['success' => false, 'message' => 'Invalid file extension. Allowed extensions are: ' . 
                implode(', ', $uploadConfig['allowed_extensions'])];
        }
        
        // Process the file
        try {
            $content = file_get_contents($file['tmp_name']);
            $lines = explode("\n", $content);
            $this->debug('File content lines count', count($lines));
            $insertCount = 0;
            $skippedCount = 0;
            $totalLines = count($lines);
            
            $useFacilitySeverityParser = isset($_POST['use_facility_severity_format']) && $_POST['use_facility_severity_format'] === '1';
            
            // Start a transaction for batch processing
            $this->logModel->autocommit(false);
            
            $entries = [];
            $batchSize = 100; // Process in batches of 100 entries
            $batchCount = 0;
            
            foreach ($lines as $lineNum => $line) {
                if (empty(trim($line))) continue;
                
                // Use the enhanced parseSyslogLine function from functions.php
                $parsed = parseSyslogLine($line);
                
                if ($parsed) {
                    // Import time, or the original one if asked (device time when the file has none)
                    $receivedAt = !empty($_POST['keep_original_times'])
                        ? ($parsed['received'] ?? $parsed['timestamp'])
                        : date('Y-m-d H:i:s');
                    $deviceReportedTime = $parsed['timestamp']; // Original timestamp from the log entry
                    
                    if (defined('DEBUG_MODE') && DEBUG_MODE) {
                        $this->debug('LogController::handleUpload timestamp comparison', [
                            'line_num' => $lineNum + 1,
                            'raw_line' => $line,
                            'received_at' => $receivedAt,
                            'device_reported_time' => $deviceReportedTime,
                            'time_difference' => strtotime($receivedAt) - strtotime($deviceReportedTime)
                        ]);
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
                        $result = $this->logModel->insertLogEntries($entries);
                        $insertCount += $result['success'];
                        $skippedCount += $result['errors'];
                        
                        // Commit batch and start new transaction
                        $this->logModel->commit();
                        $this->logModel->autocommit(false);
                        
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
                $result = $this->logModel->insertLogEntries($entries);
                $insertCount += $result['success'];
                $skippedCount += $result['errors'];
            }
            
            // Commit final transaction
            $this->logModel->commit();
            $this->logModel->autocommit(true);
            
            return [
                'success' => true,
                'message' => "Successfully processed $insertCount log entries. Skipped: $skippedCount entries from $totalLines total lines."
            ];
            
        } catch (Exception $e) {
            // Rollback on error
            $this->logModel->rollback();
            $this->logModel->autocommit(true);
            
            log_error('Error processing log file', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'file' => $file['name'] ?? 'unknown'
            ]);
            return [
                'success' => false,
                'message' => 'Error processing log file: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Send the entries matching the current filters as a download.
     * "log" is RFC5424, which the upload page can import again; "csv" is for analysis.
     */
    public function export($format) {
        $format = $format === 'csv' ? 'csv' : 'log';
        $filters = $this->getValidatedFilters();
        
        while (ob_get_level()) {
            ob_end_clean();
        }
        set_time_limit(300);
        header('Content-Type: ' . ($format === 'csv' ? 'text/csv' : 'text/plain') . '; charset=utf-8');
        header('Content-Disposition: attachment; filename="syslog-' . date('Ymd-His') . '.' . $format . '"');
        header('X-Content-Type-Options: nosniff');
        
        $out = fopen('php://output', 'w');
        if ($format === 'csv') {
            fputcsv($out, ['ReceivedAt', 'DeviceReportedTime', 'Facility', 'Severity', 'Host', 'Program', 'Message'], ',', '"', '');
        }
        $this->logModel->exportLogs($filters, function ($row) use ($format, $out) {
            if ($format === 'csv') {
                $cells = [$row['ReceivedAt'], $row['DeviceReportedTime'], $row['FacilityName'],
                          $row['SeverityName'], $row['FromHost'], $row['ProgramName'], $row['Message']];
                // Log text comes from the network: stop spreadsheets reading it as a formula
                $cells = array_map(fn($c) => preg_match('/^\s*[=+\-@]/', (string)$c) ? "'" . $c : $c, $cells);
                fputcsv($out, $cells, ',', '"', '');
                return;
            }
            $token = fn($v) => preg_replace('/\s+/', '_', trim((string)$v)) ?: '-';
            $message = trim(preg_replace('/[\r\n]+/', ' ', (string)$row['Message']));
            fwrite($out, sprintf("<%d>1 %s %s %s - %s - %s\n",
                (int)$row['Facility'] * 8 + (int)$row['Priority'],
                date('c', strtotime($row['DeviceReportedTime'] ?? $row['ReceivedAt'])),
                $token($row['FromHost']),
                $token(rtrim((string)$row['SysLogTag'], ': ')),
                $row['ReceivedAt'] ? date('c', strtotime($row['ReceivedAt'])) : '-',
                $message === '' ? '-' : $message));
        });
        fclose($out);
        exit;
    }
    
    /**
     * Handle database cleanup operations
     * 
     * Processes cleanup requests to remove old or duplicate log entries from the database.
     * Validates the request and delegates to the LogModel for actual cleanup operations.
     * 
     * @return array Result of the cleanup operation with success status and message
     */
    public function handleCleanup() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['cleanup_action'])) {
            return ['success' => false, 'message' => 'Invalid request'];
        }
        
        $this->validateCSRF();
        return $this->logModel->handleDataCleanup($_POST['cleanup_action']);
    }
    
    /**
     * Get and validate filter parameters from request
     * 
     * Extracts and validates filter parameters from the request query string,
     * including search terms, facility, level, program, host, date range, and sort options.
     * 
     * @return array Validated filter parameters for log retrieval
     */
    private function getValidatedFilters() {
        $filters = [];
        
        // Search filter
        $search = isset($_GET['search']) ? trim($_GET['search']) : '';
        if (!empty($search)) {
            $filters['search'] = substr($search, 0, 255);
        }
        
        // Facility filter
        $facilityFilter = isset($_GET['facility']) ? (int)$_GET['facility'] : -1;
        if ($facilityFilter >= 0 && $facilityFilter <= 23) {
            $filters['facility'] = $facilityFilter;
        }
        
        // Level filter
        $levelFilter = isset($_GET['level']) ? (int)$_GET['level'] : -1;
        if ($levelFilter >= 0 && $levelFilter <= 7) {
            $filters['level'] = $levelFilter; // Changed from 'severity' to 'level' to match LogModel
        }
        
        // Program filter
        $programFilter = isset($_GET['program']) ? trim($_GET['program']) : '';
        if (!empty($programFilter)) {
            $filters['program'] = substr($programFilter, 0, 100);
        }
        
        // Host filter
        $hostFilter = isset($_GET['host']) ? trim($_GET['host']) : '';
        if (!empty($hostFilter)) {
            $filters['host'] = substr($hostFilter, 0, 100);
        }
        
        if (!empty($_GET['duplicates'])) {
            $filters['duplicates'] = 1;
        }
        
        // Date filters
        if (isset($_GET['date_from']) && !empty($_GET['date_from'])) {
            $filters['date_from'] = $_GET['date_from'];
        }
        
        if (isset($_GET['date_to']) && !empty($_GET['date_to'])) {
            $filters['date_to'] = $_GET['date_to'];
        }
        
        // Sort field and order
        $allowedSortFields = ['ReceivedAt', 'DeviceReportedTime'];
        $filters['sort_field'] = isset($_GET['sort_field']) && in_array($_GET['sort_field'], $allowedSortFields)
            ? $_GET['sort_field']
            : 'DeviceReportedTime';
            
        $filters['sort'] = isset($_GET['sort']) && in_array($_GET['sort'], ['asc', 'desc']) 
            ? $_GET['sort'] 
            : 'desc';
        
        $this->debug('Validated filters', $filters);
        return $filters;
    }
}