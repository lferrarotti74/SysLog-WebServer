<?php
/**
 * Database Connection Class
 * 
 * Manages database connections, query execution, and logging.
 * Implements a singleton pattern for database access throughout the application.
 */
require_once dirname(__FILE__) . '/Logger.php';

class Database {
    /**
     * @var Database|null Singleton instance of the Database class
     */
    private static $instance = null;
    
    /**
     * @var mysqli|null The mysqli connection object
     */
    private $connection;
    
    /**
     * @var array Application configuration
     */
    private $config;
    
    /**
     * @var array Log of executed queries for debugging
     */
    private static $queryLog = [];
    
    /**
     * Private constructor to enforce singleton pattern
     * 
     * @param array $config Application configuration array
     */
    private function __construct($config) {
        $this->config = $config;
        $this->connect();
    }
    
    /**
     * Log an error message
     * 
     * @param string $message The error message
     * @param array $context Optional context data
     */
    public function logError($message, $context = []) {
        if (class_exists('Logger')) {
            log_error($message, $context);
        } else {
            error_log("[ERROR] $message");
        }
    }
    
    /**
     * Log an info message
     * 
     * @param string $message The info message
     * @param array $context Optional context data
     */
    public function logInfo($message, $context = []) {
        if (class_exists('Logger')) {
            log_info($message, $context);
        } else if (defined('DEBUG_MODE') && DEBUG_MODE) {
            error_log("[INFO] $message");
        }
    }
    
    /**
     * Log a debug message
     * 
     * @param string $message The debug message
     * @param array $context Optional context data
     */
    public function logDebug($message, $context = []) {
        if (class_exists('Logger')) {
            log_debug($message, $context);
        } else if (defined('DEBUG_MODE') && DEBUG_MODE) {
            error_log("[DEBUG] $message");
        }
    }
    
    /**
     * Get the singleton instance of the Database class
     * 
     * @param array|null $config Application configuration array
     * @return Database|null Database instance or null on failure
     */
    public static function getInstance($config = null) {
        if (self::$instance === null) {
            try {
                if ($config === null) {
                    // Try to load config from the default location if not provided
                    $config = require dirname(__DIR__) . '/config.php';
                    if (!isset($config['database'])) {
                        error_log('Database configuration required for first initialization');
                        return null;
                    }
                }
                self::$instance = new Database($config);
            } catch (Exception $e) {
                error_log('Error creating Database instance: ' . $e->getMessage());
                return null;
            }
        }
        return self::$instance;
    }
    
    /**
     * Establish a connection to the database
     * 
     * Creates a mysqli connection using the configuration parameters
     * and sets the character set to utf8mb4.
     */
    private function connect() {
        try {
            // Check if mysqli extension is available
            if (!class_exists('mysqli')) {
                error_log('Error: mysqli extension is not installed or enabled');
                return; // Return without throwing an exception
            }
            
            // Check if we have valid database configuration
            if (!isset($this->config['database']) || 
                !isset($this->config['database']['host']) || 
                !isset($this->config['database']['user']) || 
                !isset($this->config['database']['password']) || 
                !isset($this->config['database']['database'])) {
                
                error_log('Invalid database configuration');
                return; // Return without throwing an exception
            }
            
            $this->connection = new mysqli(
                $this->config['database']['host'],
                $this->config['database']['user'],
                $this->config['database']['password'],
                $this->config['database']['database']
            );
            
            if ($this->connection->connect_error) {
                error_log('Database connection failed: ' . $this->connection->connect_error);
                return; // Return without throwing an exception
            }
            
            // Set charset
            $this->connection->set_charset('utf8mb4');
            
            // Log connection
            if (defined('DB_DEBUG') && DB_DEBUG) {
                self::addQueryToLog(['message' => 'Connected to database: ' . $this->config['database']['database'] . ' on ' . $this->config['database']['host'], 'timestamp' => date('Y-m-d H:i:s')]);
            }
            
        } catch (Exception $e) {
            error_log('Database connection error: ' . $e->getMessage());
            return; // Return without throwing an exception
        }
    }
    
    /**
     * Get the mysqli connection object
     * 
     * Checks if the connection is alive and attempts to reconnect if necessary.
     * 
     * @return mysqli|null The mysqli connection object or null on failure
     */
    public function getConnection() {
        // Check if connection is initialized
        if (!$this->connection instanceof mysqli) {
            // Try to connect if not already connected
            $this->connect();
            
            // If still not connected, return null
            if (!$this->connection instanceof mysqli) {
                return null;
            }
        }
        
        // Check if connection is still alive (PHP 8.4+ compatible)
        try {
            // Simple query to test connection
            $this->connection->query('SELECT 1');
        } catch (Exception $e) {
            // Reconnect if connection is lost
            $this->connect();
            
            // If reconnection failed, return null
            if (!$this->connection instanceof mysqli) {
                return null;
            }
        }
        
        return $this->connection;
    }
    
