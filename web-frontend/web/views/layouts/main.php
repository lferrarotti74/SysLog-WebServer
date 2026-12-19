<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Syslog Viewer</title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css" integrity="sha384-JcKb8q3iqJ61gNV9KGb8thSsNjpSL0n8PARn9HuZOnIxN0hoP+VmmDGMN5t9UJ0Z" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" integrity="sha384-5e2ESR8Ycmos6g3gAKr1Jvwye8sW4U1u/cAKulfVJnkakCcMqhOudbtPnvJ+nbv7" crossorigin="anonymous">
    <link rel="stylesheet" href="/assets/css/styles.css">
    <style>
        .debug-panel {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: #f8f9fa;
            border-top: 2px solid #007bff;
            padding: 10px;
            max-height: 300px;
            overflow-y: auto;
            z-index: 1000;
            font-family: monospace;
            font-size: 12px;
        }
        .debug-panel h3 {
            margin-top: 0;
            margin-bottom: 10px;
            font-size: 14px;
        }
        .debug-panel pre {
            margin: 0;
            white-space: pre-wrap;
        }
        .debug-panel-toggle {
            position: fixed;
            bottom: 0;
            right: 0;
            background: #007bff;
            color: white;
            border: none;
            padding: 5px 10px;
            cursor: pointer;
            z-index: 1001;
        }
        .debug-tabs {
            display: flex;
            border-bottom: 1px solid #ccc;
            margin-bottom: 10px;
        }
        .debug-tab {
            padding: 5px 10px;
            cursor: pointer;
            border: 1px solid transparent;
            background: none;
        }
        .debug-tab.active {
            border: 1px solid #ccc;
            border-bottom-color: #f8f9fa;
            margin-bottom: -1px;
            background-color: #fff;
        }
        .debug-content {
            display: none;
        }
        .debug-content.active {
            display: block;
        }
    </style>
</head>
<body>
    <?php require $content; ?>

    <footer class="text-center text-muted small my-3">
        SysLog-WebServer <?php echo htmlspecialchars(getenv('APP_VERSION') ?: 'dev'); ?>
    </footer>

    <script src="https://code.jquery.com/jquery-3.5.1.slim.min.js" integrity="sha384-DfXdz2htPH0lsSSs5nCTpuj/zy4C+OGpamoFVy38MVBnE+IbbVYUew+OrCXaRkfj" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.5.2/dist/umd/popper.min.js" integrity="sha384-j6YxF8HVdS5uAU2vaLX5sDiXp4db1JZYdH3H+SAPwbiJwnhxvETA9cs06BM/kT+M" crossorigin="anonymous"></script>
    <script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/js/bootstrap.min.js" integrity="sha384-B4gt1jrGC7Jh4AgTPSdUtOBvfO8shuf57BaghqFfPlYxofvL8/KUEfYiJOMMV+rV" crossorigin="anonymous"></script>

    <?php if (defined('DEBUG_MODE') && DEBUG_MODE): ?>
    <button class="debug-panel-toggle" onclick="toggleDebugPanel()">Debug</button>
    <div class="debug-panel" id="debugPanel" style="display:none;">
        <h3>Debug Information</h3>

        <div class="debug-tabs">
            <button type="button" class="debug-tab active" onclick="showDebugTab('session')">Session</button>
            <button type="button" class="debug-tab" onclick="showDebugTab('request')">Request</button>
            <button type="button" class="debug-tab" onclick="showDebugTab('files')">Files</button>
            <button type="button" class="debug-tab" onclick="showDebugTab('server')">Server</button>
            <button type="button" class="debug-tab" onclick="showDebugTab('logs')">Debug Logs</button>
            <button type="button" class="debug-tab" onclick="showDebugTab('database')">Database</button>
        </div>

        <div id="session" class="debug-content active">
            <h4>Session Data</h4>
            <pre><?php echo htmlspecialchars(print_r($_SESSION, true)); ?></pre>
        </div>

        <div id="request" class="debug-content">
            <h4>Request Data</h4>
            <pre>Method: <?php echo htmlspecialchars($_SERVER['REQUEST_METHOD']); ?></pre>
            <pre>GET: <?php echo htmlspecialchars(print_r($_GET, true)); ?></pre>
            <pre>POST: <?php echo htmlspecialchars(print_r($_POST, true)); ?></pre>
        </div>

        <div id="files" class="debug-content">
            <h4>Files</h4>
            <pre><?php echo htmlspecialchars(print_r($_FILES, true)); ?></pre>
        </div>

        <div id="server" class="debug-content">
            <h4>Server</h4>
            <pre>PHP Version: <?php echo phpversion(); ?></pre>
            <pre>Document Root: <?php echo $_SERVER['DOCUMENT_ROOT']; ?></pre>
            <pre>Script: <?php echo $_SERVER['SCRIPT_FILENAME']; ?></pre>
        </div>

        <div id="logs" class="debug-content">
            <h4>Debug Logs</h4>
            <?php if (function_exists('get_debug_logs')): ?>
                <?php $logs = get_debug_logs(); ?>
                <?php if (empty($logs)): ?>
                    <p>No debug logs recorded</p>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <div style="margin-bottom: 10px; border-bottom: 1px solid #eee; padding-bottom: 5px;">
                            <strong><?php echo htmlspecialchars($log['timestamp']); ?> - <?php echo htmlspecialchars($log['message'] ?? 'Debug'); ?></strong>
                            <pre><?php echo htmlspecialchars(print_r($log['data'], true)); ?></pre>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php else: ?>
                <p>Debug log function not available</p>
            <?php endif; ?>
        </div>

        <div id="database" class="debug-content">
            <h4>Database Queries</h4>
            <?php if (class_exists('Database') && method_exists('Database', 'getQueryLog')): ?>
                <?php $queries = Database::getQueryLog(); ?>
                <?php if (empty($queries)): ?>
                    <p>No database queries recorded</p>
                <?php else: ?>
                    <?php foreach ($queries as $query): ?>
                        <div style="margin-bottom: 10px; border-bottom: 1px solid #eee; padding-bottom: 5px;">
                            <strong>Time: <?php echo $query['time'] ?? 'Unknown'; ?>ms</strong>
                            <pre><?php echo htmlspecialchars($query['query'] ?? 'Unknown query'); ?></pre>
                            <?php if (!empty($query['params'])): ?>
                                <strong>Parameters:</strong>
                                <pre><?php echo htmlspecialchars(print_r($query['params'], true)); ?></pre>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php else: ?>
                <p>Database query logging not available</p>
            <?php endif; ?>
        </div>
    </div>

    <script>
    function toggleDebugPanel() {
        var panel = document.getElementById('debugPanel');
        if (panel.style.display === 'none') {
            panel.style.display = 'block';
        } else {
            panel.style.display = 'none';
        }
    }

    function showDebugTab(tabId) {
        // Hide all content
        var contents = document.querySelectorAll('.debug-content');
        for (var i = 0; i < contents.length; i++) {
            contents[i].classList.remove('active');
        }

        // Deactivate all tabs
        var tabs = document.querySelectorAll('.debug-tab');
        for (var i = 0; i < tabs.length; i++) {
            tabs[i].classList.remove('active');
        }

        // Show selected content and activate tab
        document.getElementById(tabId).classList.add('active');
        document.querySelector('.debug-tab[onclick="showDebugTab(\''+tabId+'\')"').classList.add('active');
    }
    </script>
    <?php endif; ?>

    <script src="/assets/js/main.js"></script>
</body>
</html>
