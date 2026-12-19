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
        $this->debug('Upload config', $uploadConfig);
        $this->debug('File information', $file);

        $problem = $this->uploadProblem($file, $uploadConfig);
        return $problem === '' ? $this->importFile($file) : ['success' => false, 'message' => $problem];
    }

    /**
     * Why the file cannot be imported, or an empty string
     */
    private function uploadProblem(array $file, array $uploadConfig): string {
        if ($file['size'] > $uploadConfig['max_size']) {
            return 'File is too large. Maximum size is ' . ($uploadConfig['max_size'] / 1024 / 1024) . 'MB';
        }

        // Validate file type using extension instead of mime_content_type
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, $uploadConfig['allowed_extensions'])) {
            return 'Invalid file extension. Allowed extensions are: ' . implode(', ', $uploadConfig['allowed_extensions']);
        }
        return '';
    }

    /**
     * Import every line of the uploaded file, in one transaction per batch
     */
    private function importFile(array $file): array {
        try {
            $lines = explode("\n", file_get_contents($file['tmp_name']));
            $totalLines = count($lines);
            $this->debug('File content lines count', $totalLines);

            $this->logModel->autocommit(false);
            [$inserted, $skipped] = $this->importLines($lines);
            $this->logModel->commit();
            $this->logModel->autocommit(true);

            return [
                'success' => true,
                'message' => "Successfully processed $inserted log entries. Skipped: $skipped entries from $totalLines total lines."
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
     * Parse and store the lines in batches, to avoid memory issues
     *
     * @return array Numbers of inserted and skipped lines
     */
    private function importLines(array $lines): array {
        $batchSize = 100;
        $inserted = 0;
        $skipped = 0;
        $entries = [];

        foreach ($lines as $line) {
            if (empty(trim($line))) {
                continue;
            }

            $parsed = parseSyslogLine($line);
            if (!$parsed) {
                $skipped++;
                continue;
            }
            $entries[] = $this->toEntry($parsed, $line);

            if (count($entries) >= $batchSize) {
                $result = $this->logModel->insertLogEntries($entries);
                $inserted += $result['success'];
                $skipped += $result['errors'];
                $entries = [];

                // Commit batch and start new transaction
                $this->logModel->commit();
                $this->logModel->autocommit(false);
            }
        }

        // Process final batch if any entries remain
        if (!empty($entries)) {
            $result = $this->logModel->insertLogEntries($entries);
            $inserted += $result['success'];
            $skipped += $result['errors'];
        }

        return [$inserted, $skipped];
    }

    private function toEntry(array $parsed, string $line): array {
        // Import time, or the original one if asked (device time when the file has none)
        $receivedAt = !empty($_POST['keep_original_times'])
            ? ($parsed['received'] ?? $parsed['timestamp'])
            : date('Y-m-d H:i:s');

        return [
            'ReceivedAt' => $receivedAt,
            'DeviceReportedTime' => $parsed['timestamp'], // Original timestamp from the log entry
            'Facility' => $parsed['facility'],
            'Priority' => $parsed['priority'],
            'FromHost' => $parsed['hostname'],
            'SysLogTag' => $parsed['tag'],
            'Message' => $parsed['message'],
            'RawMessage' => $line
        ];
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
                fputcsv($out, $this->csvCells($row), ',', '"', '');
            } else {
                fwrite($out, $this->syslogLine($row));
            }
        });
        fclose($out);
        exit;
    }

    /**
     * The CSV cells of an entry
     */
    private function csvCells(array $row): array {
        $cells = [$row['ReceivedAt'], $row['DeviceReportedTime'], $row['FacilityName'],
                  $row['SeverityName'], $row['FromHost'], $row['ProgramName'], $row['Message']];
        // Log text comes from the network: stop spreadsheets reading it as a formula
        return array_map(fn($c) => preg_match('/^\s*[=+\-@]/', (string)$c) ? "'" . $c : $c, $cells);
    }

    /**
     * An entry as an RFC5424 line
     */
    private function syslogLine(array $row): string {
        $token = fn($v) => preg_replace('/\s+/', '_', trim((string)$v)) ?: '-';
        $message = trim(preg_replace('/[\r\n]+/', ' ', (string)$row['Message']));

        return sprintf("<%d>1 %s %s %s - %s - %s\n",
            (int)$row['Facility'] * 8 + (int)$row['Priority'],
            date('c', strtotime($row['DeviceReportedTime'] ?? $row['ReceivedAt'])),
            $token($row['FromHost']),
            $token(rtrim((string)$row['SysLogTag'], ': ')),
            $row['ReceivedAt'] ? date('c', strtotime($row['ReceivedAt'])) : '-',
            $message === '' ? '-' : $message);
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

        // Text filters, cut to their maximum length
        foreach (['search' => 255, 'program' => 100, 'host' => 100] as $name => $length) {
            $value = trim($_GET[$name] ?? '');
            if (!empty($value)) {
                $filters[$name] = substr($value, 0, $length);
            }
        }

        // Numeric filters: 0 (kern, emergency) is a value, the empty string means all
        foreach (['facility' => 23, 'level' => 7] as $name => $max) {
            $value = is_numeric($_GET[$name] ?? null) ? (int)$_GET[$name] : -1;
            if ($value >= 0 && $value <= $max) {
                $filters[$name] = $value;
            }
        }

        if (!empty($_GET['duplicates'])) {
            $filters['duplicates'] = 1;
        }

        // Date filters
        foreach (['date_from', 'date_to'] as $name) {
            if (!empty($_GET[$name])) {
                $filters[$name] = $_GET[$name];
            }
        }

        // Sort field and order
        $filters['sort_field'] = $this->allowedValue('sort_field', ['DeviceReportedTime', 'ReceivedAt']);
        $filters['sort'] = $this->allowedValue('sort', ['desc', 'asc']);

        $this->debug('Validated filters', $filters);
        return $filters;
    }

    /**
     * The request parameter if it is one of the allowed values, otherwise the first of them
     */
    private function allowedValue(string $name, array $allowed): string {
        $value = $_GET[$name] ?? null;
        return in_array($value, $allowed, true) ? $value : $allowed[0];
    }
}
