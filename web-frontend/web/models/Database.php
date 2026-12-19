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
        } elseif (defined('DEBUG_MODE') && DEBUG_MODE) {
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
        } elseif (defined('DEBUG_MODE') && DEBUG_MODE) {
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
        $settings = $this->config['database'] ?? [];
        // Nothing to connect with: the connection stays empty, without an exception
        if (!class_exists('mysqli')
            || !isset($settings['host'], $settings['user'], $settings['password'], $settings['database'])) {
            error_log('Cannot connect: mysqli extension or database configuration missing');
            return;
        }

        try {
            $this->connection = new mysqli(
                $settings['host'],
                $settings['user'],
                $settings['password'],
                $settings['database']
            );

            if ($this->connection->connect_error) {
                error_log('Database connection failed: ' . $this->connection->connect_error);
            } else {
                $this->connection->set_charset('utf8mb4');
                $this->logConnection($settings);
            }
        } catch (Exception $e) {
            error_log('Database connection error: ' . $e->getMessage());
        }
    }

    private function logConnection(array $settings) {
        if (defined('DB_DEBUG') && DB_DEBUG) {
            self::addQueryToLog(['message' => 'Connected to database: ' . $settings['database'] . ' on '
                . $settings['host'], 'timestamp' => date('Y-m-d H:i:s')]);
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
