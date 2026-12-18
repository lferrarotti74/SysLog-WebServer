-- Improved MySQL Schema for syslog database
CREATE DATABASE IF NOT EXISTS syslog CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE syslog;

CREATE TABLE IF NOT EXISTS SystemEvents (
    ID int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ReceivedAt datetime NULL,
    DeviceReportedTime datetime NULL,
    Facility smallint NULL,
    Priority smallint NULL,
    -- Add separate columns for better parsing
    FacilityName varchar(20) NULL,
    PriorityName varchar(20) NULL,
    -- Severity level (0-7, extracted from Priority)
    SeverityLevel tinyint NULL,
    SeverityName varchar(20) NULL,
    FromHost varchar(255) NULL,
    Message text NULL,
    SysLogTag varchar(255) NULL,
    -- Add program name extracted from SysLogTag
    ProgramName varchar(255) NULL,
    -- Store original raw message for debugging
    RawMessage text NULL,
    -- Add message hash for deduplication
    MessageHash char(64) NULL,
    -- Add counter for duplicate messages
    DuplicateCount int DEFAULT 1,
    
    -- Indexes for better performance
    INDEX idx_received_at (ReceivedAt),
    INDEX idx_device_time (DeviceReportedTime),
    INDEX idx_from_host (FromHost),
    INDEX idx_priority (Priority),
    INDEX idx_facility (Facility),
    INDEX idx_severity (SeverityLevel),
    INDEX idx_program (ProgramName),
    INDEX idx_facility_name (FacilityName),
    INDEX idx_priority_name (PriorityName),
    INDEX idx_message_hash (MessageHash),
    -- Composite indexes for common queries
    INDEX idx_host_time (FromHost, ReceivedAt),
    INDEX idx_facility_priority (Facility, Priority),
    INDEX idx_program_time (ProgramName, ReceivedAt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create a view for easier querying with human-readable names
CREATE OR REPLACE VIEW syslog_view AS
SELECT 
    ID,
    ReceivedAt,
    DeviceReportedTime,
    FromHost,
    CONCAT(FacilityName, '.', PriorityName) as FacilityPriority,
    SeverityLevel,
    SeverityName,
    ProgramName,
    Message,
    DuplicateCount,
    CASE 
        WHEN SeverityLevel <= 3 THEN 'Critical'
        WHEN SeverityLevel <= 4 THEN 'Warning'
        ELSE 'Info'
    END as AlertLevel
FROM SystemEvents
ORDER BY ReceivedAt DESC;

-- Users table for authentication
CREATE TABLE IF NOT EXISTS users (
    id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username varchar(50) NOT NULL UNIQUE,
    email varchar(100) NOT NULL UNIQUE,
    password_hash varchar(255) NOT NULL,
    full_name varchar(100) NULL,
    role enum('admin', 'viewer') DEFAULT 'viewer',
    is_active boolean DEFAULT true,
    created_at datetime DEFAULT CURRENT_TIMESTAMP,
    updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login datetime NULL,
    
    INDEX idx_username (username),
    INDEX idx_email (email),
    INDEX idx_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sessions table for session management
CREATE TABLE IF NOT EXISTS user_sessions (
    id varchar(128) NOT NULL PRIMARY KEY,
    user_id int unsigned NOT NULL,
    ip_address varchar(45) NULL,
    user_agent text NULL,
    created_at datetime DEFAULT CURRENT_TIMESTAMP,
    expires_at datetime NOT NULL,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create default admin user (password: admin123 - change this!)
INSERT IGNORE INTO users (username, email, password_hash, full_name, role) VALUES 
('admin', 'admin@localhost', '$2y$10$qtxT/qXrEvBWUCo0uWYDsuAvWh1tJtX05r0mbn/idyBHD/HtZLUiy', 'Administrator', 'admin');

-- Optional: Create separate tables for better normalization
CREATE TABLE IF NOT EXISTS syslog_facilities (
    id tinyint PRIMARY KEY,
    name varchar(20) NOT NULL UNIQUE,
    description varchar(100)
);

CREATE TABLE IF NOT EXISTS syslog_priorities (
    id tinyint PRIMARY KEY,
    name varchar(20) NOT NULL UNIQUE,
    description varchar(100)
);

-- Insert standard syslog facilities
INSERT IGNORE INTO syslog_facilities (id, name, description) VALUES
(0, 'kernel', 'Kernel messages'),
(1, 'user', 'User-level messages'),
(2, 'mail', 'Mail system'),
(3, 'daemon', 'System daemons'),
(4, 'security', 'Security/authorization messages'),
(5, 'syslog', 'Messages generated internally by syslogd'),
(6, 'lpr', 'Line printer subsystem'),
(7, 'news', 'Network news subsystem'),
(8, 'uucp', 'UUCP subsystem'),
(9, 'cron', 'Clock daemon'),
(10, 'authpriv', 'Security/authorization messages'),
(11, 'ftp', 'FTP daemon'),
(16, 'local0', 'Local use facility 0'),
(17, 'local1', 'Local use facility 1'),
(18, 'local2', 'Local use facility 2'),
(19, 'local3', 'Local use facility 3'),
(20, 'local4', 'Local use facility 4'),
(21, 'local5', 'Local use facility 5'),
(22, 'local6', 'Local use facility 6'),
(23, 'local7', 'Local use facility 7');

-- Insert standard syslog priorities/severities
INSERT IGNORE INTO syslog_priorities (id, name, description) VALUES
(0, 'emerg', 'Emergency: system is unusable'),
(1, 'alert', 'Alert: action must be taken immediately'),
(2, 'crit', 'Critical: critical conditions'),
(3, 'err', 'Error: error conditions'),
(4, 'warning', 'Warning: warning conditions'),
(5, 'notice', 'Notice: normal but significant condition'),
(6, 'info', 'Informational: informational messages'),
(7, 'debug', 'Debug: debug-level messages');

-- Example trigger to automatically populate derived fields
DELIMITER $$
CREATE TRIGGER syslog_before_insert 
BEFORE INSERT ON SystemEvents
FOR EACH ROW
BEGIN
    -- Extract program name from SysLogTag (remove trailing colon)
    IF NEW.SysLogTag IS NOT NULL THEN
        SET NEW.ProgramName = TRIM(TRAILING ':' FROM NEW.SysLogTag);
    END IF;
    
    -- Calculate severity level from priority (priority & 7)
    IF NEW.Priority IS NOT NULL THEN
        SET NEW.SeverityLevel = NEW.Priority & 7;
        SET NEW.SeverityName = (
            SELECT name FROM syslog_priorities 
            WHERE id = NEW.SeverityLevel
        );
    END IF;
    
    -- Get facility name
    IF NEW.Facility IS NOT NULL THEN
        SET NEW.FacilityName = (
            SELECT name FROM syslog_facilities 
            WHERE id = NEW.Facility
        );
    END IF;
    
    -- Get priority name  
    IF NEW.Priority IS NOT NULL THEN
        SET NEW.PriorityName = (
            SELECT name FROM syslog_priorities 
            WHERE id = (NEW.Priority & 7)
        );
    END IF;
    
    -- Generate message hash for deduplication
    IF NEW.Message IS NOT NULL THEN
        SET NEW.MessageHash = SHA2(CONCAT(
            COALESCE(NEW.FromHost, ''),
            COALESCE(NEW.ProgramName, ''),
            COALESCE(NEW.Message, '')
        ), 256);
    END IF;
    
    -- Set ReceivedAt if not provided
    IF NEW.ReceivedAt IS NULL THEN
        SET NEW.ReceivedAt = NOW();
    END IF;
END$$
DELIMITER ;