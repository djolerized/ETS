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

require __DIR__ . '/wp-stubs.php';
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
    $federal = T::call('calculate_federal_for_year', 2025, $gross, $fwh, $swh, $residency);
    $state = T::call('calculate_state_for_year', 2025, $state_name, $gross, $swh, $residency, $federal);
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
    return T::call('states_for_year', 2025);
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
 * difference is allowed AND the new value is exactly what the fix must produce;
 * null otherwise (then the value must equal the baseline).
 */
function ustc_baseline_allowed_change($code, $res, $g, $field, $exp, $got)
{
    // Idaho: sign of the result flipped from W - tax to tax - W.
    if ($code === 'ID' && $field === 'state_diff' && T::near($got[$field], -$exp[$field])) {
        return 'Idaho sign';
    }
    // Ohio: no 342 add-on when taxable income (G - 2400) is at most 26,050.
    if ($code === 'OH' && $g - 2400 <= 26050 && in_array($field, ['state_tax', 'state_diff'], true)
        && T::near($got[$field], $exp[$field] - 342)) {
        return 'Ohio 342 only above 26,050';
    }
    // Federal non-resident above 197,300 taxable: no baseline income reaches it
    // (see ustc_check_federal_nr_2025), so nothing is allowed here.
    return null;
}

/** 2025 federal non-resident now taxes income above 197,300 at 32/35/37%. */
function ustc_check_federal_nr_2025()
{
    // G 250,000, state W 7,500 -> taxable 242,500
    // 1,192.50 + 4,386 + 12,072.50 + 22,548 + 32% x 45,200 (14,464) = 54,663
    $f = T::call('calculate_federal_for_year', 2025, 250000, 0, 7500, 'nonresident');
    T::check('2025 federal NR G=250000 tax', T::near($f['tax'], 54663), 'got ' . $f['tax']);
    // Same as a resident with the same taxable income.
    $r = T::call('calculate_federal', 242500 + 15750, 0, 0, 'resident', ['std_deduction' => 15750]);
    T::check('2025 federal NR matches resident brackets', T::near($f['tax'], $r['tax']));
    // G 700,000, W 0 -> into 37%.
    $f = T::call('calculate_federal_for_year', 2025, 700000, 0, 0, 'nonresident');
    $expected = 1192.5 + 4386 + 12072.5 + 22548 + 0.32 * 53225 + 0.35 * 375825 + 0.37 * 73650;
    T::check('2025 federal NR G=700000 tax', T::near($f['tax'], $expected), 'got ' . $f['tax'] . ", expected $expected");
}

if (in_array('--record-baseline', $argv, true)) {
    ustc_record_baseline();
    exit(0);
}

/** Run one scenario through the same path as the frontend. */
function ustc_run($year, $state_name, $residency, $gross, $swh, $fwh)
{
    $federal = T::call('calculate_federal_for_year', $year, $gross, $fwh, $swh, $residency);
    $state = T::call('calculate_state_for_year', $year, $state_name, $gross, $swh, $residency, $federal);
    return ['federal' => $federal, 'state' => $state];
}

/** "refund 63" / "owe 160" as the result column would show it. */
function ustc_display($diff)
{
    $label = T::call('get_result_label', 'state', $diff);
    $amount = trim(str_replace('USD', '', strip_tags(T::call('format_result_message', $diff))));
    return (strpos($label, 'Refund') !== false ? 'refund ' : 'owe ') . str_replace(',', '', $amount);
}

function ustc_state_name($code)
{
    foreach (ustc_prop('states_info') as $st) {
        if ($st['code'] === $code) {
            return $st['name'];
        }
    }
    throw new RuntimeException("Unknown state $code");
}

