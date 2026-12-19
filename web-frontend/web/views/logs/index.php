<div class="container-fluid mt-4">
<div class="d-flex justify-content-between align-items-center mb-3">
        <h2>Syslog Viewer</h2>
        <div>
            <span>Welcome, <?= htmlspecialchars($_SESSION['user_data']['username'] ?? '') ?> (<?= htmlspecialchars($_SESSION['user_data']['role'] ?? '') ?>)</span>
            <?php if (isset($_SESSION['user_data']['role']) && $_SESSION['user_data']['role'] === 'admin'): ?>
                <a href="/?action=manage_users" class="btn btn-info btn-sm mx-1">Manage Users</a>
                <a href="/?action=tls" class="btn btn-secondary btn-sm mx-1">TLS Certificate</a>
            <?php endif; ?>
            <a href="/?action=change_password" class="btn btn-primary btn-sm mx-1">Change Password</a>
            <a href="/logout.php" class="btn btn-danger btn-sm">Logout</a>
        </div>
    </div>

    <!-- Database Statistics -->
    <div class="row mb-3">
        <div class="col-md-2">
            <div class="card text-center">
                <div class="card-body">
                    <h6 class="card-title">Total Entries</h6>
                    <p class="card-text h5"><?= $stats['total'] ?? 0 ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card text-center">
                <div class="card-body">
                    <h6 class="card-title">Database Size</h6>
                    <p class="card-text h5"><?= $stats['size_mb'] ?? 'N/A' ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card text-center">
                <div class="card-body">
                    <h6 class="card-title">Oldest Entry</h6>
                    <p class="card-text h5"><?= $stats['oldest'] ?? 'N/A' ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card text-center">
                <div class="card-body">
                    <h6 class="card-title">Newest Entry</h6>
                    <p class="card-text h5"><?= $stats['newest'] ?? 'N/A' ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card text-center">
                <div class="card-body">
                    <h6 class="card-title">Unique Hosts</h6>
                    <p class="card-text h5"><?= $stats['unique_hosts'] ?? 0 ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card text-center">
                <div class="card-body">
                    <h6 class="card-title">Unique Programs</h6>
                    <p class="card-text h5"><?= $stats['unique_programs'] ?? 0 ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Upload Log File - Admin Only -->
    <?php if (isset($_SESSION['user_data']['role']) && $_SESSION['user_data']['role'] === 'admin'): ?>
    <div class="card mb-3">
        <div class="card-header">Log File Management</div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <h5>Upload Log Files</h5>
                    <p class="text-muted">Import log files into the system for analysis and storage.</p>
                    <a href="index.php?action=upload" class="btn btn-success">
                        <i class="fas fa-upload"></i> Upload Log Files
                    </a>
                    <p class="text-muted mt-2 mb-0">Supported formats: Plain text log files (.txt, .log)</p>
                    <p class="text-muted mb-0">Maximum size: 50MB</p>
                </div>
                <div class="col-md-6">
                    <h5>Log File Features</h5>
                    <ul class="list-unstyled">
                        <li><i class="fas fa-check text-success"></i> Multiple log format support</li>
                        <li><i class="fas fa-check text-success"></i> Intelligent timestamp parsing</li>
                        <li><i class="fas fa-check text-success"></i> Batch processing for large files</li>
                        <li><i class="fas fa-check text-success"></i> Facility/severity format support</li>
                    </ul>
                </div>
            </div>
            <?php if (!empty($uploadMessage)): ?>
                <div class="alert alert-info mt-2"> <?= htmlspecialchars($uploadMessage) ?> </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Database Cleanup - Admin Only -->
    <?php if (isset($_SESSION['user_data']['role']) && $_SESSION['user_data']['role'] === 'admin'): ?>
    <div class="card mb-3">
        <div class="card-header">Database Cleanup</div>
        <div class="card-body">
            <form action="" method="post" class="form-inline" onsubmit="return confirm('Run cleanup: ' + this.cleanup_action.options[this.cleanup_action.selectedIndex].text + '?\nThis deletes log entries and cannot be undone.')">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
                <select id="f-cleanup-action" aria-label="Cleanup option" name="cleanup_action" class="form-control mr-2" required>
                    <option value="" selected disabled>Select cleanup option...</option>
                    <option value="older_7d">Older than 1 week</option>
                    <option value="older_14d">Older than 2 weeks</option>
                    <option value="older_30d">Older than 1 month</option>
                    <option value="older_90d">Older than 3 months</option>
                    <option value="older_180d">Older than 6 months</option>
                    <option value="severity_debug">Remove debug-level messages</option>
                    <option value="all">Clear all entries</option>
                </select>
                <button type="submit" name="cleanup" class="btn btn-warning">Execute Cleanup</button>
                <button type="reset" class="btn btn-secondary ml-2">Reset Cleanup</button>
            </form>
            <form action="" method="post" class="mt-2" onsubmit="return confirm('Delete <?= (int)($duplicateCount ?? 0) ?> duplicate entries, keeping one copy of each? This cannot be undone.')">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
                <input type="hidden" name="cleanup_action" value="duplicates">
                <button type="submit" class="btn btn-danger" <?= empty($duplicateCount) ? 'disabled' : '' ?>>Remove all duplicates (<?= (int)($duplicateCount ?? 0) ?>)</button>
                <?php if (!empty($duplicateCount)): ?><a href="?duplicates=1" class="btn btn-link">Show them</a><?php endif; ?>
                <small class="form-text text-muted">Duplicates have the same device time, host, program, facility, severity and message. One copy of each is kept.</small>
            </form>
            <div class="alert alert-warning mt-2">
                <strong>Warning:</strong> This action cannot be undone. Please make sure you have backups if needed.
            </div>
            <p class="text-muted mt-2">Use this feature to manage database size and improve performance by removing old log entries. The system will automatically optimize the table after large deletions.</p>
            <?php if (!empty($cleanupMessage)): ?>
                <div class="alert alert-info mt-2"> <?= htmlspecialchars($cleanupMessage) ?> </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Search & Filter -->
    <div class="card mb-3">
        <div class="card-header">Search & Filter Logs</div>
        <div class="card-body">
            <form action="" method="get" class="form-row align-items-center">
                <div class="col-auto mb-2">
                    <input type="text" id="f-search" aria-label="Search in message" name="search" class="form-control" placeholder="Search in message..." value="<?= htmlspecialchars($filters['search'] ?? '') ?>">
                </div>
                <div class="col-auto mb-2">
                    <select id="f-facility" aria-label="Facility" name="facility" class="form-control">
                        <option value="">All Facilities</option>
                        <?php foreach ($facilities as $f): ?>
                            <option value="<?= htmlspecialchars($f['Facility']) ?>" <?= ($filters['facility'] ?? '') == $f['Facility'] ? 'selected' : '' ?>><?= htmlspecialchars($f['FacilityName']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-auto mb-2">
                    <select id="f-program" aria-label="Program" name="program" class="form-control">
                        <option value="">All Programs</option>
                        <?php foreach ($programs as $p): ?>
                            <option value="<?= htmlspecialchars($p['ProgramName']) ?>" <?= ($filters['program'] ?? '') == $p['ProgramName'] ? 'selected' : '' ?>><?= htmlspecialchars($p['ProgramName']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-auto mb-2">
                    <select id="f-host" aria-label="Host" name="host" class="form-control">
                        <option value="">All Hosts</option>
                        <?php foreach ($hosts as $h): ?>
                            <option value="<?= htmlspecialchars($h['FromHost']) ?>" <?= ($filters['host'] ?? '') == $h['FromHost'] ? 'selected' : '' ?>><?= htmlspecialchars($h['FromHost']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-auto mb-2">
                    <select id="f-level" aria-label="Severity" name="level" class="form-control">
                        <option value="-1">All Severities</option>
                        <option value="0" <?= (string)($filters['level'] ?? '') === '0' ? 'selected' : '' ?>>Emergency</option>
                        <option value="1" <?= (string)($filters['level'] ?? '') === '1' ? 'selected' : '' ?>>Alert</option>
                        <option value="2" <?= (string)($filters['level'] ?? '') === '2' ? 'selected' : '' ?>>Critical</option>
                        <option value="3" <?= (string)($filters['level'] ?? '') === '3' ? 'selected' : '' ?>>Error</option>
                        <option value="4" <?= (string)($filters['level'] ?? '') === '4' ? 'selected' : '' ?>>Warning</option>
                        <option value="5" <?= (string)($filters['level'] ?? '') === '5' ? 'selected' : '' ?>>Notice</option>
                        <option value="6" <?= (string)($filters['level'] ?? '') === '6' ? 'selected' : '' ?>>Info</option>
                        <option value="7" <?= (string)($filters['level'] ?? '') === '7' ? 'selected' : '' ?>>Debug</option>
                    </select>
                </div>
                <div class="col-auto mb-2">
                    <input type="date" id="f-date-from" aria-label="From date" name="date_from" class="form-control" value="<?= htmlspecialchars($filters['date_from'] ?? '') ?>">
                </div>
                <div class="col-auto mb-2">
                    <input type="date" id="f-date-to" aria-label="To date" name="date_to" class="form-control" value="<?= htmlspecialchars($filters['date_to'] ?? '') ?>">
                </div>
                <div class="col-auto mb-2 ml-2">
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" id="duplicates" name="duplicates" value="1" <?= !empty($filters['duplicates']) || !empty($_GET['duplicates']) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="duplicates">Only duplicates</label>
                    </div>
                </div>
                <div class="col-auto mb-2">
                    <button type="submit" class="btn btn-success">Search</button>
                    <a href="index.php" class="btn btn-secondary ml-2">Reset</a>
                    <?php if (($_SESSION['user_data']['role'] ?? '') === 'admin'): ?>
                        <?php foreach (['log' => 'Export .log', 'csv' => 'Export CSV'] as $format => $label): ?>
                            <a href="?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['action' => 'export', 'format' => $format]))) ?>" class="btn btn-outline-primary ml-2"><i class="fas fa-download"></i> <?= $label ?></a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Log Table -->
    <div class="card mb-3">
        <div class="card-header">Log Entries</div>
        <div class="card-body py-2 border-bottom">
            <?php include __DIR__ . '/pagination.php'; ?>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-bordered mb-0">
                    <thead class="thead-dark">
                        <tr>
                            <th>
                                Received At
                                <a href="?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['sort_field' => 'ReceivedAt', 'sort' => 'asc']))) ?>" class="text-white ml-1">
                                    <i class="fas fa-arrow-up <?= ($currentFilters['sort_field'] ?? '') === 'ReceivedAt' && ($currentFilters['sort'] ?? '') === 'asc' ? 'text-warning' : '' ?>"></i>
                                </a>
                                <a href="?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['sort_field' => 'ReceivedAt', 'sort' => 'desc']))) ?>" class="text-white ml-1">
                                    <i class="fas fa-arrow-down <?= ($currentFilters['sort_field'] ?? '') === 'ReceivedAt' && ($currentFilters['sort'] ?? '') === 'desc' ? 'text-warning' : '' ?>"></i>
                                </a>
                            </th>
                            <th>
                                Device Time
                                <a href="?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['sort_field' => 'DeviceReportedTime', 'sort' => 'asc']))) ?>" class="text-white ml-1">
                                    <i class="fas fa-arrow-up <?= ($currentFilters['sort_field'] ?? '') === 'DeviceReportedTime' && ($currentFilters['sort'] ?? '') === 'asc' ? 'text-warning' : '' ?>"></i>
                                </a>
                                <a href="?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['sort_field' => 'DeviceReportedTime', 'sort' => 'desc']))) ?>" class="text-white ml-1">
                                    <i class="fas fa-arrow-down <?= ($currentFilters['sort_field'] ?? '') === 'DeviceReportedTime' && ($currentFilters['sort'] ?? '') === 'desc' ? 'text-warning' : '' ?>"></i>
                                </a>
                            </th>
                            <th>Facility</th>
                            <th>Severity</th>
                            <th>Host</th>
                            <th>Program</th>
                            <th>Message</th>
                            <th>Duplicates</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($logs)): ?>
                            <?php foreach ($logs as $log): ?>
                                <tr class="severity-<?= htmlspecialchars($log['SeverityLevel']) ?>">
                                    <td><?= htmlspecialchars($log['ReceivedAt']) ?></td>
                                    <td><?= htmlspecialchars($log['DeviceReportedTime']) ?></td>
                                    <td><?= htmlspecialchars($log['FacilityName']) ?></td>
                                    <td><?= htmlspecialchars($log['SeverityName']) ?></td>
                                    <td><?= htmlspecialchars($log['FromHost']) ?></td>
                                    <td><?= htmlspecialchars($log['ProgramName']) ?></td>
                                    <td style="max-width:350px; word-break:break-all; white-space:pre-line;">
                                        <?= nl2br(htmlspecialchars($log['Message'])) ?>
                                    </td>
                                    <td><?= htmlspecialchars($log['DuplicateCount']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="9" class="text-center">No log entries found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer">
            <?php include __DIR__ . '/pagination.php'; ?>
        </div>
    </div>
</div>
<!-- Scroll to Top/Bottom Buttons -->
<div class="scroll-buttons">
    <button id="scrollToTopBtn" class="btn btn-primary rounded-circle shadow" title="Go to Top">
        <i class="fas fa-arrow-up"></i>
    </button>
    <button id="scrollToBottomBtn" class="btn btn-primary rounded-circle shadow" title="Go to Bottom">
        <i class="fas fa-arrow-down"></i>
    </button>
</div>

<!-- Add any additional scripts or styles as needed -->
