<?php
/**
 * Build the TEST edition of the plugin from us-tax-calculator-2025.php.
 *
 * The test edition is the same code with a different class name and
 * edition config, so it can be installed and activated next to the live
 * plugin (old or new) without sharing anything:
 *   - shortcode   [us_tax_calculator_test]
 *   - admin menu  "US Tax Calculator TEST" (slug ustc-test)
 *   - options     ustc_test_* (2025 options are copied from the live plugin on first run)
 *
 * Usage: php tools/build-test-edition.php
 * Output: dist/us-tax-calculator-test/us-tax-calculator-test.php
 *         dist/us-tax-calculator-test.zip (when the zip extension is available)
 */

$root = dirname(__DIR__);
$source = file_get_contents($root . '/us-tax-calculator-2025.php');

$replacements = [
    ' * Plugin Name: US Tax Calculator 2025' => ' * Plugin Name: US Tax Calculator TEST (2025/2026)',
    ' * Description: Provides a shortcode [us_tax_calculator_2025] to calculate' => ' * Description: TEST EDITION for comparing with the live plugin. Shortcode [us_tax_calculator_test]; its own settings. Calculates',
    "class USTaxCalculator2025\n" => "class USTaxCalculatorTestEdition\n",
    "new USTaxCalculator2025();" => "new USTaxCalculatorTestEdition(['edition' => 'test']);",
];

$out = str_replace("\r\n", "\n", $source);
foreach ($replacements as $from => $to) {
    $count = substr_count($out, $from);
    if ($count !== 1) {
        fwrite(STDERR, "Expected exactly one occurrence of: $from (found $count)\n");
        exit(1);
    }
    $out = str_replace($from, $to, $out);
}
if (strpos($out, 'USTaxCalculator2025') !== false) {
    fwrite(STDERR, "The live class name is still referenced in the test edition.\n");
    exit(1);
}

$dir = $root . '/dist/us-tax-calculator-test';
if (!is_dir($dir) && !mkdir($dir, 0777, true)) {
    fwrite(STDERR, "Cannot create $dir\n");
    exit(1);
}
$file = $dir . '/us-tax-calculator-test.php';
file_put_contents($file, $out);
echo "Wrote dist/us-tax-calculator-test/us-tax-calculator-test.php\n";

if (class_exists('ZipArchive')) {
    $zip_path = $root . '/dist/us-tax-calculator-test.zip';
    @unlink($zip_path);
    $zip = new ZipArchive();
    $zip->open($zip_path, ZipArchive::CREATE);
    $zip->addFile($file, 'us-tax-calculator-test/us-tax-calculator-test.php');
    $zip->close();
    echo "Wrote dist/us-tax-calculator-test.zip\n";
} else {
    echo "PHP zip extension not available: zip the folder dist/us-tax-calculator-test yourself.\n";
}