/** Expected 2026 values from the task (residency null = check both). */
function ustc_check_expected_2026()
{
    $cases = [
        // [what, code, residency, G, state W, federal W, tax, Rez, display]
        ['state', 'NJ', null, 30000, 500, 0, 437.50, -62.50, 'refund 63'],
        ['state', 'OH', null, 20000, 300, 0, 0, -300, 'refund 300'],
        ['state', 'OH', null, 40000, 500, 0, 659.625, 159.625, 'owe 160'],
        ['state', 'MT', 'resident', 20000, 500, 0, 183.30, -316.70, 'refund 317'],
        ['state', 'MT', 'nonresident', 20000, 500, 0, 916.50, 416.50, 'owe 417'],
        ['state', 'UT', 'resident', 30000, 1000, 0, 515.952, -484.048, 'refund 484'],
        ['state', 'UT', 'nonresident', 30000, 1000, 0, 1335.00, 335.00, 'owe 335'],
        ['state', 'ID', 'resident', 30000, 600, 0, 491.717, -108.283, 'refund 108'],
        ['state', 'SC', 'resident', 50000, 1500, 0, 857.50, -642.50, 'refund 643'],
        ['state', 'SC', 'nonresident', 50000, 1500, 0, 1639.00, 139.00, 'owe 139'],
        ['state', 'AL', null, 30000, 1000, 0, 1246.25, 246.25, 'owe 246'],
        ['state', 'DE', 'nonresident', 8000, 100, 0, 0, -100, 'refund 100'],
        ['state', 'PA', null, 6500, 200, 0, 0, -200, 'refund 200'],
        ['state', 'PA', null, 10000, 300, 0, 307.00, 7.00, 'owe 7'],
        ['federal', null, 'resident', 30000, 0, 2000, 1420.00, -580.00, 'refund 580'],
        ['federal', null, 'nonresident', 30000, 500, 2000, 3292.00, 1292.00, 'owe 1292'],
    ];
    foreach ($cases as $c) {
        [$what, $code, $res, $g, $swh, $fwh, $tax, $diff, $display] = $c;
        foreach ($res === null ? ['resident', 'nonresident'] : [$res] as $r) {
            $name = $code === null ? 'Texas' : ustc_state_name($code);
            $out = ustc_run(2026, $name, $r, $g, $swh, $fwh)[$what];
            $label = "2026 expected $what " . ($code ?? '') . " $r G=$g";
            T::check("$label tax", T::near($out['tax'], $tax), 'got ' . $out['tax'] . ", expected $tax");
            T::check("$label Rez", T::near($out['tax_diff'], $diff), 'got ' . $out['tax_diff'] . ", expected $diff");
            $shown = ustc_display($out['tax_diff']);
            T::check("$label display", $shown === $display, "got '$shown', expected '$display'");
            T::check("$label breakdown", !empty($out['breakdown']));
        }
    }
}

/** Properties every 2026 result must have, for every state. */
function ustc_check_invariants_2026()
{
    $incomes = [0, 1, 5000, 9000, 9400, 10000, 15000, 16100, 26050, 30000, 60000, 120000, 300000, 1000000];
    foreach (ustc_prop('states_info') as $st) {
        foreach (['resident', 'nonresident'] as $r) {
            foreach ($incomes as $g) {
                $swh = $g * 0.03;
                $out = ustc_run(2026, $st['name'], $r, $g, $swh, $g * 0.08);
                $state = $out['state'];
                $label = "2026 {$st['code']} $r G=$g";
                T::check("$label not N/A", empty($state['na']));
                T::check("$label tax >= 0", $state['tax'] >= 0 && is_finite($state['tax']), 'tax ' . $state['tax']);
                T::check("$label Rez = tax - W", T::near($state['tax_diff'], $state['tax'] - $swh));
                T::check("$label breakdown", count($state['breakdown']) >= 2);
                T::check("$label federal tax >= 0", $out['federal']['tax'] >= 0);
            }
        }
    }
    // Tax grows with income (sanity on brackets), checked on a coarse grid.
    foreach (ustc_prop('states_info') as $st) {
        foreach (['resident', 'nonresident'] as $r) {
            $prev = -1;
            foreach ([50000, 100000, 200000, 400000, 800000] as $g) {
                $tax = ustc_run(2026, $st['name'], $r, $g, 0, 0)['state']['tax'];
                T::check("2026 {$st['code']} $r tax non-decreasing at G=$g", $tax >= $prev - 1e-9, "$prev -> $tax");
                $prev = $tax;
            }
        }
    }
}

/** 2025: states without 2025 rules show N/A; all others do not. */
function ustc_check_na_2025()
{
    foreach (ustc_prop('states_info') as $st) {
        $out = ustc_run(2025, $st['name'], 'resident', 30000, 900, 2400);
        $expect_na = in_array($st['code'], ['KS', 'NM', 'WV'], true);
        T::check("2025 {$st['code']} N/A = " . ($expect_na ? 'yes' : 'no'), !empty($out['state']['na']) === $expect_na);
    }
}

