<?php
/**
 * Logger Class
 * 
 * A centralized logging system with support for different log levels,
 * file rotation, and consistent formatting.
 */
class Logger {
    // Log levels
    const DEBUG = 0;
    const INFO = 1;
    const WARNING = 2;
    const ERROR = 3;
    const CRITICAL = 4;
    
    // Log level names for better readability in logs
    private static $levelNames = [
        self::DEBUG => 'DEBUG',
        self::INFO => 'INFO',
        self::WARNING => 'WARNING',
        self::ERROR => 'ERROR',
        self::CRITICAL => 'CRITICAL'
    ];
    
    private static $instance = null;
    private $logFile;
    private $minLevel;
    private $maxFileSize;
    private $maxFiles;
    private $logToErrorLog;
    private $logToConsole;
    
    /**
     * Private constructor to enforce singleton pattern
     * 
     * @param array $config Configuration options
     */
    private function __construct($config = []) {
        // Set default values
        $this->logFile = $config['log_file'] ?? '/var/log/syslog_viewer.log';
        $this->minLevel = $config['min_level'] ?? self::DEBUG;
        $this->maxFileSize = $config['max_file_size'] ?? 10 * 1024 * 1024; // 10MB
        $this->maxFiles = $config['max_files'] ?? 5;
        $this->logToErrorLog = $config['log_to_error_log'] ?? true;
        $this->logToConsole = $config['log_to_console'] ?? (defined('DEBUG_MODE') && DEBUG_MODE);
        
        // Ensure log directory exists
        $logDir = dirname($this->logFile);
        if (!is_dir($logDir) && is_writable(dirname($logDir))) {
            mkdir($logDir, 0755, true);
        }
    }
    
    /**
     * Get the singleton instance
     * 
     * @param array $config Configuration options
     * @return Logger The logger instance
     */
    public static function getInstance($config = []) {
        if (self::$instance === null) {
            self::$instance = new self($config);
        }
        return self::$instance;
    }
    
    /**
     * Log a message at the specified level
     * 
     * @param string $message The message to log
     * @param int $level The log level
     * @param array $context Additional context data
     * @return bool Success or failure
     */
    public function log($message, $level = self::INFO, $context = []) {
        // Skip if level is below minimum
        if ($level < $this->minLevel) {
            return true;
        }
        
        // Format the log message
        $timestamp = date('Y-m-d H:i:s');
        $levelName = self::$levelNames[$level] ?? 'UNKNOWN';
        
        // Format context data
        $contextStr = '';
        if (!empty($context)) {
            $contextStr = ' ' . json_encode($context, JSON_UNESCAPED_SLASHES);
        }
        
        // Add source information if available
        $source = '';
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        if (isset($trace[1])) {
            $function = $trace[1]['function'] ?? '';
            $class = $trace[1]['class'] ?? '';
            if ($class && $function) {
                $source = "[$class::$function] ";
            } elseif ($function) {
                $source = "[$function] ";
            }
        }
        
        $formattedMessage = "[$timestamp] [$levelName] {$source}{$message}{$contextStr}\n";
        
        // Log to file
        $success = $this->writeToFile($formattedMessage);
        
        // Log to PHP error_log if configured
        if ($this->logToErrorLog) {
            error_log("[$levelName] {$source}{$message}{$contextStr}");
        }
        
        // Output to console if in debug mode
        if ($this->logToConsole && !headers_sent()) {
            $this->outputToConsole($levelName, $message, $context);
        }
        
        return $success;
    }
    
    /**
     * Write the log message to file with rotation
     * 
     * @param string $message Formatted log message
     * @return bool Success or failure
     */
    private function writeToFile($message) {
        // Check if rotation is needed
        $this->rotateLogIfNeeded();
        
        // Append to log file
        return @file_put_contents($this->logFile, $message, FILE_APPEND);
    }
    
    /**
     * Rotate log file if it exceeds the maximum size
     */
    private function rotateLogIfNeeded() {
        // Check if file exists and exceeds max size
        if (file_exists($this->logFile) && filesize($this->logFile) > $this->maxFileSize) {
            // Rotate existing backup logs
            for ($i = $this->maxFiles - 1; $i > 0; $i--) {
                $oldFile = $this->logFile . '.' . $i;
                $newFile = $this->logFile . '.' . ($i + 1);
                
                if (file_exists($oldFile)) {
                    if ($i == $this->maxFiles - 1) {
                        @unlink($oldFile); // Remove oldest log
                    } else {
                        @rename($oldFile, $newFile);
                    }
                }
            }
            
            // Move current log to .1
            @rename($this->logFile, $this->logFile . '.1');
        }
    }
    
