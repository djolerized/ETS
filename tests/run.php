<?php
/**
 * CLI test runner for the US Tax Calculator plugin.
 *
 * Usage:
 *   php tests/run.php                    run all checks
 *   php tests/run.php --record-baseline  (re)write tests/baseline-2025.json from the current code
 *
 * Stubs the handful of WordPress functions the class touches and calls the
 * private calculation methods through reflection.
 */

ini_set('serialize_precision', '-1');
error_reporting(E_ALL);

define('ABSPATH', __DIR__ . '/');

$GLOBALS['ustc_test_options'] = [];

function __($text, $domain = null) { return $text; }
function esc_html__($text, $domain = null) { return $text; }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_attr__($text, $domain = null) { return $text; }
function esc_url($url) { return $url; }
function wp_kses_post($html) { return $html; }
function sanitize_text_field($s) { return trim(strip_tags((string) $s)); }
function add_shortcode($tag, $cb) {}
function add_action($hook, $cb, $prio = 10, $args = 1) {}
function get_option($name, $default = false) {
    return array_key_exists($name, $GLOBALS['ustc_test_options']) ? $GLOBALS['ustc_test_options'][$name] : $default;
}
function wp_parse_args($args, $defaults = []) { return array_merge($defaults, (array) $args); }
function selected($a, $b, $echo = true) { return (string) $a === (string) $b ? ' selected="selected"' : ''; }

require __DIR__ . '/../us-tax-calculator-2025.php';

final class T
{
    public static $obj;
    public static $failures = 0;
    public static $passes = 0;

    public static function call($method, ...$args)
    {
        $m = new ReflectionMethod(self::$obj, $method);
        return $m->invokeArgs(self::$obj, $args);
    }

    public static function check($label, $ok, $detail = '')
    {
        if ($ok) {
            self::$passes++;
        } else {
            self::$failures++;
            echo "FAIL  $label" . ($detail !== '' ? "  -> $detail" : '') . "\n";
        }
    }

    public static function near($a, $b, $eps = 1e-6)
    {
        return abs((float) $a - (float) $b) < $eps;
    }
}

T::$obj = new USTaxCalculator2025();

/** Prop accessor for private properties. */
function ustc_prop($name)
{
    $p = new ReflectionProperty(T::$obj, $name);
    return $p->getValue(T::$obj);
}

/**
 * Run one 2025 scenario the same way render_shortcode() does.
 * Returns [federal_tax, federal_diff, state_tax, state_diff, state_na].
 */
function ustc_run_2025($state_name, $gross, $residency)
{
    $fwh = round($gross * 0.08, 2);
    $swh = round($gross * 0.03, 2);
    $fed_settings = T::call('get_federal_settings');
    $state_settings = T::call('get_state_settings');
    $federal = T::call('calculate_federal', $gross, $fwh, $swh, $residency, $fed_settings);
    $selected = T::call('get_state_settings_by_name', $state_name, $state_settings);
    $state = T::call('calculate_state', $state_name, $gross, $swh, $residency, $selected, $federal);
    return [
        'federal_tax' => $federal['tax'],
        'federal_diff' => $federal['tax_diff'],
        'state_tax' => $state['tax'] ?? null,
        'state_diff' => $state['tax_diff'] ?? null,
        'state_na' => !empty($state['na']),
    ];
}

const USTC_BASELINE_INCOMES = [5000, 9000, 12000, 20000, 30000, 60000, 120000];
const USTC_BASELINE_FILE = __DIR__ . '/baseline-2025.json';

/** States that existed in 2025 (the baseline's own state list is authoritative). */
function ustc_baseline_states()
{
    return array_map(function ($s) { return $s; }, ustc_prop('states_info'));
}

function ustc_record_baseline()
{
    $out = [];
    foreach (ustc_baseline_states() as $st) {
        foreach (['resident', 'nonresident'] as $res) {
            foreach (USTC_BASELINE_INCOMES as $g) {
                $out[$st['code'] . '|' . $res . '|' . $g] = ['state' => $st['name']] + ustc_run_2025($st['name'], $g, $res);
            }
        }
    }
    file_put_contents(USTC_BASELINE_FILE, json_encode($out, JSON_PRETTY_PRINT) . "\n");
    echo 'Recorded ' . count($out) . " baseline rows to tests/baseline-2025.json\n";
}

function ustc_check_baseline()
{
    $base = json_decode(file_get_contents(USTC_BASELINE_FILE), true);
    foreach ($base as $key => $exp) {
        [$code, $res, $g] = explode('|', $key);
        $got = ustc_run_2025($exp['state'], (float) $g, $res);
        foreach (['federal_tax', 'federal_diff', 'state_tax', 'state_diff'] as $f) {
            $allowed = ustc_baseline_allowed_change($code, $res, (float) $g, $f, $exp, $got);
            if ($allowed !== null) {
                T::check("2025 $key $f (allowed change: $allowed)", true);
                continue;
            }
            $same = ($exp[$f] === null || $got[$f] === null) ? $exp[$f] === $got[$f] : (float) $exp[$f] === (float) $got[$f];
            T::check("2025 $key $f", $same, 'baseline ' . var_export($exp[$f], true) . ', now ' . var_export($got[$f], true));
        }
    }
}

/**
 * The only 2025 differences the task allows. Returns a reason string when the
 * difference is allowed (and the new value is what the fix should produce), null otherwise.
 * Filled in together with the 2025 fixes.
 */
function ustc_baseline_allowed_change($code, $res, $g, $field, $exp, $got)
{
    return null;
}

if (in_array('--record-baseline', $argv, true)) {
    ustc_record_baseline();
    exit(0);
}

ustc_check_baseline();

echo sprintf("\n%d passed, %d failed\n", T::$passes, T::$failures);
exit(T::$failures > 0 ? 1 : 0);