/** Saving the untouched 2026 admin forms must keep every default value. */
function ustc_check_settings_2026()
{
    $stringify = function ($v) use (&$stringify) {
        return is_array($v) ? array_map($stringify, $v) : (string) $v;
    };
    $defaults = T::call('defaults_states_2026');
    $clean = T::$obj->sanitize_state_settings_2026($stringify($defaults));
    T::check('2026 state settings survive a form round trip', $clean == $defaults);
    $fed = T::call('defaults_federal_2026');
    T::check('2026 federal settings survive a form round trip', T::$obj->sanitize_federal_settings_2026($stringify($fed)) == $fed);

    $labels = T::call('field_labels_2026');
    $col_labels = T::call('column_labels_2026');
    foreach ($defaults as $code => $fields) {
        foreach ($fields as $key => $value) {
            T::check("2026 admin label for $code.$key", isset($labels[$key]));
            if (is_array($value)) {
                foreach (array_keys($value[0]) as $col) {
                    T::check("2026 admin column label for $code.$key.$col", isset($col_labels[$col]));
                }
            }
        }
    }
    $meta = T::call('meta_2026');
    foreach (ustc_prop('states_info') as $st) {
        T::check("2026 defaults and meta for {$st['code']}", isset($defaults[$st['code']], $meta[$st['code']]));
    }
}

/** Boundaries worked out by hand from the 2026 spec. */
function ustc_check_edges_2026()
{
    $cases = [
        // [code, residency, G, state W, expected state tax]
        ['ID', 'resident', 20000, 300, 0],             // taxable 0: no tax, no building fund
        ['ID', 'resident', 20911, 300, 0],             // 20911 - 16100 - 4811 = 0
        ['MD', 'resident', 16099.99, 100, 0],          // G < 16100: full refund
        ['MD', 'resident', 16100, 100, 616.0],         // 401.125 state + 214.875 local
        ['OH', 'resident', 28450, 100, 0],             // taxable exactly 26050: no tax
        ['OH', 'resident', 28450.01, 100, 342.000275], // just above: 342 + 2.75% x 0.01
        ['VA', 'resident', 15600, 100, 0],             // 166 - 300 credit, floored
        ['VA', 'nonresident', 15600, 100, 303.5],      // 603.5 - 300
        ['VA', 'nonresident', 15600.01, 100, 603.5005],// above the limit: no credit
        ['NY', 'resident', 10000, 100, 13.0],          // 78 - 65
        ['NY', 'resident', 10000.01, 100, 28.00039],   // 78.00039 - 50
        ['KY', 'resident', 19010, 100, 0],             // taxable 15650: 100% credit
        ['KY', 'resident', 19010.01, 100, 109.55007],  // 80% credit
        ['KY', 'resident', 24225.01, 100, 730.27535],  // taxable 20865.01: no credit
        ['CT', 'resident', 15000, 100, 0],             // full refund at threshold
        ['NJ', 'resident', 10000, 100, 0],             // full refund at threshold
        ['NJ', 'resident', 10500, 100, 133.0],         // 9500 x 1.4% (no second threshold any more)
        ['DE', 'resident', 9400, 100, 0],              // resident threshold
        ['DE', 'nonresident', 9400, 100, 0.85],        // no threshold for NR: taxable 6150 -> 66 + 44.85 - 110
        ['DE', 'nonresident', 12000, 100, 102.25],     // taxable 8750: 66 + 146.25 - 110
        ['PA', 'resident', 6500.01, 100, 199.550307],  // above threshold: whole G x 3.07%
        ['UT', 'resident', 10000, 100, 0],             // 445 - 966 credit, floored
        ['UT', 'resident', 100000, 100, 4450],         // credit fully phased out
        ['MT', 'nonresident', 400, 500, 0],            // G - W below 0: floored
        ['SC', 'resident', 45000, 100, 597.0],         // taxable 30000: 5.21% x 30000 - 966
        ['SC', 'resident', 44999.99, 100, 596.9998],   // just below the switch: 1.99% x 29999.99
        ['AL', 'resident', 25999.99, 100, 1034.9995],  // full 3000 deduction: taxable 21499.99
        ['AL', 'resident', 26000, 100, 1036.25],       // first step: deduction 2975, taxable 21525
        ['AL', 'resident', 40000, 100, 1760.0],        // minimum 2500: taxable 36000
        ['AR', 'resident', 10000, 100, 0],             // taxable 0 after 15083
        ['GE', 'nonresident', 30000, 100, 748.5],      // no G - W, no credit any more
        ['CO', 'nonresident', 30000, 100, 1320.0],     // 4.4% of G
        ['HI', 'nonresident', 30000, 100, 657.984],    // NR gets the standard deduction too: taxable 20856
        ['ND', 'nonresident', 70000, 100, 105.7875],   // G - 16100 = 53900; 1.95% x 5425
        ['IA', 'nonresident', 1000, 100, 0],           // 38 - 40 floored
        ['MA', 'resident', 8200, 100, 0],              // full refund up to 8000; taxable 0 to 8400
        ['WV', 'resident', 30000, 100, 727.3],         // taxable 28000: 211 + 421.5 + 94.8
    ];
    foreach ($cases as [$code, $res, $g, $swh, $tax]) {
        $out = ustc_run(2026, ustc_state_name($code), $res, $g, $swh, 0)['state'];
        T::check("2026 edge $code $res G=$g tax", T::near($out['tax'], $tax, 1e-6), 'got ' . $out['tax'] . ", expected $tax");
    }
}

