<?php
/**
 * Loads two plugin files in one PHP process, as WordPress does when both are
 * active, and checks they do not collide.
 *
 * Usage: php tests/coexist.php LIVE_PLUGIN_FILE TEST_EDITION_FILE
 *   e.g. the old live plugin:  git show 9702168:us-tax-calculator-2025.php > old.php
 *        php tests/coexist.php old.php dist/us-tax-calculator-test/us-tax-calculator-test.php
 */
error_reporting(E_ALL);
set_error_handler(function ($no, $msg, $file, $line) {
    throw new ErrorException($msg, 0, $no, $file, $line);
});

require __DIR__ . '/wp-stubs.php';

[, $live_file, $test_file] = $argv + [null, null, null];
if (!$live_file || !$test_file) {
    fwrite(STDERR, "Usage: php tests/coexist.php LIVE_PLUGIN_FILE TEST_EDITION_FILE\n");
    exit(2);
}

$fail = 0;
$check = function ($label, $ok) use (&$fail) {
    echo ($ok ? 'ok    ' : 'FAIL  ') . $label . "\n";
    $fail += $ok ? 0 : 1;
};

// The client's saved live settings (a changed value to see the copy happen).
$GLOBALS['ustc_test_options']['ustc2025_federal_settings'] = ['std_deduction' => 15000];
$GLOBALS['ustc_test_options']['us_tax_calculator_states_2025'] = ['CA' => ['state_deduction' => 1234]];

require $live_file;
require $test_file;
$check('both plugin files load in one process', class_exists('USTaxCalculator2025') && class_exists('USTaxCalculatorTestEdition'));

$codes = $GLOBALS['ustc_test_shortcodes'];
$check('live shortcode registered once', isset($codes['us_tax_calculator_2025']) && count($codes['us_tax_calculator_2025']) === 1);
$check('test shortcode registered once', isset($codes['us_tax_calculator_test']) && count($codes['us_tax_calculator_test']) === 1);

foreach ($GLOBALS['ustc_test_actions']['admin_menu'] as $cb) {
    $cb();
}
foreach ($GLOBALS['ustc_test_actions']['admin_init'] as $cb) {
    $cb();
}
$menus = $GLOBALS['ustc_test_menus'];
$check('admin menu slugs differ (' . implode(', ', $menus) . ')', count($menus) === 2 && count(array_unique($menus)) === 2);
$settings = $GLOBALS['ustc_test_settings'];
$check('no option registered twice', count($settings) === count(array_unique($settings)));
$test_options = array_filter($settings, function ($o) { return strpos($o, 'ustc_test_') === 0; });
$check('test edition registers only ustc_test_* options', count($test_options) === 4);

// First run of the test edition copies the live 2025 settings.
foreach ($GLOBALS['ustc_test_actions']['init'] as $cb) {
    $cb();
}
$opts = $GLOBALS['ustc_test_options'];
$check('live 2025 federal settings copied to test', ($opts['ustc_test_federal_settings_2025'] ?? null) === ['std_deduction' => 15000]);
$check('live 2025 state settings copied to test', ($opts['ustc_test_states_2025'] ?? null) === ['CA' => ['state_deduction' => 1234]]);

// Changing the test copy leaves the live option alone, and a second init does not overwrite it.
$GLOBALS['ustc_test_options']['ustc_test_federal_settings_2025'] = ['std_deduction' => 1];
foreach ($GLOBALS['ustc_test_actions']['init'] as $cb) {
    $cb();
}
$check('test settings kept on later runs', $GLOBALS['ustc_test_options']['ustc_test_federal_settings_2025'] === ['std_deduction' => 1]);
$check('live settings untouched', $GLOBALS['ustc_test_options']['ustc2025_federal_settings'] === ['std_deduction' => 15000]);

// Both shortcodes render on one page; a test-form submission is computed by the test edition.
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['ustc_calculate' => '1', 'ustc_instance' => 'test', 'TaxYear' => '2026', 'GrossIncome' => '30000',
    'FederalWithholding' => '2000', 'StateWithholding' => '500', 'state' => 'New Jersey'];
$test_html = call_user_func($codes['us_tax_calculator_test'][0], []);
$check('test edition shows 2026 NJ result (refund 63)', substr_count($test_html, '63 USD') === 2);
ob_start();
$live_html = call_user_func($codes['us_tax_calculator_2025'][0], []);
ob_end_clean();
$check('live shortcode renders on the same request', strpos($live_html, 'ustc2025-wrapper') !== false);

echo $fail === 0 ? "\nAll coexistence checks passed\n" : "\n$fail coexistence checks failed\n";
exit($fail === 0 ? 0 : 1);
