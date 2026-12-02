<?php

/**
 * Fails when line coverage in a PHPUnit Clover report is below a minimum.
 *
 * Usage: php .github/scripts/check-coverage.php <clover.xml> <minimum-percent>
 */
if ($argc !== 3 || !is_numeric($argv[2])) {
    fwrite(STDERR, "Usage: php check-coverage.php <clover.xml> <minimum-percent>\n");
    exit(2);
}

[, $file, $minimum] = $argv;
$minimum = (float) $minimum;

$xml = is_readable($file) ? simplexml_load_file($file) : false;
if ($xml === false || !isset($xml->project->metrics)) {
    fwrite(STDERR, "::error::Cannot read a Clover report at {$file}\n");
    exit(2);
}

// In Clover, "statements" are the executable lines PHPUnit tracks.
$metrics = $xml->project->metrics;
$total = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];

if ($total === 0) {
    fwrite(STDERR, "::error::The Clover report has no executable lines\n");
    exit(1);
}

$percent = $covered / $total * 100;
$line = sprintf('Line coverage: %.2f%% (%d of %d lines). Minimum: %.2f%%.', $percent, $covered, $total, $minimum);
echo $line.PHP_EOL;

$summary = getenv('GITHUB_STEP_SUMMARY');
if (is_string($summary) && $summary !== '') {
    file_put_contents($summary, "### Coverage of src/\n\n{$line}\n", FILE_APPEND);
}

if ($percent < $minimum) {
    fwrite(STDERR, sprintf("::error::Line coverage %.2f%% is below the %.2f%% minimum\n", $percent, $minimum));
    exit(1);
}
