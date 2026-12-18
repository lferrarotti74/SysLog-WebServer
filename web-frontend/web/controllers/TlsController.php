<?php

/**
 * Shows and serves the PUBLIC certificates of syslog over TLS (port 1514).
 * syslog-server publishes them in a volume of their own: no private key is ever there.
 */
class TlsController {
    const DIR = '/syslog-public';
    const PORT = 1514;
    const FILES = [
        'ca'        => ['ca.pem', 'syslog-ca.pem'],
        'server'    => ['server.pem', 'syslog-server.pem'],
        'fullchain' => ['fullchain.pem', 'syslog-fullchain.pem'],
    ];

    /** Certificate blocks of a published file; anything else (such as a key) is dropped */
    private function read($type) {
        $path = self::DIR . '/' . self::FILES[$type][0];
        $text = is_readable($path) ? file_get_contents($path) : '';
        preg_match_all('/-----BEGIN CERTIFICATE-----[A-Za-z0-9+\/=\s]+-----END CERTIFICATE-----/', $text, $m);
        return $m[0] ? implode("\n", $m[0]) . "\n" : '';
    }

    public function info() {
        $info = ['port' => self::PORT, 'available' => [], 'names' => [],
                 'serverExpires' => null, 'caExpires' => null, 'caFingerprint' => null];
        foreach (array_keys(self::FILES) as $type) {
            if ($this->read($type) !== '') {
                $info['available'][] = $type;
            }
        }
        if ($server = openssl_x509_parse($this->read('server'))) {
            $san = $server['extensions']['subjectAltName'] ?? '';
            foreach (array_filter(array_map('trim', explode(',', $san))) as $name) {
                $info['names'][] = preg_replace('/^(DNS|IP Address):/', '', $name);
            }
            $info['names'] = array_values(array_unique($info['names']));
            $info['serverExpires'] = $server['validTo_time_t'];
        }
        if ($ca = openssl_x509_parse($this->read('ca'))) {
            $info['caExpires'] = $ca['validTo_time_t'];
            $print = openssl_x509_fingerprint($this->read('ca'), 'sha256');
            $info['caFingerprint'] = strtoupper(implode(':', str_split($print, 2)));
        }
        return $info;
    }

    public function download($type) {
        $pem = isset(self::FILES[$type]) ? $this->read($type) : '';
        if ($pem === '') {
            http_response_code(404);
            exit('Certificate not available');
        }
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/x-pem-file');
        header('Content-Disposition: attachment; filename="' . self::FILES[$type][1] . '"');
        header('Content-Length: ' . strlen($pem));
        header('X-Content-Type-Options: nosniff');
        echo $pem;
        exit;
    }
}
