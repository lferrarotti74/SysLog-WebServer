<?php
// Enable debug mode for troubleshooting timestamp parsing issues if not already defined
defined('DEBUG_MODE') || define('DEBUG_MODE', true);

/**
 * Utility Functions
 */

const DATE_FORMAT = 'Y-m-d H:i:s';

const SYSLOG_FACILITIES = [
    'kern' => 0, 'user' => 1, 'mail' => 2, 'daemon' => 3,
    'auth' => 4, 'syslog' => 5, 'lpr' => 6, 'news' => 7,
    'uucp' => 8, 'cron' => 9, 'authpriv' => 10, 'ftp' => 11,
    'ntp' => 12, 'security' => 13, 'console' => 14, 'solaris-cron' => 15,
    'local0' => 16, 'local1' => 17, 'local2' => 18, 'local3' => 19,
    'local4' => 20, 'local5' => 21, 'local6' => 22, 'local7' => 23
];

const SYSLOG_SEVERITIES = [
    'emerg' => 0, 'alert' => 1, 'crit' => 2, 'err' => 3,
    'warning' => 4, 'notice' => 5, 'info' => 6, 'debug' => 7,
    'error' => 3, 'warn' => 4  // Common aliases
];

/**
 * One entry of an imported log file, or false for an empty line.
 * The formats are tried in turn; a line that matches none becomes the message.
 */
function parseSyslogLine($line) {
    $facilitySeverity = ($_POST['use_facility_severity_format'] ?? null) === '1';
    $parsed = $facilitySeverity ? parseFacilitySeverityFormat($line) : false;

    $line = trim($line);
    if (!$parsed && !empty($line)) {
        $parsed = parseRfc3164($line) ?? parseRfc5424($line) ?? parseIsoLine($line)
            ?? parseUnprefixedLine($line) ?? importedEntry(date(DATE_FORMAT), 'unknown', $line);
    }

    if (defined('DEBUG_MODE') && DEBUG_MODE) {
        debug_log(['line' => $line, 'parsed' => $parsed], 'parseSyslogLine');
    }

    return $parsed;
}

/** <priority>timestamp hostname tag: message */
function parseRfc3164(string $line): ?array {
    if (!preg_match('/^<(\d+)>(\w{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})\s+(\S+)\s+([^:]+):\s*(.*)$/', $line, $matches)) {
        return null;
    }
    $timestamp = date(DATE_FORMAT, parseTimestampWithYear($matches[2]));
    return prioritisedEntry((int)$matches[1], $timestamp, $matches[3], $matches[4], $matches[5]);
}

/** <priority>1 timestamp hostname appname procid msgid structured-data message */
function parseRfc5424(string $line): ?array {
    if (!preg_match('/^<(\d+)>1\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(.*)$/', $line, $matches)) {
        return null;
    }
    $entry = prioritisedEntry((int)$matches[1], formatTime($matches[2]), $matches[3], $matches[4], $matches[8]);
    // Our export puts the original "Received At" in the MSGID field
    $entry['received'] = preg_match('/^\d{4}-\d\d-\d\dT/', $matches[6]) && strtotime($matches[6])
        ? date(DATE_FORMAT, strtotime($matches[6])) : null;
    return $entry;
}

/** YYYY-MM-DD HH:MM:SS hostname message */
function parseIsoLine(string $line): ?array {
    if (!preg_match('/^(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\s+(\S+)\s+(.*)$/', $line, $matches)) {
        return null;
    }
    return importedEntry(formatTime($matches[1]), $matches[2], $matches[3]);
}

/** Mmm dd HH:MM:SS hostname message (no priority, no year) */
function parseUnprefixedLine(string $line): ?array {
    if (!preg_match('/^(\w{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})\s+(\S+)\s+(.*)$/', $line, $matches)) {
        return null;
    }
    return importedEntry(date(DATE_FORMAT, parseTimestampWithYear($matches[1])), $matches[2], $matches[3]);
}

/** An entry from a line with a <priority> prefix, with the fields cut to their limits */
function prioritisedEntry(int $pri, string $timestamp, string $hostname, string $tag, string $message): array {
    return [
        'facility' => max(0, min(23, $pri >> 3)), // Clamp to valid range
        'priority' => $pri & 7,
        'timestamp' => $timestamp,
        'hostname' => substr($hostname, 0, 255),
        'tag' => substr($tag, 0, 100),
        'message' => substr($message, 0, 1000)
    ];
}

