<?php $date = fn($t) => $t ? date('Y-m-d H:i', $t) . ' (' . max(0, (int)floor(($t - time()) / 86400)) . ' days left)' : 'unknown'; ?>
<div class="container mt-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2>TLS Certificate</h2>
        <a href="/" class="btn btn-secondary btn-sm">Back to Dashboard</a>
    </div>

    <?php if (!$tls['available']): ?>
        <div class="alert alert-warning">No certificate found. Recreate the containers so that
            <code>syslog-server</code> and the web container share the public certificate volume.</div>
    <?php else: ?>
        <p>For devices that send logs over TLS. Port 514 is not encrypted and needs no certificate.</p>
        <table class="table table-bordered">
            <tr><th class="w-25">Port</th><td><?= (int)$tls['port'] ?> (TCP, TLS)</td></tr>
            <tr><th>Names the server certificate covers</th>
                <td><?php foreach ($tls['names'] as $name): ?><code class="mr-3"><?= htmlspecialchars($name) ?></code><?php endforeach; ?>
                    <div class="small text-muted">To add names or IP addresses, set <code>SYSLOG_TLS_NAMES</code> in <code>.env</code>, comma separated (for example <code>logs.example.lan,192.168.1.50</code>), and recreate the containers.</div></td></tr>
            <tr><th>Server certificate expires</th><td><?= htmlspecialchars($date($tls['serverExpires'])) ?></td></tr>
            <tr><th>CA certificate expires</th><td><?= htmlspecialchars($date($tls['caExpires'])) ?></td></tr>
            <tr><th>CA fingerprint (SHA-256)</th>
                <td><code class="text-break"><?= htmlspecialchars($tls['caFingerprint'] ?? 'unknown') ?></code></td></tr>
        </table>

        <?php foreach (['ca' => ['Download CA certificate', 'btn-primary', 'Install this on your devices. Usually all they need.'],
                        'server' => ['Server certificate', 'btn-outline-secondary', 'The server certificate alone.'],
                        'fullchain' => ['Server + CA', 'btn-outline-secondary', 'Both in one file.']] as $type => [$label, $class, $help]): ?>
            <?php if (in_array($type, $tls['available'], true)): ?>
                <div class="mb-2">
                    <a href="/?action=tls_download&amp;file=<?= $type ?>" class="btn btn-sm <?= $class ?> mr-2"><?= $label ?></a>
                    <span class="small text-muted"><?= $help ?></span>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
        <p class="small text-muted mt-3">These files are public and contain no private key. This page is served over
            plain HTTP: on a network you do not trust, compare the fingerprint with the one on the server.</p>
    <?php endif; ?>
</div>
