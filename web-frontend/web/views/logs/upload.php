<?php
// upload.php - View for log file upload functionality

// Ensure this file is included within the application
if (!defined('APP_BASE_PATH')) {
    exit('No direct script access allowed');
}

// Get CSRF token from session
$csrfToken = $_SESSION['csrf_token'] ?? '';
?>

<div class="container">
    <div class="row">
        <div class="col-md-12">
            <h1>Upload Log File</h1>
            <p class="lead">Upload a syslog file to import log entries into the database.</p>
            
            <?php if (isset($data['message'])): ?>
                <div class="alert <?php echo $data['success'] ? 'alert-success' : 'alert-danger'; ?>">
                    <?php echo htmlspecialchars($data['message']); ?>
                </div>
            <?php endif; ?>
            
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">Upload Form</h5>
                </div>
                <div class="card-body">
                    <form action="index.php?action=upload" method="post" enctype="multipart/form-data">
                        <!-- CSRF Protection -->
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                        
                        <div class="form-group mb-3">
                            <label for="logfile">Select Log File:</label>
                            <input type="file" class="form-control" id="logfile" name="logfile" required>
                            <small class="form-text text-muted">
                                Allowed extensions: <?php echo implode(', ', $data['allowed_extensions'] ?? ['log', 'txt']); ?><br>
                                Maximum file size: <?php echo isset($data['max_size']) ? ($data['max_size'] / 1024 / 1024) . 'MB' : '10MB'; ?>
                            </small>
                        </div>
                        
                        <div class="form-check mb-3">
                            <input type="checkbox" class="form-check-input" id="use_facility_severity_format" name="use_facility_severity_format" value="1">
                            <label class="form-check-label" for="use_facility_severity_format">
                                Parse logs with facility.severity format
                            </label>
                            <small class="form-text text-muted d-block">
                                Enable this option if your log files use the format: "timestamp facility.severity program: message"
                            </small>
                        </div>
                        
                        <div class="form-check mb-3">
                            <input type="checkbox" class="form-check-input" id="keep_original_times" name="keep_original_times" value="1">
                            <label class="form-check-label" for="keep_original_times">
                                Keep original times
                            </label>
                            <small class="form-text text-muted d-block">
                                Sets "Received At" from the file instead of the import time. Files without it use the time written in each line.
                            </small>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">Upload</button>
                        <a href="index.php" class="btn btn-secondary">Back to Logs</a>
                    </form>
                </div>
            </div>
            
            <div class="card mt-4">
                <div class="card-header">
                    <h5 class="card-title">Supported Log Formats</h5>
                </div>
                <div class="card-body">
                    <p>The system supports the following log formats:</p>
                    <ul>
                        <li><strong>RFC3164:</strong> &lt;priority&gt;timestamp hostname tag: message</li>
                        <li><strong>RFC5424:</strong> &lt;priority&gt;version timestamp hostname appname procid msgid structured-data msg</li>
                        <li><strong>ISO format:</strong> YYYY-MM-DD HH:MM:SS hostname message</li>
                        <li><strong>Simple format:</strong> timestamp hostname message</li>
                        <li><strong>Facility.Severity format:</strong> timestamp facility.severity program: message</li>
                    </ul>
                    <p>Timestamps without year information will be intelligently parsed to determine the most likely year.</p>
                </div>
            </div>
        </div>
    </div>
</div>