    /**
     * Output log message to console/browser
     * 
     * @param string $level Log level name
     * @param string $message Log message
     * @param array $context Additional context data
     */
    private function outputToConsole($level, $message, $context = []) {
        // Define colors for different log levels
        $colors = [
            'DEBUG' => '#6c757d', // Gray
            'INFO' => '#17a2b8',  // Blue
            'WARNING' => '#ffc107', // Yellow
            'ERROR' => '#dc3545',   // Red
            'CRITICAL' => '#721c24' // Dark red
        ];
        
        $color = $colors[$level] ?? '#000000';
        $backgroundColor = ($level === 'ERROR' || $level === 'CRITICAL') ? '#f8d7da' : 'transparent';
        
        echo "<div class='debug-log-entry' style='margin:5px;padding:8px;border:1px solid #ddd;border-left:4px solid {$color};background:{$backgroundColor};'>";
        echo "<strong style='color:{$color}'>[$level]</strong> ";
        echo "<span>" . htmlspecialchars($message) . "</span>";
        
        if (!empty($context)) {
            echo "<pre style='margin:5px 0 0 0;font-size:0.9em;max-height:200px;overflow:auto;'>" . 
                 htmlspecialchars(json_encode($context, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) . 
                 "</pre>";
        }
        
        echo "</div>";
    }
    
    /**
     * Log a debug message
     * 
     * @param string $message The message to log
     * @param array $context Additional context data
     */
    public function debug($message, $context = []) {
        return $this->log($message, self::DEBUG, $context);
    }
    
    /**
     * Log an info message
     * 
     * @param string $message The message to log
     * @param array $context Additional context data
     */
    public function info($message, $context = []) {
        return $this->log($message, self::INFO, $context);
    }
    
    /**
     * Log a warning message
     * 
     * @param string $message The message to log
     * @param array $context Additional context data
     */
    public function warning($message, $context = []) {
        return $this->log($message, self::WARNING, $context);
    }
    
    /**
     * Log an error message
     * 
     * @param string $message The message to log
     * @param array $context Additional context data
     */
    public function error($message, $context = []) {
        return $this->log($message, self::ERROR, $context);
    }
    
    /**
     * Log a critical message
     * 
     * @param string $message The message to log
     * @param array $context Additional context data
     */
    public function critical($message, $context = []) {
        return $this->log($message, self::CRITICAL, $context);
    }
    
    /**
     * Set the minimum log level
     * 
     * @param int $level The minimum log level
     */
    public function setMinLevel($level) {
        $this->minLevel = $level;
    }
    
    /**
     * Get the current minimum log level
     * 
     * @return int The minimum log level
     */
    public function getMinLevel() {
        return $this->minLevel;
    }
    
    /**
     * Convert a log level name to its numeric value
     * 
     * @param string $levelName The log level name
     * @return int|null The log level value or null if not found
     */
    public static function getLevelFromName($levelName) {
        $levelName = strtoupper($levelName);
        $levels = array_flip(self::$levelNames);
        return $levels[$levelName] ?? null;
    }
}

/**
 * Global logging functions for convenience
 */

/**
 * Log a message at any level
 * 
 * @param string $message The message to log
 * @param int $level The log level
 * @param array $context Additional context data
 */
function log_message($message, $level = Logger::INFO, $context = []) {
    Logger::getInstance()->log($message, $level, $context);
}

/**
 * Log a debug message
 * 
 * @param string $message The message to log
 * @param array $context Additional context data
 */
function log_debug($message, $context = []) {
    Logger::getInstance()->debug($message, $context);
}

/**
 * Log an info message
 * 
 * @param string $message The message to log
 * @param array $context Additional context data
 */
function log_info($message, $context = []) {
    Logger::getInstance()->info($message, $context);
}

/**
 * Log a warning message
 * 
 * @param string $message The message to log
 * @param array $context Additional context data
 */
function log_warning($message, $context = []) {
    Logger::getInstance()->warning($message, $context);
}

/**
 * Log an error message
 * 
 * @param string $message The message to log
 * @param array $context Additional context data
 */
function log_error($message, $context = []) {
    Logger::getInstance()->error($message, $context);
}

/**
 * Log a critical message
 * 
 * @param string $message The message to log
 * @param array $context Additional context data
 */
function log_critical($message, $context = []) {
    Logger::getInstance()->critical($message, $context);
}