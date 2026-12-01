<?php
/**
 * Print one calculation with its breakdown, as the admin Control tool would.
 * Usage: php tests/show.php YEAR "State name" resident|nonresident GROSS STATE_W FEDERAL_W
 */
$argv_saved = $argv;
$argv = ['run.php', '--no-run'];
require __DIR__ . '/run.php';

[, $year, $state, $res, $g, $swh, $fwh] = $argv_saved + [null, 2026, 'Alabama', 'resident', 30000, 1000, 2000];
$out = ustc_run((int) $year, $state, $res, (float) $g, (float) $swh, (float) $fwh);
foreach (['federal', 'state'] as $part) {
    echo strtoupper($part) . "\n";
    foreach ($out[$part]['breakdown'] as $line) {
        echo "  - $line\n";
    }
    echo sprintf("  tax = %s, Rez = %s, shown: %s\n\n", $out[$part]['tax'], $out[$part]['tax_diff'],
        !empty($out[$part]['na']) ? 'N/A' : ustc_display($out[$part]['tax_diff']));
}
