<?php
/**
 * Merges what coverage-prepend.php recorded into one Clover report, on standard output.
 * Arguments: the folder of recordings, the web root they were made in, the same folder in the source.
 * PHPUnit's own library writes it, so both reports agree on which lines can run at all.
 */
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\Report\Clover;

require dirname(__DIR__) . '/vendor/autoload.php';

[, $recordings, $webRoot, $sources] = $argv;

$lines = [];
foreach (glob("$recordings/*.json") as $recording) {
    foreach (json_decode(file_get_contents($recording), true) as $file => $states) {
        if (!str_starts_with($file, "$webRoot/")) {
            continue;
        }
        $source = $sources . substr($file, strlen($webRoot));
        // The same files as in phpunit.xml: no views, and only what exists in the source
        if (str_starts_with($source, "$sources/views/") || !is_file($source)) {
            continue;
        }
        foreach ($states as $line => $state) {
            // pcov: a positive number for a line that ran, -1 for one that did not
            $lines[$source][$line] = max($lines[$source][$line] ?? -1, $state > 0 ? 1 : -1);
        }
    }
}

$filter = new Filter();
$filter->includeFiles(array_keys($lines));
$coverage = new CodeCoverage((new Selector())->forLineCoverage($filter), $filter);
$coverage->append(RawCodeCoverageData::fromLineCoverage($lines), 'smoke-test');
echo (new Clover())->process($coverage->getReport());