/** Display rounding: whole dollars, half up on the absolute value. */
function ustc_check_rounding()
{
    $cases = [[0.01, 0], [0.49, 0], [0.5, 1], [0.99, 1], [-0.49, 0], [-0.5, 1], [62.5, 63], [-62.5, 63],
        [484.048, 484], [-316.7, 317], [159.625, 160], [0.29 + 0.21, 1], [1299.4999, 1299], [1292, 1292]];
    foreach ($cases as [$value, $expected]) {
        $got = T::call('display_amount', $value);
        T::check("display amount of $value", (float) $got === (float) $expected, "got $got, expected $expected");
    }
}

/**
 * Render a page with given request data; PHP notices/warnings count as failures.
 * Returns the HTML.
 */
function ustc_render($label, callable $fn, $get = [], $post = [])
{
    $_GET = $get;
    $_POST = $post;
    $_SERVER['REQUEST_METHOD'] = empty($post) ? 'GET' : 'POST';
    $problems = [];
    set_error_handler(function ($no, $msg, $file, $line) use (&$problems) {
        $problems[] = "$msg at line $line";
        return true;
    });
    ob_start();
    try {
        $ret = $fn();
        if (is_string($ret)) {
            echo $ret;
        }
    } catch (Throwable $e) {
        $problems[] = get_class($e) . ': ' . $e->getMessage();
    }
    $html = ob_get_clean();
    restore_error_handler();
    T::check("render $label without PHP errors", empty($problems), implode('; ', array_slice($problems, 0, 3)));
    $_GET = $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    return $html;
}