    /**
     * Execute a query and log it if debugging is enabled
     * 
     * @param string $query The SQL query to execute
     * @param array $params Optional parameters for prepared statements
     * @return mysqli_result|bool The query result
     */
    public function query($query, $params = []) {
        $startTime = microtime(true);
        
        // Get database connection
        $connection = $this->getConnection();
        
        // Check if connection is available
        if (!$connection) {
            $this->logQueryExecution($query, $params, $startTime, 'Database connection not available');
            return false;
        }
        
        if (empty($params)) {
            // Direct query
            $result = $connection->query($query);
            $this->logQueryExecution($query, $params, $startTime);
            return $result;
        } else {
            // Prepared statement
            $stmt = $connection->prepare($query);
            
            if (!$stmt) {
                $this->logQueryExecution($query, $params, $startTime, $connection->error);
                return false; // Return false instead of throwing an exception
            }
            
            // Bind parameters
            $types = '';
            $bindParams = [];
            
            foreach ($params as $param) {
                if (is_int($param)) {
                    $types .= 'i';
                } elseif (is_float($param)) {
                    $types .= 'd';
                } elseif (is_string($param)) {
                    $types .= 's';
                } else {
                    $types .= 'b';
                }
            }
            
            // Bind parameters dynamically
            $bindParams = array_merge([$types], $params);
            $bindParamsRefs = [];
            
            foreach ($bindParams as $key => $value) {
                $bindParamsRefs[$key] = &$bindParams[$key];
            }
            
            call_user_func_array([$stmt, 'bind_param'], $bindParamsRefs);
            
            // Execute
            $success = $stmt->execute();
            
            if (!$success) {
                $this->logQueryExecution($query, $params, $startTime, $stmt->error);
                throw new Exception('Query execution failed: ' . $stmt->error);
            }
            
            $this->logQueryExecution($query, $params, $startTime);
            $result = $stmt->get_result();
            $stmt->close();
            
            return $result;
        }
    }
    
    /**
     * Log query execution details
     * 
     * @param string $sql The SQL query
     * @param array $params The query parameters
     * @param float|null $startTime The query start time
     * @param string|null $error Any error that occurred during query execution
     */
    private function logQueryExecution($sql, $params = [], $startTime = null, $error = null) {
        $executionTime = ($startTime) ? round((microtime(true) - $startTime) * 1000, 2) : 0;
        
        $this->logQuery($sql, $params, $executionTime, $error);
    }
    
    /**
     * Log a database query with optional parameters, execution time, and error
     * 
     * @param string $sql The SQL query
     * @param array $params The query parameters
     * @param float|null $executionTime The query execution time in seconds
     * @param string|null $error Any error that occurred during query execution
     */
    protected function logQuery($sql, $params = [], $executionTime = null, $error = null) {
        // Add to query log (limit to 100 entries to prevent memory issues)
        if (count(self::$queryLog) >= 100) {
            array_shift(self::$queryLog);
        }
        
        $queryData = [
            'sql' => $sql,
            'params' => $params,
            'execution_time' => $executionTime,
            'timestamp' => microtime(true),
            'error' => $error
        ];
        
        self::$queryLog[] = $queryData;
        
        // Log SQL errors
        if ($error) {
            $context = [
                'sql' => $sql,
                'params' => $params,
                'execution_time' => $executionTime
            ];
            
            $this->logError("SQL Error: $error", $context);
        } 
        // Log successful queries if DB_DEBUG is enabled
        else if (defined('DB_DEBUG') && DB_DEBUG) {
            $context = [
                'sql' => $sql,
                'params' => $params,
                'execution_time' => $executionTime
            ];
            
            $this->logDebug("SQL Query executed", $context);
        }
    }
    
    /**
     * Add a query to the static query log
     * 
     * @param array $data Query data to log
     */
    public static function addQueryToLog($data) {
        if (!defined('DEBUG_MODE') || !DEBUG_MODE) {
            return;
        }
        
        // Limit log size
        if (count(self::$queryLog) > 100) {
            array_shift(self::$queryLog);
        }
        
        self::$queryLog[] = $data;
        
        // Also log to error_log if there's an error
        if (!empty($data['error'])) {
            error_log("SQL Error: {$data['error']} in query: {$data['query']}");
        }
    }
    
    /**
     * Get the query log
     * 
     * @return array Array of logged queries with execution details
     */
    public static function getQueryLog() {
        return self::$queryLog;
    }
    
    /**
     * Close the database connection
     * 
     * @return void
     */
    public function close() {
        if ($this->connection instanceof mysqli) {
            $this->connection->close();
        }
    }
    
    /**
     * Destructor - ensures the database connection is closed
     * 
     * @return void
     */
    public function __destruct() {
        $this->close();
    }
}