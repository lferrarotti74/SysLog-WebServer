<?php
/**
 * Merges what coverage-prepend.php recorded into one Clover report, on standard output.
 * Arguments: the folder of recordings, the web root they were made in, the same folder in the source.
 */
[, $recordings, $webRoot, $sources] = $argv;

$files = [];
foreach (glob("$recordings/*.json") as $recording) {
    foreach (json_decode(file_get_contents($recording), true) as $file => $lines) {
        foreach ($lines as $line => $state) {
            // pcov: a positive number for a line that ran, -1 for one that did not
            $files[$file][$line] = ($files[$file][$line] ?? false) || $state > 0;
        }
    }
}

$xml = new XMLWriter();
$xml->openMemory();
$xml->setIndent(true);
$xml->startDocument('1.0', 'UTF-8');
$xml->startElement('coverage');
$xml->startElement('project');
ksort($files);
foreach ($files as $file => $lines) {
    if (!str_starts_with($file, "$webRoot/")) {
        continue;
    }
    $xml->startElement('file');
    $xml->writeAttribute('name', $sources . substr($file, strlen($webRoot)));
    ksort($lines);
    foreach ($lines as $line => $ran) {
        $xml->startElement('line');
        $xml->writeAttribute('num', (string)$line);
        $xml->writeAttribute('type', 'stmt');
        $xml->writeAttribute('count', $ran ? '1' : '0');
        $xml->endElement();
    }
    $xml->endElement();
}
$xml->endElement();
$xml->endElement();
echo $xml->outputMemory();