function ustc_check_rendering()
{
    $o = T::$obj;
    foreach ([2025, 2026] as $year) {
        foreach (['federal', 'states', 'control'] as $tab) {
            $html = ustc_render("admin $year/$tab", [$o, 'render_admin_page'], ['year' => $year, 'tab' => $tab]);
            T::check("admin $year/$tab shows year switch", strpos($html, 'Tax year 2025') !== false && strpos($html, 'Tax year 2026') !== false);
        }
    }
    $html = ustc_render('admin 2026 states', [$o, 'render_admin_page'], ['year' => 2026, 'tab' => 'states', 'state_tab' => 'AL']);
    T::check('admin 2026 has AL sliding deduction field', strpos($html, 'name="us_tax_calculator_states_2026[AL][al_std_max]"') !== false);
    T::check('admin 2026 has NY credit table', strpos($html, 'name="us_tax_calculator_states_2026[NY][ny_credit_table][0][gross_up_to]"') !== false);
    T::check('admin 2026 lists Kansas', strpos($html, 'ustc-tab-2026-KS') !== false);
    T::check('admin 2026 uses the 2026 settings group', strpos($html, 'value="ustc2025_state_2026_group"') !== false);
    $html = ustc_render('admin 2026 federal', [$o, 'render_admin_page'], ['year' => 2026, 'tab' => 'federal']);
    T::check('admin 2026 federal brackets editable', strpos($html, 'name="ustc2026_federal_settings[brackets][6][rate]"') !== false);
    $html = ustc_render('admin 2025 states', [$o, 'render_admin_page'], ['year' => 2025, 'tab' => 'states']);
    T::check('admin 2025 states do not list Kansas', strpos($html, 'ustc-tab-KS') === false);
    T::check('admin 2025 uses the original option', strpos($html, 'name="us_tax_calculator_states_2025[AL]') !== false);
    T::check('admin 2025 Oregon shows its own fields', strpos($html, 'name="us_tax_calculator_states_2025[OR][or_resident_deduction]" value="2835"') !== false
        && strpos($html, 'name="us_tax_calculator_states_2025[OR][or_personal_exemption]" value="256"') !== false);

    // Saving the 2025 form keeps Oregon's fields, and the calculation uses the saved values.
    $saved = T::$obj->sanitize_state_settings(['OR' => ['or_resident_deduction' => '3000', 'or_personal_exemption' => '300']]);
    T::check('2025 Oregon fields survive a save', $saved['OR']['or_resident_deduction'] === 3000.0 && $saved['OR']['or_personal_exemption'] === 300.0);
    $GLOBALS['ustc_test_options']['us_tax_calculator_states_2025'] = $saved;
    $with_saved = ustc_run(2025, 'Oregon', 'resident', 60000, 1800, 4800)['state']['breakdown'];
    unset($GLOBALS['ustc_test_options']['us_tax_calculator_states_2025']);
    T::check('2025 Oregon uses saved deduction', strpos(implode("\n", $with_saved), 'OR resident deduction (3,000.00)') !== false);

    // Frontend: default year 2026 selected; N/A for a 2026-only state in 2025.
    $html = ustc_render('shortcode empty', function () use ($o) { return $o->render_shortcode([]); });
    T::check('shortcode defaults to 2026', strpos($html, '<option value="2026" selected="selected">') !== false);
    T::check('shortcode has tax year select', strpos($html, 'name="TaxYear" required') !== false);

    $post = ['ustc_calculate' => '1', 'ustc_instance' => 'live', 'TaxYear' => '2025', 'GrossIncome' => '30000', 'FederalWithholding' => '2000', 'StateWithholding' => '500', 'state' => 'Kansas'];
    $html = ustc_render('shortcode 2025 Kansas', function () use ($o) { return $o->render_shortcode([]); }, [], $post);
    T::check('shortcode 2025 Kansas shows N/A', substr_count($html, 'N/A') === 2, $html);

    $post['TaxYear'] = '2026';
    $post['state'] = 'New Jersey';
    $html = ustc_render('shortcode 2026 NJ', function () use ($o) { return $o->render_shortcode([]); }, [], $post);
    T::check('shortcode 2026 NJ shows refund 63', substr_count($html, '63 USD') === 2, $html);

    // A submission from another edition's form is ignored.
    $post['ustc_instance'] = 'test';
    $html = ustc_render('shortcode other edition', function () use ($o) { return $o->render_shortcode([]); }, [], $post);
    T::check('shortcode ignores the other edition\'s submission', strpos($html, 'ustc2025-results') === false);

    // A form from the old plugin has no instance field: the live edition still handles it.
    unset($post['ustc_instance'], $post['TaxYear']);
    $html = ustc_render('shortcode without year', function () use ($o) { return $o->render_shortcode([]); }, [], $post);
    T::check('shortcode without year uses 2026', strpos($html, 'ustc2025-results') !== false && substr_count($html, '63 USD') === 2);

    $post = ['ustc_control_year' => '2026', 'ustc_control_gross' => '30000', 'ustc_control_fwh' => '2000', 'ustc_control_swh' => '1000', 'ustc_control_state' => 'Alabama', 'ustc_control_residency' => 'resident'];
    $html = ustc_render('control tool 2026', [$o, 'render_admin_page'], ['tab' => 'control'], $post);
    T::check('control tool 2026 Alabama result', strpos($html, '1,246.25') !== false && strpos($html, '246 USD') !== false);
}

if (!in_array('--no-run', $argv, true)) {
    ustc_check_baseline();
    ustc_check_federal_nr_2025();
    ustc_check_na_2025();
    ustc_check_settings_2026();
    ustc_check_expected_2026();
    ustc_check_invariants_2026();
    ustc_check_edges_2026();
    ustc_check_rounding();
    ustc_check_rendering();

    echo sprintf("\n%d passed, %d failed\n", T::$passes, T::$failures);
    exit(T::$failures > 0 ? 1 : 0);
}