/** An entry from a line that names no facility or severity: user.info */
function importedEntry(string $timestamp, string $hostname, string $message): array {
    return prioritisedEntry(14, $timestamp, $hostname, 'imported', $message);
}

/** The given time in the database format, or now when it cannot be read */
function formatTime(string $timestamp): string {
    $time = strtotime($timestamp);
    return date(DATE_FORMAT, $time ?: time());
}

/**
 * Lines naming "facility.severity", such as "May 30 18:34:25 auth.err sshd: failed", with or
 * without a program name; the time may also be YYYY-MM-DD HH:MM:SS when a program is named.
 */
function parseFacilitySeverityFormat($line) {
    $line = trim($line);
    if (empty($line)) {
        return false;
    }

    $short = '(\w{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})';
    $iso = '(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})';
    $names = '\s+([^.]+)\.([^\s]+)\s+';
    $withProgram = '([^:]+):\s*(.*)$/';

    if (preg_match("/^$short$names$withProgram", $line, $m)) {
        $time = date(DATE_FORMAT, parseTimestampWithYear($m[1]));
        return namedEntry($time, $m[2], $m[3], trim($m[4]), $m[5]);
    }
    if (preg_match("/^$short$names(.*)$/", $line, $m)) {
        $time = date(DATE_FORMAT, parseTimestampWithYear($m[1]));
        return namedEntry($time, $m[2], $m[3], 'imported', $m[4]);
    }
    if (preg_match("/^$iso$names$withProgram", $line, $m)) {
        return namedEntry(formatTime($m[1]), $m[2], $m[3], trim($m[4]), $m[5]);
    }

    return false;
}

/** An entry for a line that names its facility and severity; unknown names give user.info */
function namedEntry(string $timestamp, string $facility, string $severity, string $program, string $message): array {
    return [
        'facility' => SYSLOG_FACILITIES[strtolower(trim($facility))] ?? 1,
        'priority' => SYSLOG_SEVERITIES[strtolower(trim($severity))] ?? 6,
        'timestamp' => $timestamp,
        'hostname' => 'imported',
        'tag' => substr($program, 0, 100),
        'message' => substr(trim($message), 0, 1000)
    ];
}

/**
 * Unix time of a log timestamp. Syslog's "Mmm dd HH:MM:SS" has no year, so one is chosen.
 */
function parseTimestampWithYear($timestamp) {
    $hasYear = preg_match('/^\d{4}[-\/]\d{1,2}[-\/]\d{1,2}/', $timestamp);
    if (!$hasYear && preg_match('/^(\w{3})\s+(\d{1,2})\s+(\d{2}):(\d{2}):(\d{2})$/', $timestamp, $matches)) {
        return guessYear($matches);
    }

    $parsedTime = strtotime($timestamp);
    if ($parsedTime === false) {
        error_log("Failed to parse timestamp format: $timestamp");
        return time();
    }
    return $parsedTime;
}

/** This year or last year, whichever fits a timestamp without one best */
function guessYear(array $matches): int {
    $months = ['Jan' => 1, 'Feb' => 2, 'Mar' => 3, 'Apr' => 4, 'May' => 5, 'Jun' => 6,
               'Jul' => 7, 'Aug' => 8, 'Sep' => 9, 'Oct' => 10, 'Nov' => 11, 'Dec' => 12];
    [, $month, $day, $hour, $minute, $second] = $matches;
    $inYear = fn(int $year) => mktime((int)$hour, (int)$minute, (int)$second, $months[$month] ?? 1, (int)$day, $year);

    $now = time();
    $current = $inYear((int)date('Y'));
    $previous = $inYear((int)date('Y') - 1);
    $halfYear = 6 * 30 * 24 * 60 * 60;

    // Not more than six months ahead; otherwise whichever is closer to now
    $usePrevious = $current > $now + $halfYear
        || ($previous >= $now - 3 * $halfYear && abs($previous - $now) < abs($current - $now));
    return $usePrevious ? $previous : $current;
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
            'time' => date(DATE_FORMAT),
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
            error_log(preg_replace('/[[:cntrl:]]+/', ' ', $logMessage));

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
