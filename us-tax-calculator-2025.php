<?php
/**
 * Plugin Name: US Tax Calculator 2025
 * Description: Provides a shortcode [us_tax_calculator_2025] to calculate federal and state tax outcomes for resident and non-resident scenarios for tax years 2025 and 2026.
 * Version: 2.0.0
 * Author: OpenAI ChatGPT
 */

if (!defined('ABSPATH')) {
    exit;
}

class USTaxCalculator2025
{
    const YEARS = [2025, 2026];
    const DEFAULT_YEAR = 2026;

    // 2025 options keep their original names (the client has saved values in them).
    private $option_federal = 'ustc2025_federal_settings';
    private $option_state = 'us_tax_calculator_states_2025';
    private $option_federal_2026 = 'ustc2026_federal_settings';
    private $option_state_2026 = 'us_tax_calculator_states_2026';

    // Edition-specific names. The "test" edition (built by tools/build-test-edition.php)
    // uses its own names so it can run next to the live plugin without sharing anything.
    private $edition = 'live';
    private $shortcode_tag = 'us_tax_calculator_2025';
    private $menu_slug = 'ustc2025';
    private $menu_title = 'US Tax Calculator 2025';
    private $group_prefix = 'ustc2025';
    private $asset_prefix = 'ustc2025';

    // States with no 2025 rules: shown as N/A when 2025 is selected.
    private $states_new_in_2026 = ['KS', 'NM', 'WV'];

    private $states_info = [
        ['code' => 'AL', 'name' => 'Alabama'],
        ['code' => 'AK', 'name' => 'Alaska'],
        ['code' => 'AR', 'name' => 'Arkansas'],
        ['code' => 'AZ', 'name' => 'Arizona'],
        ['code' => 'CA', 'name' => 'California'],
        ['code' => 'CO', 'name' => 'Colorado'],
        ['code' => 'CT', 'name' => 'Connecticut'],
        ['code' => 'DC', 'name' => 'District of Columbia'],
        ['code' => 'DE', 'name' => 'Delaware'],
        ['code' => 'FL', 'name' => 'Florida'],
        ['code' => 'GE', 'name' => 'Georgia'],
        ['code' => 'HI', 'name' => 'Hawaii'],
        ['code' => 'IA', 'name' => 'Iowa'],
        ['code' => 'ID', 'name' => 'Idaho'],
        ['code' => 'IL', 'name' => 'Illinois'],
        ['code' => 'KS', 'name' => 'Kansas'],
        ['code' => 'KY', 'name' => 'Kentucky'],
        ['code' => 'LA', 'name' => 'Louisiana'],
        ['code' => 'ME', 'name' => 'Maine'],
        ['code' => 'MD', 'name' => 'Maryland'],
        ['code' => 'MA', 'name' => 'Massachusetts'],
        ['code' => 'MI', 'name' => 'Michigan'],
        ['code' => 'MN', 'name' => 'Minnesota'],
        ['code' => 'MO', 'name' => 'Missouri'],
        ['code' => 'MT', 'name' => 'Montana'],
        ['code' => 'NC', 'name' => 'North Carolina'],
        ['code' => 'ND', 'name' => 'North Dakota'],
        ['code' => 'NH', 'name' => 'New Hampshire'],
        ['code' => 'NV', 'name' => 'Nevada'],
        ['code' => 'NJ', 'name' => 'New Jersey'],
        ['code' => 'NM', 'name' => 'New Mexico'],
        ['code' => 'NY', 'name' => 'New York'],
        ['code' => 'OH', 'name' => 'Ohio'],
        ['code' => 'OR', 'name' => 'Oregon'],
        ['code' => 'PA', 'name' => 'Pennsylvania'],
        ['code' => 'RI', 'name' => 'Rhode Island'],
        ['code' => 'SC', 'name' => 'South Carolina'],
        ['code' => 'SD', 'name' => 'South Dakota'],
        ['code' => 'TN', 'name' => 'Tennessee'],
        ['code' => 'TX', 'name' => 'Texas'],
        ['code' => 'UT', 'name' => 'Utah'],
        ['code' => 'VT', 'name' => 'Vermont'],
        ['code' => 'VA', 'name' => 'Virginia'],
        ['code' => 'WA', 'name' => 'Washington'],
        ['code' => 'WV', 'name' => 'West Virginia'],
        ['code' => 'WI', 'name' => 'Wisconsin'],
        ['code' => 'WY', 'name' => 'Wyoming'],
    ];

    public function __construct($config = [])
    {
        if (isset($config['edition']) && $config['edition'] === 'test') {
            $this->edition = 'test';
            $this->option_federal = 'ustc_test_federal_settings_2025';
            $this->option_state = 'ustc_test_states_2025';
            $this->option_federal_2026 = 'ustc_test_federal_settings_2026';
            $this->option_state_2026 = 'ustc_test_states_2026';
            $this->shortcode_tag = 'us_tax_calculator_test';
            $this->menu_slug = 'ustc-test';
            $this->menu_title = 'US Tax Calculator TEST';
            $this->group_prefix = 'ustc_test';
            $this->asset_prefix = 'ustc-test';
        }

        add_shortcode($this->shortcode_tag, [$this, 'render_shortcode']);
        add_action('admin_menu', [$this, 'register_admin_pages']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        if ($this->edition === 'test') {
            add_action('init', [$this, 'maybe_seed_test_options']);
        }
    }

    /**
     * Test edition only: on first run copy the live plugin's saved 2025 settings,
     * so the client compares old and new code on the same numbers.
     */
    public function maybe_seed_test_options($force = false)
    {
        if ($this->edition !== 'test') {
            return;
        }
        $pairs = [
            $this->option_federal => 'ustc2025_federal_settings',
            $this->option_state => 'us_tax_calculator_states_2025',
        ];
        foreach ($pairs as $test_option => $live_option) {
            if (!$force && get_option($test_option, null) !== null) {
                continue;
            }
            $live = get_option($live_option, null);
            if ($live === null) {
                continue;
            }
            update_option($test_option, $live);
        }
    }

    private function normalize_year($year)
    {
        $year = intval($year);
        return in_array($year, self::YEARS, true) ? $year : self::DEFAULT_YEAR;
    }

    /** States that have rules in the given year. */
    private function states_for_year($year)
    {
        if ($year === 2026) {
            return $this->states_info;
        }
        $new = $this->states_new_in_2026;
        return array_values(array_filter($this->states_info, function ($s) use ($new) {
            return !in_array($s['code'], $new, true);
        }));
    }

    private function defaults_federal()
    {
        return [
            'std_deduction' => 15750,
        ];
    }

    private function defaults_states()
    {
        return [
            'AL' => [
                'state_deduction' => 3000,
                'personal_credit' => 1500,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 500, 'base_tax' => 0, 'rate' => 2],
                    ['min_income' => 500, 'max_income' => 3000, 'base_tax' => 10, 'rate' => 4],
                    ['min_income' => 3000, 'max_income' => '', 'base_tax' => 110, 'rate' => 5],
                ],
            ],
            'AK' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 0,
                'brackets' => [],
            ],
            'AR' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'ar_tax_credits' => 89,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 4500, 'base_tax' => 0, 'rate' => 2],
                    ['min_income' => 4500, 'max_income' => '', 'base_tax' => 0, 'rate' => 3.9],
                ],
            ],
            'AZ' => [
                'state_deduction' => 15600,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 4.4,
                'brackets' => [],
            ],
            'CA' => [
                'state_deduction' => 5706,
                'personal_credit' => 153,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 10756, 'base_tax' => 0, 'rate' => 1],
                    ['min_income' => 10756, 'max_income' => 25499, 'base_tax' => 107.56, 'rate' => 2],
                    ['min_income' => 25499, 'max_income' => 40245, 'base_tax' => 402.42, 'rate' => 4],
                    ['min_income' => 40245, 'max_income' => 55866, 'base_tax' => 992.26, 'rate' => 6],
                    ['min_income' => 55866, 'max_income' => 70606, 'base_tax' => 1929.52, 'rate' => 8],
                    ['min_income' => 70606, 'max_income' => 360659, 'base_tax' => 3108.72, 'rate' => 9.3],
                    ['min_income' => 360659, 'max_income' => '', 'base_tax' => 30077.65, 'rate' => 9.3],
                ],
            ],
            'CO' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 4.4,
                'colorado_deduction' => 15600,
                'resident_flat_rate' => 4.4,
                'non_resident_flat_rate' => 4.25,
                'brackets' => [],
            ],
            'CT' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'ct_deduction' => 15000,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 10000, 'base_tax' => 0, 'rate' => 2],
                    ['min_income' => 10000, 'max_income' => 50000, 'base_tax' => 200, 'rate' => 4.5],
                    ['min_income' => 50000, 'max_income' => 100000, 'base_tax' => 2000, 'rate' => 5.5],
                    ['min_income' => 100000, 'max_income' => 200000, 'base_tax' => 4750, 'rate' => 6],
                    ['min_income' => 200000, 'max_income' => '', 'base_tax' => 10750, 'rate' => 6],
                ],
            ],
            'DC' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 0,
                'brackets' => [],
            ],
            'GE' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'ge_deduction' => 12000,
                'ge_credit' => 300,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 5.19,
                'brackets' => [],
            ],
            'HI' => [
                'state_deduction' => 4400,
                'personal_credit' => 1144,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 9600, 'base_tax' => 0, 'rate' => 1.4],
                    ['min_income' => 9600, 'max_income' => 14400, 'base_tax' => 134.4, 'rate' => 3.2],
                    ['min_income' => 14400, 'max_income' => 19200, 'base_tax' => 288, 'rate' => 5.5],
                    ['min_income' => 19200, 'max_income' => 24000, 'base_tax' => 552, 'rate' => 6.4],
                    ['min_income' => 24000, 'max_income' => 36000, 'base_tax' => 859.2, 'rate' => 6.8],
                    ['min_income' => 36000, 'max_income' => 48000, 'base_tax' => 1675.2, 'rate' => 7.2],
                    ['min_income' => 48000, 'max_income' => 125000, 'base_tax' => 2539.2, 'rate' => 7.6],
                    ['min_income' => 125000, 'max_income' => '', 'base_tax' => 8391.2, 'rate' => 7.9],
                ],
            ],
            'ID' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 5.3,
                'id_deduction' => 15000,
                'permanent_building_fund_tax' => 10,
                'brackets' => [],
            ],
            'IL' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'illinois_deduction' => 2850,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 4.95,
                'brackets' => [],
            ],
            'IA' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 3.8,
                'ia_personal_credit' => 40,
                'brackets' => [],
            ],
            'KY' => [
                'state_deduction' => 3270,
                'personal_credit' => 3270,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 4,
                'brackets' => [],
            ],
            'LA' => [
                'state_deduction' => 12500,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 3,
                'brackets' => [],
            ],
            'DE' => [
                'state_deduction' => 3250,
                'personal_credit' => 110,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'full_refund_threshold' => 9400,
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 2000, 'base_tax' => 0, 'rate' => 0],
                    ['min_income' => 2000, 'max_income' => 5000, 'base_tax' => 0, 'rate' => 2.2],
                    ['min_income' => 5000, 'max_income' => 10000, 'base_tax' => 66, 'rate' => 3.9],
                    ['min_income' => 10000, 'max_income' => 20000, 'base_tax' => 261, 'rate' => 4.8],
                    ['min_income' => 20000, 'max_income' => 25000, 'base_tax' => 741, 'rate' => 5.2],
                    ['min_income' => 25000, 'max_income' => 60000, 'base_tax' => 1001, 'rate' => 5.55],
                    ['min_income' => 60000, 'max_income' => '', 'base_tax' => 2943.5, 'rate' => 6.6],
                ],
            ],
            'FL' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 0,
                'brackets' => [],
            ],
            'ME' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'deduction_resident' => 20150,
                'deduction_nonresident' => 5150,
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 26800, 'base_tax' => 0, 'rate' => 5.8],
                    ['min_income' => 26800, 'max_income' => 63450, 'base_tax' => 1554, 'rate' => 6.75],
                    ['min_income' => 63450, 'max_income' => '', 'base_tax' => 4028, 'rate' => 7.15],
                ],
            ],
            'MD' => [
                'state_deduction' => 6550,
                'personal_credit' => 0,
                'poverty_credit' => 15650,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 1000, 'base_tax' => 0, 'rate' => 2],
                    ['min_income' => 1000, 'max_income' => 2000, 'base_tax' => 20, 'rate' => 3],
                    ['min_income' => 2000, 'max_income' => 3000, 'base_tax' => 50, 'rate' => 4],
                    ['min_income' => 3000, 'max_income' => 100000, 'base_tax' => 90, 'rate' => 4.75],
                    ['min_income' => 100000, 'max_income' => 125000, 'base_tax' => 4568.25, 'rate' => 5],
                    ['min_income' => 125000, 'max_income' => 150000, 'base_tax' => 5818.25, 'rate' => 5.25],
                    ['min_income' => 150000, 'max_income' => 250000, 'base_tax' => 7156.5, 'rate' => 5.5],
                    ['min_income' => 250000, 'max_income' => 500000, 'base_tax' => 12606.5, 'rate' => 5.75],
                    ['min_income' => 500000, 'max_income' => 1000000, 'base_tax' => 26681.25, 'rate' => 6.25],
                    ['min_income' => 1000000, 'max_income' => '', 'base_tax' => 57806.25, 'rate' => 6.5],
                ],
            ],
            'MA' => [
                'state_deduction' => 1000,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 5,
                'brackets' => [],
            ],
            'MI' => [
                'state_deduction' => 5800,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 4.25,
                'brackets' => [],
            ],
            'MN' => [
                'state_deduction' => 14950,
                'personal_credit' => 0,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 32570, 'base_tax' => 0, 'rate' => 5.35],
                    ['min_income' => 32570, 'max_income' => 106990, 'base_tax' => 0, 'rate' => 6.8],
                    ['min_income' => 106990, 'max_income' => 198630, 'base_tax' => 0, 'rate' => 7.85],
                    ['min_income' => 198630, 'max_income' => '', 'base_tax' => 0, 'rate' => 9.85],
                ],
            ],
            'MO' => [
                'state_deduction' => 15750,
                'personal_credit' => 0,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 1313, 'base_tax' => 0, 'rate' => 0],
                    ['min_income' => 1313, 'max_income' => 2626, 'base_tax' => 0, 'rate' => 2],
                    ['min_income' => 2626, 'max_income' => 3939, 'base_tax' => 26.26, 'rate' => 2.5],
                    ['min_income' => 3939, 'max_income' => 5252, 'base_tax' => 58.44, 'rate' => 3],
                    ['min_income' => 5252, 'max_income' => 6565, 'base_tax' => 97.89, 'rate' => 3.5],
                    ['min_income' => 6565, 'max_income' => 7878, 'base_tax' => 144.91, 'rate' => 4],
                    ['min_income' => 7878, 'max_income' => 9191, 'base_tax' => 196.91, 'rate' => 4.5],
                    ['min_income' => 9191, 'max_income' => '', 'base_tax' => 251.66, 'rate' => 4.7],
                ],
                'income_range_brackets' => [
                    ['min_income' => 0, 'max_income' => 25000, 'rate' => 35],
                    ['min_income' => 25000, 'max_income' => 50000, 'rate' => 25],
                    ['min_income' => 50000, 'max_income' => 100000, 'rate' => 15],
                    ['min_income' => 100000, 'max_income' => 125000, 'rate' => 5],
                    ['min_income' => 125000, 'max_income' => '', 'rate' => 0],
                ],
            ],
            'MT' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'montana_deduction' => 15750,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 21100, 'base_tax' => 0, 'rate' => 4.7],
                    ['min_income' => 21100, 'max_income' => '', 'base_tax' => 991.70, 'rate' => 5.9],
                ],
            ],
            'NJ' => [
                'state_deduction' => 1000,
                'personal_credit' => 0,
                'full_refund_threshold' => 10000,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 10000, 'base_tax' => 0, 'rate' => 0],
                    ['min_income' => 10000, 'max_income' => 20000, 'base_tax' => 0, 'rate' => 1.4],
                    ['min_income' => 20000, 'max_income' => 35000, 'base_tax' => 280, 'rate' => 1.75],
                    ['min_income' => 35000, 'max_income' => 40000, 'base_tax' => 542.5, 'rate' => 3.5],
                    ['min_income' => 40000, 'max_income' => 75000, 'base_tax' => 717.5, 'rate' => 5.525],
                    ['min_income' => 75000, 'max_income' => 500000, 'base_tax' => 2651.25, 'rate' => 6.37],
                    ['min_income' => 500000, 'max_income' => 1000000, 'base_tax' => 29723.75, 'rate' => 8.97],
                    ['min_income' => 1000000, 'max_income' => '', 'base_tax' => 74573.75, 'rate' => 10.75],
                ],
            ],
            'NY' => [
                'state_deduction' => 9000,
                'personal_credit' => 0,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 8500, 'base_tax' => 0, 'rate' => 4],
                    ['min_income' => 8500, 'max_income' => 11700, 'base_tax' => 340, 'rate' => 4.5],
                    ['min_income' => 11700, 'max_income' => 13900, 'base_tax' => 484, 'rate' => 5.25],
                    ['min_income' => 13900, 'max_income' => 80650, 'base_tax' => 600, 'rate' => 5.5],
                    ['min_income' => 80650, 'max_income' => 215400, 'base_tax' => 4271, 'rate' => 6],
                    ['min_income' => 215400, 'max_income' => '', 'base_tax' => 12356, 'rate' => 6],
                ],
                'personal_credit_brackets' => [
                    ['min_income' => 0, 'max_income' => 10000, 'credit' => 65],
                    ['min_income' => 10001, 'max_income' => 20000, 'credit' => 50],
                    ['min_income' => 20001, 'max_income' => 28000, 'credit' => 30],
                    ['min_income' => 28001, 'max_income' => '', 'credit' => 0],
                ],
            ],
            'NC' => [
                'state_deduction' => 12750,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 4.25,
                'brackets' => [],
            ],
            'ND' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 55975, 'base_tax' => 0, 'rate' => 0],
                    ['min_income' => 55975, 'max_income' => 252325, 'base_tax' => 0, 'rate' => 1.95],
                    ['min_income' => 252325, 'max_income' => '', 'base_tax' => 3828.83, 'rate' => 2.5],
                ],
            ],
            'NH' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 0,
                'brackets' => [],
            ],
            'NV' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 0,
                'brackets' => [],
            ],
            'OH' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'ohio_deduction' => 2400,
                'ohio_tax_addon' => 342,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 26050, 'base_tax' => 0, 'rate' => 0],
                    ['min_income' => 26050, 'max_income' => 100000, 'base_tax' => 0, 'rate' => 2.75],
                    ['min_income' => 100000, 'max_income' => '', 'base_tax' => 2033.625, 'rate' => 3.5],
                ],
            ],
            'OR' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'or_resident_deduction' => 2835,
                'or_personal_exemption' => 256,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 4400, 'base_tax' => 0, 'rate' => 4.25],
                    ['min_income' => 4400, 'max_income' => 11050, 'base_tax' => 187, 'rate' => 6.75],
                    ['min_income' => 11050, 'max_income' => 125000, 'base_tax' => 635.875, 'rate' => 8.75],
                    ['min_income' => 125000, 'max_income' => '', 'base_tax' => 10606.5, 'rate' => 9.9],
                ],
            ],
            'PA' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 3.07,
                'brackets' => [],
            ],
            'RI' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'rh_personal_deduction_res' => 16000,
                'rh_personal_deduction_nonres' => 5100,
                'deduction_resident' => 16000,
                'deduction_nonresident' => 5100,
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 79900, 'base_tax' => 0, 'rate' => 3.75],
                    ['min_income' => 79900, 'max_income' => 181650, 'base_tax' => 2996.25, 'rate' => 4.75],
                    ['min_income' => 181650, 'max_income' => '', 'base_tax' => 7829.38, 'rate' => 5.99],
                ],
            ],
            'SC' => [
                'state_deduction' => 15750,
                'personal_credit' => 0,
                'sc_resident_deduction' => 15750,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 3560, 'base_tax' => 0, 'rate' => 0],
                    ['min_income' => 3560, 'max_income' => 17830, 'base_tax' => 0, 'rate' => 3],
                    ['min_income' => 17830, 'max_income' => '', 'base_tax' => 428.1, 'rate' => 6.2],
                ],
            ],
            'SD' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 0,
                'brackets' => [],
            ],
            'TN' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 0,
                'brackets' => [],
            ],
            'TX' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 0,
                'brackets' => [],
            ],
            'UT' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'utah_deduction' => 18213,
                'utah_flat_rate' => 4.5,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 4.5,
                'brackets' => [],
            ],
            'VT' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'vermont_deduction' => 12950,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 3825, 'base_tax' => 0, 'rate' => 0],
                    ['min_income' => 3825, 'max_income' => 53225, 'base_tax' => 0, 'rate' => 3.35],
                    ['min_income' => 53225, 'max_income' => 123525, 'base_tax' => 1654.90, 'rate' => 6.60],
                    ['min_income' => 123525, 'max_income' => 253525, 'base_tax' => 6293.70, 'rate' => 7.60],
                    ['min_income' => 253525, 'max_income' => '', 'base_tax' => 16173.70, 'rate' => 8.75],
                ],
            ],
            'VA' => [
                'state_deduction' => 8750,
                'personal_credit' => 0,
                'va_personal_deduction' => 930,
                'va_low_income_credit' => 300,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 3000, 'base_tax' => 0, 'rate' => 2],
                    ['min_income' => 3000, 'max_income' => 5000, 'base_tax' => 60, 'rate' => 3],
                    ['min_income' => 5000, 'max_income' => 17000, 'base_tax' => 120, 'rate' => 5],
                    ['min_income' => 17000, 'max_income' => '', 'base_tax' => 720, 'rate' => 5.75],
                ],
            ],
            'WA' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 0,
                'brackets' => [],
            ],
            'WI' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'progressive_brackets',
                'flat_rate' => '',
                'wisconsin_deduction' => 14260,
                'non_resident_wisconsin_deduction' => 700,
                'deduction_resident' => 14260,
                'deduction_nonresident' => 700,
                'brackets' => [
                    ['min_income' => 0, 'max_income' => 14680, 'base_tax' => 0, 'rate' => 3.5],
                    ['min_income' => 14680, 'max_income' => 29370, 'base_tax' => 513.8, 'rate' => 4.4],
                    ['min_income' => 29370, 'max_income' => 323290, 'base_tax' => 1160.16, 'rate' => 5.3],
                    ['min_income' => 323290, 'max_income' => '', 'base_tax' => 16737.92, 'rate' => 7.65],
                ],
            ],
            'WY' => [
                'state_deduction' => 0,
                'personal_credit' => 0,
                'calculation_mode' => 'flat_rate',
                'flat_rate' => 0,
                'brackets' => [],
            ],
        ];
    }

    public function enqueue_assets()
    {
        $handle = $this->asset_prefix . '-styles';
        $css = '.ustc2025-wrapper{font-family:Arial,sans-serif;background:#f8f7fb;padding:8px;border-radius:10px}.ustc2025-card{background:#fff;border:1px solid #e6e2ed;border-radius:10px;box-shadow:0 4px 16px rgba(17,16,62,0.07);padding:20px;margin-bottom:18px}.ustc2025-form-header{font-size:20px;font-weight:600;margin:0 0 12px;color:#2b2341}.ustc2025-form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px}.ustc2025-field label{display:block;font-size:16px;font-weight:600;margin-bottom:6px;color:#3a3352}.ustc2025-field input[type=number],.ustc2025-field select{width:100%;padding:12px 14px;border:1px solid #d6d1df;border-radius:8px;font-size:16px;color:#2b2341;background:#fff;box-sizing:border-box;transition:border-color .2s,box-shadow .2s}.ustc2025-field input[type=number]:focus,.ustc2025-field select:focus{outline:none;border-color:#5f2f88;box-shadow:0 0 0 2px rgba(95,47,136,0.12)}.ustc2025-actions{margin-top:8px;display:flex;gap:10px;align-items:center}.ustc2025-button{background:#5f2f88;color:#fff;border:none;padding:12px 18px;border-radius:8px;cursor:pointer;font-weight:600;transition:transform .1s ease,box-shadow .2s}.ustc2025-button:hover{transform:translateY(-1px);box-shadow:0 4px 10px rgba(95,47,136,0.25)}.ustc2025-button:disabled{opacity:.6;cursor:not-allowed}.ustc2025-reset{background:transparent;color:#5f2f88;border:1px solid #c9c2d7;padding:12px 18px;border-radius:8px;cursor:pointer}.ustc2025-results{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px}.ustc2025-column h3{margin-top:0;color:#2b2341;font-size:16px}.ustc2025-column p{margin:6px 0;font-size:14px;color:#4a425c}.ustc2025-owe{color:#e53935;font-weight:700}.ustc2025-refund{color:#2e8b57;font-weight:700}.ustc2025-tab-nav{display:flex;flex-wrap:nowrap;gap:10px;overflow-x:auto;padding:6px 2px;margin:12px 0 16px;scrollbar-width:thin;scrollbar-color:#c9c2d7 transparent}.ustc2025-tab-nav::-webkit-scrollbar{height:8px}.ustc2025-tab-nav::-webkit-scrollbar-thumb{background:#c9c2d7;border-radius:10px}.ustc2025-tab-nav::-webkit-scrollbar-track{background:transparent}.ustc2025-tab-nav a{display:inline-flex;align-items:center;justify-content:center;white-space:nowrap;text-decoration:none;padding:10px 14px;border-radius:8px;border:1px solid #c9c2d7;background:#f5f5f5;box-shadow:0 1px 2px rgba(0,0,0,0.06);font-weight:600;color:#2b2341}.ustc2025-tab-nav a.active{background:#5f2f88;color:#fff;border-color:#5f2f88;box-shadow:0 2px 6px rgba(95,47,136,0.25)}.ustc2025-breakdown{background:#fafafa;border:1px solid #e0e0e0;border-radius:8px;padding:12px;margin-top:12px}.ustc2025-header{font-size:18px;font-weight:600;margin-bottom:8px;color:#5f2f88}.ustc2025-row{display:flex;gap:10px;flex-wrap:wrap}.ustc2025-row .ustc2025-col{flex:1;min-width:200px}';
        wp_register_style($handle, false);
        wp_enqueue_style($handle);
        wp_add_inline_style($handle, $css);

        $script_handle = $this->asset_prefix . '-scripts';
        wp_register_script($script_handle, false, [], false, true);
        wp_enqueue_script($script_handle);
        $script = <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('.ustc2025-form form');
    if (!form) {
        return;
    }

    const resetBtn = form.querySelector('.ustc2025-reset');
    if (!resetBtn) {
        return;
    }

    resetBtn.addEventListener('click', function (event) {
        event.preventDefault();

        form.reset();

        const numberInputs = form.querySelectorAll('input[type="number"]');
        numberInputs.forEach(function (input) {
            input.value = '';
        });

        const stateSelect = form.querySelector('select[name="state"]');
        if (stateSelect) {
            stateSelect.selectedIndex = 0;
        }

        const results = document.querySelector('.ustc2025-results');
        if (results) {
            results.remove();
        }

        const disclaimers = document.querySelectorAll('.ustc2025-disclaimer');
        if (disclaimers.length) {
            disclaimers.forEach(function (element) {
                element.remove();
            });
        }
    });
});
JS;
        wp_add_inline_script($script_handle, $script);

    }

    public function register_admin_pages()
    {
        add_menu_page(
            $this->menu_title,
            $this->menu_title,
            'manage_options',
            $this->menu_slug,
            [$this, 'render_admin_page'],
            'dashicons-calculator',
            65
        );
    }

    public function register_settings()
    {
        register_setting($this->group_prefix . '_federal_group', $this->option_federal);
        register_setting($this->group_prefix . '_state_group', $this->option_state, ['sanitize_callback' => [$this, 'sanitize_state_settings']]);
        register_setting($this->group_prefix . '_federal_2026_group', $this->option_federal_2026, ['sanitize_callback' => [$this, 'sanitize_federal_settings_2026']]);
        register_setting($this->group_prefix . '_state_2026_group', $this->option_state_2026, ['sanitize_callback' => [$this, 'sanitize_state_settings_2026']]);
    }

    private function get_federal_settings()
    {
        $saved = get_option($this->option_federal, []);
        return wp_parse_args($saved, $this->defaults_federal());
    }

    private function get_state_settings()
    {
        $saved = get_option($this->option_state, []);
        $defaults = $this->defaults_states();
        $merged = [];
        foreach ($this->states_for_year(2025) as $state) {
            $code = $state['code'];
            $merged[$code] = isset($saved[$code]) ? wp_parse_args($saved[$code], $defaults[$code]) : $defaults[$code];
        }
        return $merged;
    }

    public function sanitize_state_settings($input)
    {
        $defaults = $this->defaults_states();
        $clean = [];
        foreach ($this->states_for_year(2025) as $state) {
            $code = $state['code'];
            $state_input = isset($input[$code]) ? $input[$code] : [];
            $clean[$code] = [
                'state_deduction' => isset($state_input['state_deduction']) ? floatval($state_input['state_deduction']) : floatval($defaults[$code]['state_deduction']),
                'personal_credit' => isset($state_input['personal_credit']) ? floatval($state_input['personal_credit']) : floatval($defaults[$code]['personal_credit']),
                'calculation_mode' => isset($state_input['calculation_mode']) && in_array($state_input['calculation_mode'], ['progressive_brackets', 'flat_rate'], true) ? $state_input['calculation_mode'] : $defaults[$code]['calculation_mode'],
                'flat_rate' => isset($state_input['flat_rate']) ? floatval($state_input['flat_rate']) : ($defaults[$code]['flat_rate'] === '' ? '' : floatval($defaults[$code]['flat_rate'])),
                'brackets' => [],
            ];

            if (isset($defaults[$code]['income_range_brackets'])) {
                $clean[$code]['income_range_brackets'] = [];
            }

            if (isset($defaults[$code]['personal_credit_brackets'])) {
                $clean[$code]['personal_credit_brackets'] = [];
            }

            if (isset($defaults[$code]['deduction_resident'])) {
                $clean[$code]['deduction_resident'] = isset($state_input['deduction_resident']) ? floatval($state_input['deduction_resident']) : floatval($defaults[$code]['deduction_resident']);
            }

            if (isset($defaults[$code]['deduction_nonresident'])) {
                $clean[$code]['deduction_nonresident'] = isset($state_input['deduction_nonresident']) ? floatval($state_input['deduction_nonresident']) : floatval($defaults[$code]['deduction_nonresident']);
            }

            if (isset($defaults[$code]['id_deduction'])) {
                $clean[$code]['id_deduction'] = isset($state_input['id_deduction']) ? floatval($state_input['id_deduction']) : floatval($defaults[$code]['id_deduction']);
            }

            if (isset($defaults[$code]['permanent_building_fund_tax'])) {
                $clean[$code]['permanent_building_fund_tax'] = isset($state_input['permanent_building_fund_tax']) ? floatval($state_input['permanent_building_fund_tax']) : floatval($defaults[$code]['permanent_building_fund_tax']);
            }

            if (isset($defaults[$code]['ia_personal_credit'])) {
                $clean[$code]['ia_personal_credit'] = isset($state_input['ia_personal_credit']) ? floatval($state_input['ia_personal_credit']) : floatval($defaults[$code]['ia_personal_credit']);
            }

            if (isset($defaults[$code]['va_personal_deduction'])) {
                $clean[$code]['va_personal_deduction'] = isset($state_input['va_personal_deduction']) ? floatval($state_input['va_personal_deduction']) : floatval($defaults[$code]['va_personal_deduction']);
            }

            if (isset($defaults[$code]['va_low_income_credit'])) {
                $clean[$code]['va_low_income_credit'] = isset($state_input['va_low_income_credit']) ? floatval($state_input['va_low_income_credit']) : floatval($defaults[$code]['va_low_income_credit']);
            }

            if (isset($defaults[$code]['poverty_credit'])) {
                $clean[$code]['poverty_credit'] = isset($state_input['poverty_credit']) ? floatval($state_input['poverty_credit']) : floatval($defaults[$code]['poverty_credit']);
            }

            if (!empty($defaults[$code]['full_refund_threshold'])) {
                $clean[$code]['full_refund_threshold'] = floatval($defaults[$code]['full_refund_threshold']);
            }

            if (isset($defaults[$code]['ar_tax_credits'])) {
                $clean[$code]['ar_tax_credits'] = isset($state_input['ar_tax_credits']) ? floatval($state_input['ar_tax_credits']) : floatval($defaults[$code]['ar_tax_credits']);
            }

            if (isset($defaults[$code]['colorado_deduction'])) {
                $clean[$code]['colorado_deduction'] = isset($state_input['colorado_deduction']) ? floatval($state_input['colorado_deduction']) : floatval($defaults[$code]['colorado_deduction']);
            }

            if (isset($defaults[$code]['resident_flat_rate'])) {
                $clean[$code]['resident_flat_rate'] = isset($state_input['resident_flat_rate']) ? floatval($state_input['resident_flat_rate']) : floatval($defaults[$code]['resident_flat_rate']);
            }

            if (isset($defaults[$code]['non_resident_flat_rate'])) {
                $clean[$code]['non_resident_flat_rate'] = isset($state_input['non_resident_flat_rate']) ? floatval($state_input['non_resident_flat_rate']) : floatval($defaults[$code]['non_resident_flat_rate']);
            }

            if (isset($defaults[$code]['rh_personal_deduction_res'])) {
                $clean[$code]['rh_personal_deduction_res'] = isset($state_input['rh_personal_deduction_res']) ? floatval($state_input['rh_personal_deduction_res']) : floatval($defaults[$code]['rh_personal_deduction_res']);
            }

            if (isset($defaults[$code]['rh_personal_deduction_nonres'])) {
                $clean[$code]['rh_personal_deduction_nonres'] = isset($state_input['rh_personal_deduction_nonres']) ? floatval($state_input['rh_personal_deduction_nonres']) : floatval($defaults[$code]['rh_personal_deduction_nonres']);
            }

            if (isset($defaults[$code]['wisconsin_deduction'])) {
                $clean[$code]['wisconsin_deduction'] = isset($state_input['wisconsin_deduction']) ? floatval($state_input['wisconsin_deduction']) : floatval($defaults[$code]['wisconsin_deduction']);
            }

            if (isset($defaults[$code]['non_resident_wisconsin_deduction'])) {
                $clean[$code]['non_resident_wisconsin_deduction'] = isset($state_input['non_resident_wisconsin_deduction']) ? floatval($state_input['non_resident_wisconsin_deduction']) : floatval($defaults[$code]['non_resident_wisconsin_deduction']);
            }

            // Force Wisconsin personal_credit to 0 to prevent double-deduction
            if ($code === 'WI') {
                $clean[$code]['personal_credit'] = 0;
            }

            if (isset($defaults[$code]['vermont_deduction'])) {
                $clean[$code]['vermont_deduction'] = isset($state_input['vermont_deduction']) ? floatval($state_input['vermont_deduction']) : floatval($defaults[$code]['vermont_deduction']);
            }

            if (isset($defaults[$code]['montana_deduction'])) {
                $clean[$code]['montana_deduction'] = isset($state_input['montana_deduction']) ? floatval($state_input['montana_deduction']) : floatval($defaults[$code]['montana_deduction']);
            }

            if (isset($defaults[$code]['ohio_deduction'])) {
                $clean[$code]['ohio_deduction'] = isset($state_input['ohio_deduction']) ? floatval($state_input['ohio_deduction']) : floatval($defaults[$code]['ohio_deduction']);
            }

            if (isset($defaults[$code]['ohio_tax_addon'])) {
                $clean[$code]['ohio_tax_addon'] = isset($state_input['ohio_tax_addon']) ? floatval($state_input['ohio_tax_addon']) : floatval($defaults[$code]['ohio_tax_addon']);
            }

            if (isset($defaults[$code]['or_resident_deduction'])) {
                $clean[$code]['or_resident_deduction'] = isset($state_input['or_resident_deduction']) ? floatval($state_input['or_resident_deduction']) : floatval($defaults[$code]['or_resident_deduction']);
            }

            if (isset($defaults[$code]['or_personal_exemption'])) {
                $clean[$code]['or_personal_exemption'] = isset($state_input['or_personal_exemption']) ? floatval($state_input['or_personal_exemption']) : floatval($defaults[$code]['or_personal_exemption']);
            }

            if (isset($defaults[$code]['illinois_deduction'])) {
                $clean[$code]['illinois_deduction'] = isset($state_input['illinois_deduction']) ? floatval($state_input['illinois_deduction']) : floatval($defaults[$code]['illinois_deduction']);
            }

            if (isset($state_input['brackets']) && is_array($state_input['brackets'])) {
                foreach ($state_input['brackets'] as $row) {
                    if ($row === null) {
                        continue;
                    }
                    $min = isset($row['min_income']) ? floatval($row['min_income']) : 0;
                    $max = isset($row['max_income']) && $row['max_income'] !== '' ? floatval($row['max_income']) : '';
                    $base = isset($row['base_tax']) ? floatval($row['base_tax']) : 0;
                    $rate = isset($row['rate']) ? floatval($row['rate']) : 0;
                    $clean[$code]['brackets'][] = [
                        'min_income' => $min,
                        'max_income' => $max,
                        'base_tax' => $base,
                        'rate' => $rate,
                    ];
                }
            } else {
                $clean[$code]['brackets'] = isset($defaults[$code]['brackets']) ? $defaults[$code]['brackets'] : [];
            }

            if (isset($defaults[$code]['income_range_brackets'])) {
                if (isset($state_input['income_range_brackets']) && is_array($state_input['income_range_brackets'])) {
                    foreach ($state_input['income_range_brackets'] as $row) {
                        if ($row === null) {
                            continue;
                        }
                        $min = isset($row['min_income']) ? floatval($row['min_income']) : 0;
                        $max = isset($row['max_income']) && $row['max_income'] !== '' ? floatval($row['max_income']) : '';
                        $rate = isset($row['rate']) ? floatval($row['rate']) : 0;
                        $clean[$code]['income_range_brackets'][] = [
                            'min_income' => $min,
                            'max_income' => $max,
                            'rate' => $rate,
                        ];
                    }
                } else {
                    $clean[$code]['income_range_brackets'] = $defaults[$code]['income_range_brackets'];
                }
            }

            if (isset($defaults[$code]['personal_credit_brackets'])) {
                if (isset($state_input['personal_credit_brackets']) && is_array($state_input['personal_credit_brackets'])) {
                    foreach ($state_input['personal_credit_brackets'] as $row) {
                        if ($row === null) {
                            continue;
                        }
                        $min = isset($row['min_income']) ? floatval($row['min_income']) : 0;
                        $max = isset($row['max_income']) && $row['max_income'] !== '' ? floatval($row['max_income']) : '';
                        $credit = isset($row['credit']) ? floatval($row['credit']) : 0;
                        $clean[$code]['personal_credit_brackets'][] = [
                            'min_income' => $min,
                            'max_income' => $max,
                            'credit' => $credit,
                        ];
                    }
                } else {
                    $clean[$code]['personal_credit_brackets'] = $defaults[$code]['personal_credit_brackets'];
                }
            }
        }
        return $clean;
    }

    private function get_state_code_by_name($name)
    {
        foreach ($this->states_info as $state) {
            if ($state['name'] === $name) {
                return $state['code'];
            }
        }
        return '';
    }

    private function get_state_settings_by_name($name, $all_settings)
    {
        $code = $this->get_state_code_by_name($name);
        return isset($all_settings[$code]) ? $all_settings[$code] : [];
    }

    /* ---------------------------------------------------------------------
     * Tax year 2026: defaults, settings, sanitizing, admin UI
     * Every 2026 number lives in these settings (editable in admin);
     * the calculation methods only read them.
     * ------------------------------------------------------------------- */

    /** Build a bracket list from [[up_to, rate%], ...]; '' as up_to means "and above". */
    private static function rows_2026($pairs, $cols = ['up_to', 'rate'])
    {
        $rows = [];
        foreach ($pairs as $pair) {
            $rows[] = array_combine($cols, $pair);
        }
        return $rows;
    }

    private function defaults_federal_2026()
    {
        return [
            'std_deduction' => 16100,
            'brackets' => self::rows_2026([[12400, 10], [50400, 12], [105700, 22], [201775, 24], [256225, 32], [640600, 35], ['', 37]]),
        ];
    }

    /**
     * Fixed (non-numeric) logic per state for 2026. Not editable: it describes
     * which routine runs and how thresholds compare.
     *  - method: 'none' (no income tax), 'generic', or the special method name
     *  - full_refund_compare: 'lte' (G <= threshold) or 'lt' (G < threshold)
     *  - full_refund_resident_only: threshold applies to residents only
     */
    private function meta_2026()
    {
        $meta = [];
        foreach ($this->states_info as $st) {
            $meta[$st['code']] = ['method' => 'generic', 'full_refund_compare' => 'lte', 'full_refund_resident_only' => false];
        }
        foreach (['AK', 'FL', 'NV', 'NH', 'SD', 'TN', 'TX', 'WA', 'WY', 'DC'] as $code) {
            $meta[$code]['method'] = 'none';
        }
        $special = [
            'AL' => 'alabama_tax_2026', 'ID' => 'idaho_tax_2026', 'KY' => 'kentucky_tax_2026',
            'MD' => 'maryland_tax_2026', 'MO' => 'missouri_tax_2026', 'MT' => 'montana_tax_2026',
            'NY' => 'new_york_tax_2026', 'OH' => 'ohio_tax_2026', 'OR' => 'oregon_tax_2026',
            'SC' => 'south_carolina_tax_2026', 'UT' => 'utah_tax_2026', 'VA' => 'virginia_tax_2026',
        ];
        foreach ($special as $code => $method) {
            $meta[$code]['method'] = $method;
        }
        $meta['MD']['full_refund_compare'] = 'lt';
        $meta['DE']['full_refund_resident_only'] = true;
        return $meta;
    }

    /** One-line description of each special rule, shown in admin under the state's fields. */
    private function notes_2026()
    {
        return [
            'AL' => __('Standard deduction slides with total income: max until the phase-out start, then minus the reduction for every started step, never below the minimum. Taxable = G - standard deduction - personal exemption. Same for non-residents.', 'ustc2025'),
            'DE' => __('Full refund threshold applies to residents only. Tax after credit <= 0 gives a full refund.', 'ustc2025'),
            'ID' => __('Tax = taxable x rate + Permanent Building Fund. When taxable income is 0, no tax and no fund (full refund).', 'ustc2025'),
            'KY' => __('Credit = a percentage of the tax, chosen by taxable income (first row whose limit is >= taxable). Above the last row: no credit.', 'ustc2025'),
            'MD' => __('Full refund when total income is below the threshold (strictly less). Local tax = local rate x taxable income, added to state tax.', 'ustc2025'),
            'MO' => __('Non-resident: taxable = G - federal tax x factor; the factor is chosen by the amount of the (non-resident) federal tax. No standard deduction for non-residents.', 'ustc2025'),
            'MT' => __('Non-resident: taxable = G - state withholding (Montana only).', 'ustc2025'),
            'NY' => __('Credit chosen by total income (first row whose limit is >= G). Tax after credit <= 0 gives a full refund.', 'ustc2025'),
            'OH' => __('Taxable <= threshold: no tax. Above: base tax + rate x (taxable - threshold).', 'ustc2025'),
            'OR' => __('Taxable = G - deduction - calculated federal tax (resident federal tax for residents, non-resident federal tax for non-residents).', 'ustc2025'),
            'SC' => __('Taxable < threshold: low rate x taxable. Otherwise high rate x taxable - subtraction.', 'ustc2025'),
            'UT' => __('Tax = G x rate. Residents: credit = max credit - phase-out rate x (G - phase-out start), between 0 and max credit. Non-residents: no credit.', 'ustc2025'),
            'VA' => __('If total income <= low-income limit, the low-income credit is subtracted from the tax.', 'ustc2025'),
        ];
    }

    private function defaults_states_2026()
    {
        $r = function ($pairs) {
            return self::rows_2026($pairs);
        };
        $both = function ($amount) {
            return ['std_deduction_r' => $amount, 'std_deduction_nr' => $amount];
        };

        $d = [];
        foreach (['AK', 'FL', 'NV', 'NH', 'SD', 'TN', 'TX', 'WA', 'WY', 'DC'] as $code) {
            $d[$code] = [];
        }

        $d['AL'] = [
            'al_std_max' => 3000, 'al_std_min' => 2500, 'al_phase_start' => 26000, 'al_phase_step' => 500, 'al_phase_reduction' => 25,
            'exemption' => 1500,
            'brackets' => $r([[500, 2], [3000, 4], ['', 5]]),
        ];
        $d['AR'] = ['std_deduction_r' => 15083, 'std_deduction_nr' => 2470,
            'brackets' => $r([[5600, 0], [11200, 2], [16000, 3], [26400, 3.4], ['', 3.7]]),
            'credit_r' => 29, 'credit_nr' => 29];
        $d['AZ'] = $both(16100) + ['flat_rate' => 2.5];
        $d['CA'] = $both(5900) + [
            'brackets' => $r([[11456, 1], [27157, 2], [42861, 4], [59498, 6], [75197, 8], [384109, 9.3], [460927, 10.3], [768213, 11.3], [1000000, 12.3], ['', 13.3]]),
            'credit_r' => 158, 'credit_nr' => 158];
        $d['CO'] = ['std_deduction_r' => 16100, 'std_deduction_nr' => 0, 'flat_rate' => 4.4];
        $d['CT'] = ['full_refund_gross' => 15000] + $both(15000) + [
            'brackets' => $r([[10000, 2], [50000, 4.5], [100000, 5.5], ['', 6]])];
        $d['DE'] = ['full_refund_gross' => 9400] + $both(3250) + [
            'brackets' => $r([[2000, 0], [5000, 2.2], [10000, 3.9], [20000, 4.8], [25000, 5.2], [60000, 5.55], ['', 6.6]]),
            'credit_r' => 110, 'credit_nr' => 110];
        $d['GE'] = $both(15000) + ['flat_rate' => 4.99];
        $d['HI'] = $both(8000) + ['exemption' => 1144,
            'brackets' => $r([[9600, 1.4], [14400, 3.2], [19200, 5.5], [24000, 6.4], [36000, 6.8], [48000, 7.2], [125000, 7.6], ['', 7.9]])];
        $d['IA'] = ['std_deduction_r' => 16100, 'std_deduction_nr' => 0, 'flat_rate' => 3.8, 'credit_r' => 40, 'credit_nr' => 40];
        $d['ID'] = ['std_deduction_r' => 16100, 'std_deduction_nr' => 0, 'exemption' => 4811, 'flat_rate' => 5.3, 'building_fund' => 10];
        $d['IL'] = $both(2925) + ['flat_rate' => 4.95];
        $d['KS'] = $both(3605) + ['exemption' => 9160, 'brackets' => $r([[23000, 5.2], ['', 5.58]])];
        $d['KY'] = $both(3360) + ['flat_rate' => 3.5,
            'ky_credit_tiers' => self::rows_2026([[15650, 100], [20865, 80]], ['taxable_up_to', 'credit_percent'])];
        $d['LA'] = $both(12875) + ['flat_rate' => 3];
        $d['MA'] = ['full_refund_gross' => 8000] + $both(8400) + ['flat_rate' => 5];
        $d['MD'] = ['full_refund_gross' => 16100] + $both(6550) + [
            'brackets' => $r([[1000, 2], [2000, 3], [3000, 4], [100000, 4.75], ['', 5]]),
            'local_rate' => 2.25];
        $d['ME'] = ['std_deduction_r' => 20600, 'std_deduction_nr' => 5300,
            'brackets' => $r([[27450, 5.8], [64850, 6.75], ['', 7.15]])];
        $d['MI'] = $both(5900) + ['flat_rate' => 4.25];
        $d['MN'] = $both(15300) + ['brackets' => $r([[33310, 5.35], [109430, 6.8], [203150, 7.85], ['', 9.85]])];
        $d['MO'] = ['std_deduction_r' => 16100,
            'brackets' => $r([[1348, 0], [2696, 2], [4044, 2.5], [5392, 3], [6740, 3.5], [8088, 4], [9436, 4.5], ['', 4.7]]),
            'mo_nr_factors' => self::rows_2026([[25000, 35], [50000, 25], [100000, 15], [125000, 5], ['', 0]], ['federal_tax_up_to', 'percent'])];
        $d['MT'] = ['std_deduction_r' => 16100, 'brackets' => $r([[47500, 4.7], ['', 5.65]])];
        $d['NC'] = $both(12750) + ['flat_rate' => 3.99];
        $d['ND'] = $both(16100) + ['brackets' => $r([[48475, 0], [244825, 1.95], ['', 2.5]])];
        $d['NJ'] = ['full_refund_gross' => 10000] + $both(1000) + [
            'brackets' => $r([[20000, 1.4], [35000, 1.75], [40000, 3.5], [75000, 5.525], [500000, 6.37], [1000000, 8.97], ['', 10.75]])];
        $d['NM'] = ['std_deduction_r' => 16100, 'std_deduction_nr' => 0,
            'brackets' => $r([[5500, 1.5], [16500, 3.2], [33500, 4.3], [66500, 4.7], [210000, 4.9], ['', 5.9]])];
        $d['NY'] = $both(8000) + [
            'brackets' => $r([[8500, 3.9], [11700, 4.4], [13900, 5.15], [80650, 5.4], [215400, 5.9], [1077550, 6.85], [5000000, 9.65], [25000000, 10.3], ['', 10.9]]),
            'ny_credit_table' => self::rows_2026([[10000, 65], [20000, 50], [28000, 30], ['', 0]], ['gross_up_to', 'credit'])];
        $d['OH'] = $both(2400) + ['oh_threshold' => 26050, 'oh_base_tax' => 342, 'oh_rate' => 2.75];
        $d['OR'] = ['std_deduction_r' => 2910, 'std_deduction_nr' => 0,
            'brackets' => $r([[4550, 4.75], [11400, 6.75], [125000, 8.75], ['', 9.9]]),
            'credit_r' => 263, 'credit_nr' => 0];
        $d['PA'] = ['full_refund_gross' => 6500] + $both(0) + ['flat_rate' => 3.07];
        $d['RI'] = ['std_deduction_r' => 16450, 'std_deduction_nr' => 5250,
            'brackets' => $r([[81400, 3.75], [185150, 4.75], ['', 5.99]])];
        $d['SC'] = ['std_deduction_r' => 15000, 'std_deduction_nr' => 0,
            'sc_threshold' => 30000, 'sc_low_rate' => 1.99, 'sc_high_rate' => 5.21, 'sc_high_subtract' => 966];
        $d['UT'] = ['flat_rate' => 4.45, 'ut_credit_max' => 966, 'ut_phaseout_start' => 18696, 'ut_phaseout_rate' => 1.3];
        $d['VA'] = ['std_deduction_r' => 8750, 'std_deduction_nr' => 0, 'exemption' => 930,
            'brackets' => $r([[3000, 2], [5000, 3], [17000, 5], ['', 5.75]]),
            'va_low_income_gross' => 15600, 'va_low_income_credit' => 300];
        $d['VT'] = $both(12950) + ['brackets' => $r([[49950, 3.35], [121100, 6.6], [252650, 7.6], ['', 8.75]])];
        $d['WI'] = ['std_deduction_r' => 13560, 'std_deduction_nr' => 0, 'exemption' => 700,
            'brackets' => $r([[15110, 3.5], [51950, 4.4], [332720, 5.3], ['', 7.65]])];
        $d['WV'] = $both(2000) + ['brackets' => $r([[10000, 2.11], [25000, 2.81], [40000, 3.16], [60000, 4.22], ['', 4.58]])];

        return $d;
    }

    private function field_labels_2026()
    {
        return [
            'std_deduction' => __('Standard deduction (USD)', 'ustc2025'),
            'std_deduction_r' => __('Standard deduction - resident (USD)', 'ustc2025'),
            'std_deduction_nr' => __('Standard deduction - non-resident (USD)', 'ustc2025'),
            'exemption' => __('Personal exemption - resident and non-resident (USD)', 'ustc2025'),
            'flat_rate' => __('Flat rate (%)', 'ustc2025'),
            'credit_r' => __('Credit - resident (USD)', 'ustc2025'),
            'credit_nr' => __('Credit - non-resident (USD)', 'ustc2025'),
            'full_refund_gross' => __('Full refund threshold on total income (USD)', 'ustc2025'),
            'building_fund' => __('Permanent Building Fund (USD)', 'ustc2025'),
            'local_rate' => __('Local tax rate (%)', 'ustc2025'),
            'al_std_max' => __('Standard deduction - maximum (USD)', 'ustc2025'),
            'al_std_min' => __('Standard deduction - minimum (USD)', 'ustc2025'),
            'al_phase_start' => __('Phase-out starts at total income (USD)', 'ustc2025'),
            'al_phase_step' => __('Phase-out step (USD)', 'ustc2025'),
            'al_phase_reduction' => __('Reduction per started step (USD)', 'ustc2025'),
            'oh_threshold' => __('Tax-free taxable income up to (USD)', 'ustc2025'),
            'oh_base_tax' => __('Base tax above the threshold (USD)', 'ustc2025'),
            'oh_rate' => __('Rate above the threshold (%)', 'ustc2025'),
            'sc_threshold' => __('Rate switch at taxable income (USD)', 'ustc2025'),
            'sc_low_rate' => __('Rate below the switch (%)', 'ustc2025'),
            'sc_high_rate' => __('Rate from the switch (%)', 'ustc2025'),
            'sc_high_subtract' => __('Subtraction from the switch (USD)', 'ustc2025'),
            'ut_credit_max' => __('Resident credit - maximum (USD)', 'ustc2025'),
            'ut_phaseout_start' => __('Credit phase-out starts at total income (USD)', 'ustc2025'),
            'ut_phaseout_rate' => __('Credit phase-out rate (%)', 'ustc2025'),
            'va_low_income_gross' => __('Low-income credit up to total income (USD)', 'ustc2025'),
            'va_low_income_credit' => __('Low-income credit (USD)', 'ustc2025'),
            'brackets' => __('Tax brackets (marginal; empty "up to" = and above)', 'ustc2025'),
            'ky_credit_tiers' => __('Credit tiers by taxable income', 'ustc2025'),
            'mo_nr_factors' => __('Non-resident federal tax factor (by federal tax amount)', 'ustc2025'),
            'ny_credit_table' => __('Credit by total income', 'ustc2025'),
        ];
    }

    private function column_labels_2026()
    {
        return [
            'up_to' => __('Up to (USD)', 'ustc2025'),
            'rate' => __('Rate (%)', 'ustc2025'),
            'taxable_up_to' => __('Taxable income up to (USD)', 'ustc2025'),
            'credit_percent' => __('Credit (% of tax)', 'ustc2025'),
            'federal_tax_up_to' => __('Federal tax up to (USD)', 'ustc2025'),
            'percent' => __('Factor (%)', 'ustc2025'),
            'gross_up_to' => __('Total income up to (USD)', 'ustc2025'),
            'credit' => __('Credit (USD)', 'ustc2025'),
        ];
    }

    private function get_federal_settings_2026()
    {
        $saved = get_option($this->option_federal_2026, []);
        return wp_parse_args(is_array($saved) ? $saved : [], $this->defaults_federal_2026());
    }

    private function get_state_settings_2026()
    {
        $saved = get_option($this->option_state_2026, []);
        $saved = is_array($saved) ? $saved : [];
        $defaults = $this->defaults_states_2026();
        $merged = [];
        foreach ($this->states_info as $st) {
            $code = $st['code'];
            $merged[$code] = isset($saved[$code]) && is_array($saved[$code]) ? wp_parse_args($saved[$code], $defaults[$code]) : $defaults[$code];
        }
        return $merged;
    }

    /** Sanitize one settings group against its defaults: scalars to float, tables row by row. */
    private function sanitize_group_2026($input, $defaults)
    {
        $input = is_array($input) ? $input : [];
        $clean = [];
        foreach ($defaults as $key => $default) {
            if (is_array($default)) {
                $columns = !empty($default) ? array_keys($default[0]) : ['up_to', 'rate'];
                if (!isset($input[$key]) || !is_array($input[$key])) {
                    $clean[$key] = $default;
                    continue;
                }
                $rows = [];
                foreach ($input[$key] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $filled = array_filter($columns, function ($c) use ($row) {
                        return isset($row[$c]) && trim((string) $row[$c]) !== '';
                    });
                    if (empty($filled)) {
                        continue;
                    }
                    $clean_row = [];
                    foreach ($columns as $c) {
                        $value = isset($row[$c]) ? trim((string) $row[$c]) : '';
                        // "...up_to" columns may stay empty: that row has no upper limit.
                        $is_limit = substr($c, -5) === 'up_to';
                        $clean_row[$c] = ($is_limit && $value === '') ? '' : floatval($value);
                    }
                    $rows[] = $clean_row;
                }
                $clean[$key] = $this->sort_rows_2026($rows, $columns[0]);
            } else {
                $clean[$key] = isset($input[$key]) ? floatval($input[$key]) : floatval($default);
            }
        }
        return $clean;
    }

    public function sanitize_federal_settings_2026($input)
    {
        return $this->sanitize_group_2026($input, $this->defaults_federal_2026());
    }

    public function sanitize_state_settings_2026($input)
    {
        $input = is_array($input) ? $input : [];
        $clean = [];
        foreach ($this->defaults_states_2026() as $code => $defaults) {
            $clean[$code] = $this->sanitize_group_2026(isset($input[$code]) ? $input[$code] : [], $defaults);
        }
        return $clean;
    }

    /** Sort table rows by their limit column, rows without a limit last. */
    private function sort_rows_2026($rows, $limit_col)
    {
        usort($rows, function ($a, $b) use ($limit_col) {
            $la = $a[$limit_col] === '' ? INF : floatval($a[$limit_col]);
            $lb = $b[$limit_col] === '' ? INF : floatval($b[$limit_col]);
            return $la <=> $lb;
        });
        return $rows;
    }

    private function render_test_edition_notice()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ustc_test_reseed']) && check_admin_referer('ustc_test_reseed')) {
            $this->maybe_seed_test_options(true);
            echo '<div class="notice notice-success"><p>' . esc_html__('Live 2025 settings copied into the test edition.', 'ustc2025') . '</p></div>';
        }
        echo '<div class="notice notice-warning"><p><strong>' . esc_html__('TEST EDITION.', 'ustc2025') . '</strong> ';
        echo esc_html(sprintf(__('Settings here are separate from the live plugin and do not affect it. Shortcode: [%s]. On first run the live 2025 settings were copied here.', 'ustc2025'), $this->shortcode_tag)) . '</p>';
        echo '<form method="post">';
        wp_nonce_field('ustc_test_reseed');
        echo '<p><button type="submit" class="button" name="ustc_test_reseed" value="1">' . esc_html__('Copy live 2025 settings again (overwrites test 2025 settings)', 'ustc2025') . '</button></p>';
        echo '</form></div>';
    }

    private function render_admin_2026($active_tab)
    {
        $labels = $this->field_labels_2026();
        if ($active_tab === 'federal') {
            $settings = $this->get_federal_settings_2026();
            echo '<div class="ustc2025-card">';
            echo '<form method="post" action="options.php">';
            settings_fields($this->group_prefix . '_federal_2026_group');
            echo '<div class="ustc2025-header">' . esc_html__('Federal settings - 2026', 'ustc2025') . '</div>';
            echo '<p>' . esc_html__('Resident: taxable = total income - standard deduction. Non-resident: taxable = total income - state withholding. Same brackets for both.', 'ustc2025') . '</p>';
            $this->render_fields_2026($this->option_federal_2026, null, $settings, $labels);
            submit_button();
            echo '</form>';
            echo '</div>';
        } else {
            $settings = $this->get_state_settings_2026();
            $meta = $this->meta_2026();
            $notes = $this->notes_2026();
            $state_tab = isset($_GET['state_tab']) ? sanitize_text_field($_GET['state_tab']) : $this->states_info[0]['code'];
            echo '<div class="ustc2025-card">';
            echo '<div class="ustc2025-header">' . esc_html__('State settings - 2026', 'ustc2025') . '</div>';
            echo '<nav class="ustc2025-tab-nav">';
            foreach ($this->states_info as $state) {
                $url = add_query_arg(['page' => $this->menu_slug, 'year' => 2026, 'tab' => 'states', 'state_tab' => $state['code']], admin_url('admin.php'));
                echo '<a class="' . ($state_tab === $state['code'] ? 'active' : '') . '" href="' . esc_url($url) . '">' . esc_html($state['name']) . '</a>';
            }
            echo '</nav>';
            echo '<form method="post" action="options.php">';
            settings_fields($this->group_prefix . '_state_2026_group');
            foreach ($this->states_info as $state) {
                $code = $state['code'];
                $style = $state_tab === $code ? '' : ' style="display:none;"';
                echo '<div class="ustc2025-state-tab" id="ustc-tab-2026-' . esc_attr($code) . '"' . $style . '>';
                echo '<h3>' . esc_html($state['name']) . '</h3>';
                if ($meta[$code]['method'] === 'none') {
                    echo '<p>' . esc_html__('No state income tax: full refund of state withholding.', 'ustc2025') . '</p>';
                } else {
                    if (isset($settings[$code]['full_refund_gross'])) {
                        $cmp = $meta[$code]['full_refund_compare'] === 'lt' ? '<' : '<=';
                        $who = $meta[$code]['full_refund_resident_only'] ? __('residents only', 'ustc2025') : __('residents and non-residents', 'ustc2025');
                        echo '<p>' . esc_html(sprintf(__('Full refund when total income %1$s threshold (%2$s).', 'ustc2025'), $cmp, $who)) . '</p>';
                    }
                    if (isset($notes[$code])) {
                        echo '<p><em>' . esc_html($notes[$code]) . '</em></p>';
                    }
                    $this->render_fields_2026($this->option_state_2026, $code, $settings[$code], $labels);
                }
                echo '</div>';
            }
            submit_button();
            echo '</form>';
            echo '</div>';
        }
        $this->render_table_script_2026();
    }

    /** Render scalar inputs and editable tables for one 2026 settings group. */
    private function render_fields_2026($option, $code, $values, $labels)
    {
        $base = $code === null ? $option : $option . '[' . $code . ']';
        $col_labels = $this->column_labels_2026();
        echo '<div class="ustc2025-row">';
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                continue;
            }
            $label = isset($labels[$key]) ? $labels[$key] : $key;
            echo '<div class="ustc2025-col"><label>' . esc_html($label) . '</label><br />';
            echo '<input type="number" step="any" name="' . esc_attr($base . '[' . $key . ']') . '" value="' . esc_attr($value) . '" /></div>';
        }
        echo '</div>';
        foreach ($values as $key => $rows) {
            if (!is_array($rows)) {
                continue;
            }
            $columns = !empty($rows) ? array_keys($rows[0]) : ['up_to', 'rate'];
            $name = $base . '[' . $key . ']';
            echo '<div class="ustc2025-brackets">';
            echo '<h4>' . esc_html(isset($labels[$key]) ? $labels[$key] : $key) . '</h4>';
            echo '<table class="widefat fixed ustc-table-2026" cellspacing="0" data-name="' . esc_attr($name) . '" data-columns="' . esc_attr(implode(',', $columns)) . '"><thead><tr>';
            foreach ($columns as $c) {
                echo '<th>' . esc_html(isset($col_labels[$c]) ? $col_labels[$c] : $c) . '</th>';
            }
            echo '<th>' . esc_html__('Actions', 'ustc2025') . '</th></tr></thead><tbody>';
            foreach (array_values($rows) as $i => $row) {
                echo '<tr>';
                foreach ($columns as $c) {
                    echo '<td><input type="number" step="any" name="' . esc_attr($name . '[' . $i . '][' . $c . ']') . '" value="' . esc_attr(isset($row[$c]) ? $row[$c] : '') . '" /></td>';
                }
                echo '<td><button type="button" class="button link-delete ustc-remove-row-2026">' . esc_html__('Remove', 'ustc2025') . '</button></td></tr>';
            }
            echo '</tbody></table>';
            echo '<p><button type="button" class="button ustc-add-row-2026">' . esc_html__('Add row', 'ustc2025') . '</button></p>';
            echo '</div>';
        }
    }

    private function render_table_script_2026()
    {
        $remove = esc_js(__('Remove', 'ustc2025'));
        echo "<script>
document.addEventListener('click', function (e) {
    if (e.target.classList.contains('ustc-remove-row-2026')) {
        var tr = e.target.closest('tr');
        if (tr) { tr.remove(); }
    }
    if (e.target.classList.contains('ustc-add-row-2026')) {
        var table = e.target.closest('.ustc2025-brackets').querySelector('table.ustc-table-2026');
        if (!table) { return; }
        var name = table.getAttribute('data-name');
        var cols = table.getAttribute('data-columns').split(',');
        var idx = 'n' + Date.now();
        var tr = document.createElement('tr');
        cols.forEach(function (c) {
            var td = document.createElement('td');
            var input = document.createElement('input');
            input.type = 'number';
            input.step = 'any';
            input.name = name + '[' + idx + '][' + c + ']';
            td.appendChild(input);
            tr.appendChild(td);
        });
        var td = document.createElement('td');
        td.innerHTML = '<button type=\"button\" class=\"button link-delete ustc-remove-row-2026\">{$remove}</button>';
        tr.appendChild(td);
        table.querySelector('tbody').appendChild(tr);
    }
});
</script>";
    }

    public function render_admin_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $active_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'federal';
        $admin_year = $this->normalize_year(isset($_GET['year']) ? $_GET['year'] : self::DEFAULT_YEAR);
        echo '<div class="wrap">';
        echo '<h1>' . esc_html($this->menu_title) . '</h1>';
        if ($this->edition === 'test') {
            $this->render_test_edition_notice();
        }

        echo '<nav class="ustc2025-tab-nav ustc2025-year-nav">';
        foreach (self::YEARS as $y) {
            $url = add_query_arg(['page' => $this->menu_slug, 'year' => $y, 'tab' => $active_tab], admin_url('admin.php'));
            echo '<a class="' . ($admin_year === $y ? 'active' : '') . '" href="' . esc_url($url) . '">' . esc_html(sprintf(__('Tax year %d', 'ustc2025'), $y)) . '</a>';
        }
        echo '</nav>';

        echo '<nav class="ustc2025-tab-nav">';
        foreach (['federal' => __('Federal settings', 'ustc2025'), 'states' => __('State settings', 'ustc2025'), 'control' => __('Control / Manual Check', 'ustc2025')] as $tab_key => $tab_label) {
            $url = add_query_arg(['page' => $this->menu_slug, 'year' => $admin_year, 'tab' => $tab_key], admin_url('admin.php'));
            echo '<a class="' . ($active_tab === $tab_key ? 'active' : '') . '" href="' . esc_url($url) . '">' . esc_html($tab_label) . '</a>';
        }
        echo '</nav>';

        if ($admin_year === 2026 && $active_tab !== 'control') {
            $this->render_admin_2026($active_tab);
        } elseif ($active_tab === 'federal') {
            $settings = $this->get_federal_settings();
            echo '<div class="ustc2025-card">';
            echo '<form method="post" action="options.php">';
            settings_fields($this->group_prefix . '_federal_group');
            echo '<div class="ustc2025-header">' . esc_html__('Federal settings', 'ustc2025') . '</div>';
            echo '<p><label>' . esc_html__('Standard deduction (USD)', 'ustc2025') . '</label><br />';
            echo '<input type="number" name="' . esc_attr($this->option_federal) . '[std_deduction]" value="' . esc_attr($settings['std_deduction']) . '" step="0.01" min="0"></p>';
            submit_button();
            echo '</form>';
            echo '</div>';
        } elseif ($active_tab === 'states') {
            $settings = $this->get_state_settings();
            $states_2025 = $this->states_for_year(2025);
            $state_tab = isset($_GET['state_tab']) ? sanitize_text_field($_GET['state_tab']) : $states_2025[0]['code'];
            echo '<div class="ustc2025-card">';
            echo '<div class="ustc2025-header">' . esc_html__('State settings', 'ustc2025') . '</div>';
            echo '<nav class="ustc2025-tab-nav">';
            foreach ($states_2025 as $state) {
                $active = $state_tab === $state['code'] ? 'active' : '';
                $url = add_query_arg(['page' => $this->menu_slug, 'year' => 2025, 'tab' => 'states', 'state_tab' => $state['code']], admin_url('admin.php'));
                echo '<a class="' . esc_attr($active) . '" href="' . esc_url($url) . '">' . esc_html($state['name']) . '</a>';
            }
            echo '</nav>';
            echo '<form method="post" action="options.php">';
            settings_fields($this->group_prefix . '_state_group');

            foreach ($states_2025 as $state) {
                $code = $state['code'];
                $state_settings = isset($settings[$code]) ? $settings[$code] : [];
                $style = $state_tab === $code ? '' : 'style="display:none;"';
                echo '<div class="ustc2025-state-tab" id="ustc-tab-' . esc_attr($code) . '" ' . $style . '>';
                echo '<h3>' . esc_html($state['name']) . '</h3>';
                echo '<div class="ustc2025-row">';
                $income_ranges = [];
                if ($code === 'ME') {
                    $resident_deduction = isset($state_settings['deduction_resident']) ? $state_settings['deduction_resident'] : '';
                    $nonresident_deduction = isset($state_settings['deduction_nonresident']) ? $state_settings['deduction_nonresident'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Resident deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][deduction_resident]" value="' . esc_attr($resident_deduction) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Non-resident deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][deduction_nonresident]" value="' . esc_attr($nonresident_deduction) . '" /></div>';
                } elseif ($code === 'ID') {
                    $id_deduction = isset($state_settings['id_deduction']) ? $state_settings['id_deduction'] : '';
                    $pbf_tax = isset($state_settings['permanent_building_fund_tax']) ? $state_settings['permanent_building_fund_tax'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Idaho deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][id_deduction]" value="' . esc_attr($id_deduction) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Permanent building fund tax (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][permanent_building_fund_tax]" value="' . esc_attr($pbf_tax) . '" /></div>';
                } elseif ($code === 'IA') {
                    $ia_personal_credit = isset($state_settings['ia_personal_credit']) ? $state_settings['ia_personal_credit'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Iowa personal credit (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][ia_personal_credit]" value="' . esc_attr($ia_personal_credit) . '" /></div>';
                } elseif ($code === 'CT') {
                    $ct_deduction = isset($state_settings['ct_deduction']) ? $state_settings['ct_deduction'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Connecticut deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][ct_deduction]" value="' . esc_attr($ct_deduction) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                } elseif ($code === 'AR') {
                    $ar_tax_credits = isset($state_settings['ar_tax_credits']) ? $state_settings['ar_tax_credits'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Arkansas tax credits (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][ar_tax_credits]" value="' . esc_attr($ar_tax_credits) . '" /></div>';
                } elseif ($code === 'GE') {
                    $ge_deduction = isset($state_settings['ge_deduction']) ? $state_settings['ge_deduction'] : '';
                    $ge_credit = isset($state_settings['ge_credit']) ? $state_settings['ge_credit'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Georgia deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][ge_deduction]" value="' . esc_attr($ge_deduction) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Georgia credit (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][ge_credit]" value="' . esc_attr($ge_credit) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                } elseif ($code === 'MO') {
                    $income_ranges = isset($state_settings['income_range_brackets']) ? $state_settings['income_range_brackets'] : [];
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Missouri deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                    echo '</div>';
                    echo '<div class="ustc2025-row">';
                    echo '<div class="ustc2025-col full-width"><h4>' . esc_html__('Resident tax brackets', 'ustc2025') . '</h4></div>';
                } elseif ($code === 'VA') {
                    $va_personal_deduction = isset($state_settings['va_personal_deduction']) ? $state_settings['va_personal_deduction'] : '';
                    $va_low_income_credit = isset($state_settings['va_low_income_credit']) ? $state_settings['va_low_income_credit'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Virginia deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Virginia personal deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][va_personal_deduction]" value="' . esc_attr($va_personal_deduction) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Virginia low income credit (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][va_low_income_credit]" value="' . esc_attr($va_low_income_credit) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                } elseif ($code === 'KY') {
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Kentucky standard deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Kentucky personal credit (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" /></div>';
                } elseif ($code === 'LA') {
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Louisiana standard deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                } elseif ($code === 'CO') {
                    $colorado_deduction = isset($state_settings['colorado_deduction']) ? $state_settings['colorado_deduction'] : '';
                    $resident_flat_rate = isset($state_settings['resident_flat_rate']) ? $state_settings['resident_flat_rate'] : '';
                    $non_resident_flat_rate = isset($state_settings['non_resident_flat_rate']) ? $state_settings['non_resident_flat_rate'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('State deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Personal credit (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Colorado deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][colorado_deduction]" value="' . esc_attr($colorado_deduction) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Resident flat rate (%)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][resident_flat_rate]" value="' . esc_attr($resident_flat_rate) . '" /><small>' . esc_html__('Enter percentage (example: 4.40 for 4.40%).', 'ustc2025') . '</small></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Non-resident flat rate (%)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][non_resident_flat_rate]" value="' . esc_attr($non_resident_flat_rate) . '" /><small>' . esc_html__('Enter percentage (example: 4.25 for 4.25%).', 'ustc2025') . '</small></div>';
                } elseif ($code === 'RI') {
                    $rh_personal_deduction_res = isset($state_settings['rh_personal_deduction_res']) ? $state_settings['rh_personal_deduction_res'] : '';
                    $rh_personal_deduction_nonres = isset($state_settings['rh_personal_deduction_nonres']) ? $state_settings['rh_personal_deduction_nonres'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Rhode Island resident personal deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][rh_personal_deduction_res]" value="' . esc_attr($rh_personal_deduction_res) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Rhode Island non-resident personal deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][rh_personal_deduction_nonres]" value="' . esc_attr($rh_personal_deduction_nonres) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][deduction_resident]" value="' . esc_attr($rh_personal_deduction_res) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][deduction_nonresident]" value="' . esc_attr($rh_personal_deduction_nonres) . '" />';
                } elseif ($code === 'WI') {
                    $wisconsin_deduction = isset($state_settings['wisconsin_deduction']) ? $state_settings['wisconsin_deduction'] : '';
                    $non_resident_wisconsin_deduction = isset($state_settings['non_resident_wisconsin_deduction']) ? $state_settings['non_resident_wisconsin_deduction'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Wisconsin resident deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][wisconsin_deduction]" value="' . esc_attr($wisconsin_deduction) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Wisconsin non-resident deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][non_resident_wisconsin_deduction]" value="' . esc_attr($non_resident_wisconsin_deduction) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][deduction_resident]" value="' . esc_attr($wisconsin_deduction) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][deduction_nonresident]" value="' . esc_attr($non_resident_wisconsin_deduction) . '" />';
                } elseif ($code === 'NY') {
                    $personal_credit_brackets = isset($state_settings['personal_credit_brackets']) ? $state_settings['personal_credit_brackets'] : [];
                    echo '<div class="ustc2025-col"><label>' . esc_html__('New York deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                } elseif ($code === 'SC') {
                    $sc_resident_deduction = isset($state_settings['sc_resident_deduction']) ? $state_settings['sc_resident_deduction'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('South Carolina resident deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][sc_resident_deduction]" value="' . esc_attr($sc_resident_deduction) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                } elseif ($code === 'VT') {
                    $vermont_deduction = isset($state_settings['vermont_deduction']) ? $state_settings['vermont_deduction'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Vermont deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][vermont_deduction]" value="' . esc_attr($vermont_deduction) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                } elseif ($code === 'MT') {
                    $montana_deduction = isset($state_settings['montana_deduction']) ? $state_settings['montana_deduction'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Montana deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][montana_deduction]" value="' . esc_attr($montana_deduction) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                } elseif ($code === 'OH') {
                    $ohio_deduction = isset($state_settings['ohio_deduction']) ? $state_settings['ohio_deduction'] : '';
                    $ohio_tax_addon = isset($state_settings['ohio_tax_addon']) ? $state_settings['ohio_tax_addon'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Ohio deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][ohio_deduction]" value="' . esc_attr($ohio_deduction) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Ohio tax addon (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][ohio_tax_addon]" value="' . esc_attr($ohio_tax_addon) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                } elseif ($code === 'OR') {
                    $or_resident_deduction = isset($state_settings['or_resident_deduction']) ? $state_settings['or_resident_deduction'] : '';
                    $or_personal_exemption = isset($state_settings['or_personal_exemption']) ? $state_settings['or_personal_exemption'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Oregon resident deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][or_resident_deduction]" value="' . esc_attr($or_resident_deduction) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Oregon personal exemption credit (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][or_personal_exemption]" value="' . esc_attr($or_personal_exemption) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                } elseif ($code === 'IL') {
                    $illinois_deduction = isset($state_settings['illinois_deduction']) ? $state_settings['illinois_deduction'] : '';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Illinois deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][illinois_deduction]" value="' . esc_attr($illinois_deduction) . '" /></div>';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" />';
                    echo '<input type="hidden" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" />';
                } else {
                    echo '<div class="ustc2025-col"><label>' . esc_html__('State deduction (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][state_deduction]" value="' . esc_attr($state_settings['state_deduction']) . '" /></div>';
                    echo '<div class="ustc2025-col"><label>' . esc_html__('Personal credit (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][personal_credit]" value="' . esc_attr($state_settings['personal_credit']) . '" /></div>';
                    if ($code === 'MD') {
                        echo '<div class="ustc2025-col"><label>' . esc_html__('Poverty credit threshold (USD)', 'ustc2025') . '</label><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][poverty_credit]" value="' . esc_attr($state_settings['poverty_credit']) . '" /></div>';
                    }
                }
                echo '</div>';
                echo '<div class="ustc2025-row">';
                echo '<div class="ustc2025-col"><label>' . esc_html__('Calculation mode', 'ustc2025') . '</label><select class="ustc-calculation-mode" data-target="' . esc_attr($code) . '" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][calculation_mode]">';
                echo '<option value="progressive_brackets"' . selected($state_settings['calculation_mode'], 'progressive_brackets', false) . '>' . esc_html__('Progressive brackets', 'ustc2025') . '</option>';
                echo '<option value="flat_rate"' . selected($state_settings['calculation_mode'], 'flat_rate', false) . '>' . esc_html__('Flat rate', 'ustc2025') . '</option>';
                echo '</select></div>';
                echo '<div class="ustc2025-col ustc-flat-rate" data-state="' . esc_attr($code) . '"><label>' . esc_html__('Flat rate (%)', 'ustc2025') . '</label><input type="number" step="0.0001" name="' . esc_attr($this->option_state) . '[' . esc_attr($code) . '][flat_rate]" value="' . esc_attr($state_settings['flat_rate']) . '" /></div>';
                echo '</div>';

                echo '<div class="ustc2025-brackets" data-state="' . esc_attr($code) . '">';
                $bracket_title = $code === 'MO' ? esc_html__('Tax brackets (resident)', 'ustc2025') : esc_html__('Tax brackets', 'ustc2025');
                echo '<h4>' . $bracket_title . '</h4>';
                echo '<table class="widefat fixed" cellspacing="0">';
                echo '<thead><tr><th>' . esc_html__('Min income', 'ustc2025') . '</th><th>' . esc_html__('Max income', 'ustc2025') . '</th><th>' . esc_html__('Base tax', 'ustc2025') . '</th><th>' . esc_html__('Rate (%)', 'ustc2025') . '</th><th>' . esc_html__('Actions', 'ustc2025') . '</th></tr></thead>';
                echo '<tbody>';
                $index = 0;
                foreach ($state_settings['brackets'] as $row) {
                    echo $this->render_bracket_row($code, $index, $row);
                    $index++;
                }
                echo '</tbody>';
                echo '</table>';
                echo '<p><button type="button" class="button ustc-add-bracket" data-state="' . esc_attr($code) . '">' . esc_html__('Add bracket', 'ustc2025') . '</button></p>';
                echo '</div>';

                if ($code === 'MO') {
                    $income_ranges = !empty($income_ranges) ? $income_ranges : (isset($state_settings['income_range_brackets']) ? $state_settings['income_range_brackets'] : []);
                    echo '<div class="ustc2025-brackets ustc2025-income-ranges" data-state="' . esc_attr($code) . '">';
                    echo '<h4>' . esc_html__('Non-resident income range brackets', 'ustc2025') . '</h4>';
                    echo '<table class="widefat fixed" cellspacing="0">';
                    echo '<thead><tr><th>' . esc_html__('Min income', 'ustc2025') . '</th><th>' . esc_html__('Max income', 'ustc2025') . '</th><th>' . esc_html__('Rate (%)', 'ustc2025') . '</th><th>' . esc_html__('Actions', 'ustc2025') . '</th></tr></thead>';
                    echo '<tbody>';
                    $idx = 0;
                    foreach ($income_ranges as $row) {
                        echo $this->render_income_range_row($code, $idx, $row);
                        $idx++;
                    }
                    echo '</tbody>';
                    echo '</table>';
                    echo '<p><button type="button" class="button ustc-add-income-range" data-state="' . esc_attr($code) . '">' . esc_html__('Add income range', 'ustc2025') . '</button></p>';
                    echo '</div>';
                }
                if ($code === 'NY') {
                    $personal_credit_brackets = !empty($personal_credit_brackets) ? $personal_credit_brackets : (isset($state_settings['personal_credit_brackets']) ? $state_settings['personal_credit_brackets'] : []);
                    echo '<div class="ustc2025-brackets ustc2025-personal-credit-brackets" data-state="' . esc_attr($code) . '">';
                    echo '<h4>' . esc_html__('Personal credit brackets (based on total income)', 'ustc2025') . '</h4>';
                    echo '<table class="widefat fixed" cellspacing="0">';
                    echo '<thead><tr><th>' . esc_html__('Min income', 'ustc2025') . '</th><th>' . esc_html__('Max income', 'ustc2025') . '</th><th>' . esc_html__('Personal credit (USD)', 'ustc2025') . '</th><th>' . esc_html__('Actions', 'ustc2025') . '</th></tr></thead>';
                    echo '<tbody>';
                    $idx = 0;
                    foreach ($personal_credit_brackets as $row) {
                        echo $this->render_personal_credit_row($code, $idx, $row);
                        $idx++;
                    }
                    echo '</tbody>';
                    echo '</table>';
                    echo '<p><button type="button" class="button ustc-add-personal-credit" data-state="' . esc_attr($code) . '">' . esc_html__('Add personal credit bracket', 'ustc2025') . '</button></p>';
                    echo '</div>';
                }
                echo '</div>';
            }
            submit_button();
            echo '</form>';
            ob_start();
            ?>
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    function updateMode(state) {
                        const select = document.querySelector('.ustc-calculation-mode[data-target="' + state + '"]');
                        const flat = document.querySelector('.ustc-flat-rate[data-state="' + state + '"]');
                        const brackets = document.querySelector('.ustc2025-brackets[data-state="' + state + '"]');
                        if (!select) return;
                        const mode = select.value;
                        if (mode === 'flat_rate') {
                            if (flat) flat.style.display = 'block';
                            if (brackets) brackets.style.display = 'none';
                        } else {
                            if (flat) flat.style.display = 'none';
                            if (brackets) brackets.style.display = 'block';
                        }
                    }

                    document.querySelectorAll('.ustc-calculation-mode').forEach(function (sel) {
                        updateMode(sel.dataset.target);
                        sel.addEventListener('change', function () {
                            updateMode(this.dataset.target);
                        });
                    });

                    document.body.addEventListener('click', function (e) {
                        if (e.target.classList.contains('ustc-add-bracket')) {
                            const state = e.target.dataset.state;
                            const table = document.querySelector('.ustc2025-brackets[data-state="' + state + '"] tbody');
                            if (!table) return;
                            const idx = table.querySelectorAll('tr').length;
                            const row = document.createElement('tr');
                            row.innerHTML = '<td><input type="number" step="0.01" name="<?php echo esc_js($this->option_state); ?>[' + state + '][brackets][' + idx + '][min_income]" /></td>' +
                                '<td><input type="number" step="0.01" name="<?php echo esc_js($this->option_state); ?>[' + state + '][brackets][' + idx + '][max_income]" /></td>' +
                                '<td><input type="number" step="0.01" name="<?php echo esc_js($this->option_state); ?>[' + state + '][brackets][' + idx + '][base_tax]" /></td>' +
                                '<td><input type="number" step="0.0001" name="<?php echo esc_js($this->option_state); ?>[' + state + '][brackets][' + idx + '][rate]" /></td>' +
                                '<td><button type="button" class="button link-delete ustc-remove-bracket"><?php echo esc_js(__('Remove', 'ustc2025')); ?></button></td>';
                            table.appendChild(row);
                        }
                        if (e.target.classList.contains('ustc-add-income-range')) {
                            const state = e.target.dataset.state;
                            const table = document.querySelector('.ustc2025-income-ranges[data-state="' + state + '"] tbody');
                            if (!table) return;
                            const idx = table.querySelectorAll('tr').length;
                            const row = document.createElement('tr');
                            row.innerHTML = '<td><input type="number" step="0.01" name="<?php echo esc_js($this->option_state); ?>[' + state + '][income_range_brackets][' + idx + '][min_income]" /></td>' +
                                '<td><input type="number" step="0.01" name="<?php echo esc_js($this->option_state); ?>[' + state + '][income_range_brackets][' + idx + '][max_income]" /></td>' +
                                '<td><input type="number" step="0.0001" name="<?php echo esc_js($this->option_state); ?>[' + state + '][income_range_brackets][' + idx + '][rate]" /></td>' +
                                '<td><button type="button" class="button link-delete ustc-remove-income-range"><?php echo esc_js(__('Remove', 'ustc2025')); ?></button></td>';
                            table.appendChild(row);
                        }
                        if (e.target.classList.contains('ustc-remove-bracket')) {
                            const row = e.target.closest('tr');
                            if (row) row.remove();
                        }
                        if (e.target.classList.contains('ustc-remove-income-range')) {
                            const row = e.target.closest('tr');
                            if (row) row.remove();
                        }
                        if (e.target.classList.contains('ustc-add-personal-credit')) {
                            const state = e.target.dataset.state;
                            const table = document.querySelector('.ustc2025-personal-credit-brackets[data-state="' + state + '"] tbody');
                            if (!table) return;
                            const idx = table.querySelectorAll('tr').length;
                            const row = document.createElement('tr');
                            row.innerHTML = '<td><input type="number" step="0.01" name="<?php echo esc_js($this->option_state); ?>[' + state + '][personal_credit_brackets][' + idx + '][min_income]" /></td>' +
                                '<td><input type="number" step="0.01" name="<?php echo esc_js($this->option_state); ?>[' + state + '][personal_credit_brackets][' + idx + '][max_income]" /></td>' +
                                '<td><input type="number" step="0.01" name="<?php echo esc_js($this->option_state); ?>[' + state + '][personal_credit_brackets][' + idx + '][credit]" /></td>' +
                                '<td><button type="button" class="button link-delete ustc-remove-personal-credit"><?php echo esc_js(__('Remove', 'ustc2025')); ?></button></td>';
                            table.appendChild(row);
                        }
                        if (e.target.classList.contains('ustc-remove-personal-credit')) {
                            const row = e.target.closest('tr');
                            if (row) row.remove();
                        }
                    });
                });
            </script>
            <?php
            echo ob_get_clean();
            echo '</div>';
        } else {
            $this->render_control_tool($admin_year);
        }
        echo '</div>';
    }

    private function render_bracket_row($state_code, $index, $row)
    {
        $min = isset($row['min_income']) ? $row['min_income'] : '';
        $max = isset($row['max_income']) ? $row['max_income'] : '';
        $base = isset($row['base_tax']) ? $row['base_tax'] : '';
        $rate = isset($row['rate']) ? $row['rate'] : '';
        $html = '<tr>';
        $html .= '<td><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($state_code) . '][brackets][' . esc_attr($index) . '][min_income]" value="' . esc_attr($min) . '" /></td>';
        $html .= '<td><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($state_code) . '][brackets][' . esc_attr($index) . '][max_income]" value="' . esc_attr($max) . '" /></td>';
        $html .= '<td><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($state_code) . '][brackets][' . esc_attr($index) . '][base_tax]" value="' . esc_attr($base) . '" /></td>';
        $html .= '<td><input type="number" step="0.0001" name="' . esc_attr($this->option_state) . '[' . esc_attr($state_code) . '][brackets][' . esc_attr($index) . '][rate]" value="' . esc_attr($rate) . '" /></td>';
        $html .= '<td><button type="button" class="button link-delete ustc-remove-bracket">' . esc_html__('Remove', 'ustc2025') . '</button></td>';
        $html .= '</tr>';
        return $html;
    }

    private function render_income_range_row($state_code, $index, $row)
    {
        $min = isset($row['min_income']) ? $row['min_income'] : '';
        $max = isset($row['max_income']) ? $row['max_income'] : '';
        $rate = isset($row['rate']) ? $row['rate'] : '';
        $html = '<tr>';
        $html .= '<td><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($state_code) . '][income_range_brackets][' . esc_attr($index) . '][min_income]" value="' . esc_attr($min) . '" /></td>';
        $html .= '<td><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($state_code) . '][income_range_brackets][' . esc_attr($index) . '][max_income]" value="' . esc_attr($max) . '" /></td>';
        $html .= '<td><input type="number" step="0.0001" name="' . esc_attr($this->option_state) . '[' . esc_attr($state_code) . '][income_range_brackets][' . esc_attr($index) . '][rate]" value="' . esc_attr($rate) . '" /></td>';
        $html .= '<td><button type="button" class="button link-delete ustc-remove-income-range">' . esc_html__('Remove', 'ustc2025') . '</button></td>';
        $html .= '</tr>';
        return $html;
    }

    private function render_personal_credit_row($state_code, $index, $row)
    {
        $min = isset($row['min_income']) ? $row['min_income'] : '';
        $max = isset($row['max_income']) ? $row['max_income'] : '';
        $credit = isset($row['credit']) ? $row['credit'] : '';
        $html = '<tr>';
        $html .= '<td><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($state_code) . '][personal_credit_brackets][' . esc_attr($index) . '][min_income]" value="' . esc_attr($min) . '" /></td>';
        $html .= '<td><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($state_code) . '][personal_credit_brackets][' . esc_attr($index) . '][max_income]" value="' . esc_attr($max) . '" /></td>';
        $html .= '<td><input type="number" step="0.01" name="' . esc_attr($this->option_state) . '[' . esc_attr($state_code) . '][personal_credit_brackets][' . esc_attr($index) . '][credit]" value="' . esc_attr($credit) . '" /></td>';
        $html .= '<td><button type="button" class="button link-delete ustc-remove-personal-credit">' . esc_html__('Remove', 'ustc2025') . '</button></td>';
        $html .= '</tr>';
        return $html;
    }

    private function render_control_tool($admin_year = self::DEFAULT_YEAR)
    {
        $year = $this->normalize_year(isset($_POST['ustc_control_year']) ? $_POST['ustc_control_year'] : $admin_year);
        $gross = isset($_POST['ustc_control_gross']) ? floatval($_POST['ustc_control_gross']) : '';
        $fwh = isset($_POST['ustc_control_fwh']) ? floatval($_POST['ustc_control_fwh']) : '';
        $swh = isset($_POST['ustc_control_swh']) ? floatval($_POST['ustc_control_swh']) : '';
        $state = isset($_POST['ustc_control_state']) ? sanitize_text_field($_POST['ustc_control_state']) : 'Arizona';
        $residency = isset($_POST['ustc_control_residency']) ? sanitize_text_field($_POST['ustc_control_residency']) : 'resident';

        echo '<div class="ustc2025-card">';
        echo '<div class="ustc2025-header">' . esc_html__('Control / Manual Check', 'ustc2025') . '</div>';
        echo '<form method="post">';
        echo '<div class="ustc2025-row">';
        echo '<div class="ustc2025-col"><label>' . esc_html__('Tax year', 'ustc2025') . '</label><select name="ustc_control_year" required>';
        foreach (self::YEARS as $y) {
            echo '<option value="' . esc_attr($y) . '"' . selected($year, $y, false) . '>' . esc_html($y) . '</option>';
        }
        echo '</select></div>';
        echo '<div class="ustc2025-col"><label>' . esc_html__('Gross income', 'ustc2025') . '</label><input type="number" name="ustc_control_gross" step="0.01" required value="' . esc_attr($gross) . '" /></div>';
        echo '<div class="ustc2025-col"><label>' . esc_html__('Federal withholding', 'ustc2025') . '</label><input type="number" name="ustc_control_fwh" step="0.01" required value="' . esc_attr($fwh) . '" /></div>';
        echo '<div class="ustc2025-col"><label>' . esc_html__('State withholding', 'ustc2025') . '</label><input type="number" name="ustc_control_swh" step="0.01" required value="' . esc_attr($swh) . '" /></div>';
        echo '</div>';
        echo '<div class="ustc2025-row">';
        echo '<div class="ustc2025-col"><label>' . esc_html__('State', 'ustc2025') . '</label><select name="ustc_control_state">';
        foreach ($this->states_info as $st) {
            echo '<option value="' . esc_attr($st['name']) . '"' . selected($state, $st['name'], false) . '>' . esc_html($st['name']) . '</option>';
        }
        echo '</select></div>';
        echo '<div class="ustc2025-col"><label>' . esc_html__('Residency', 'ustc2025') . '</label><select name="ustc_control_residency">';
        echo '<option value="resident"' . selected($residency, 'resident', false) . '>' . esc_html__('Resident', 'ustc2025') . '</option>';
        echo '<option value="nonresident"' . selected($residency, 'nonresident', false) . '>' . esc_html__('Non-resident', 'ustc2025') . '</option>';
        echo '</select></div>';
        echo '</div>';
        submit_button(__('Run calculation', 'ustc2025'));
        echo '</form>';

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ustc_control_gross'])) {
            $federal = $this->calculate_federal_for_year($year, $gross, $fwh, $swh, $residency);
            $state_result = $this->calculate_state_for_year($year, $state, $gross, $swh, $residency, $federal);
            echo '<div class="ustc2025-breakdown">';
            echo '<p><strong>' . esc_html(sprintf(__('Tax year %d', 'ustc2025'), $year)) . '</strong></p>';
            echo '<h4>' . esc_html__('Federal breakdown', 'ustc2025') . '</h4>';
            echo wp_kses_post($this->format_breakdown($federal['breakdown']));
            echo '<p><strong>' . esc_html__('Tax', 'ustc2025') . ':</strong> ' . esc_html(number_format($federal['tax'], 2)) . '</p>';
            echo '<p><strong>' . esc_html__('Difference', 'ustc2025') . ':</strong> ' . esc_html(number_format($federal['tax_diff'], 2)) . '</p>';
            echo '<p><strong>' . esc_html($this->get_result_label('federal', $federal['tax_diff'])) . '</strong> ' . $this->format_result_message($federal['tax_diff']) . '</p>';
            echo '<h4>' . esc_html__('State breakdown', 'ustc2025') . '</h4>';
            echo wp_kses_post($this->format_breakdown($state_result['breakdown']));
            echo '<p><strong>' . esc_html__('Tax', 'ustc2025') . ':</strong> ' . esc_html(number_format($state_result['tax'], 2)) . '</p>';
            echo '<p><strong>' . esc_html__('Difference', 'ustc2025') . ':</strong> ' . esc_html(number_format($state_result['tax_diff'], 2)) . '</p>';
            echo '<p><strong>' . esc_html($this->get_result_label('state', $state_result['tax_diff'], !empty($state_result['na']))) . '</strong> ' . $this->format_result_message($state_result['tax_diff'], !empty($state_result['na'])) . '</p>';
            echo '</div>';
        }
        echo '</div>';
    }

    private function format_breakdown($lines)
    {
        if (empty($lines)) {
            return '<p>' . esc_html__('No breakdown available.', 'ustc2025') . '</p>';
        }
        $html = '<ul>';
        foreach ($lines as $line) {
            $html .= '<li>' . esc_html($line) . '</li>';
        }
        $html .= '</ul>';
        return $html;
    }

    public function render_shortcode($atts)
    {
        // Only handle a submission meant for this edition (live and test can share a page).
        $posted_instance = isset($_POST['ustc_instance']) ? sanitize_text_field($_POST['ustc_instance']) : 'live';
        $is_submit = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ustc_calculate']) && $posted_instance === $this->edition;
        $year = $this->normalize_year(isset($_POST['TaxYear']) && $posted_instance === $this->edition ? $_POST['TaxYear'] : self::DEFAULT_YEAR);
        $gross = isset($_POST['GrossIncome']) ? floatval($_POST['GrossIncome']) : '';
        $fwh = isset($_POST['FederalWithholding']) ? floatval($_POST['FederalWithholding']) : '';
        $swh = isset($_POST['StateWithholding']) ? floatval($_POST['StateWithholding']) : '';
        $state = isset($_POST['state']) ? sanitize_text_field($_POST['state']) : '';

        ob_start();
        echo '<div class="ustc2025-wrapper">';
        echo '<div class="ustc2025-card ustc2025-form">';
        echo '<div class="ustc2025-form-header">' . esc_html__('US Tax Refund Calculator', 'ustc2025') . ($this->edition === 'test' ? ' (TEST)' : '') . '</div>';
        echo '<form method="post">';
        echo '<input type="hidden" name="ustc_instance" value="' . esc_attr($this->edition) . '" />';
        echo '<div class="ustc2025-form-grid">';
        echo '<div class="ustc2025-field"><label>' . esc_html__('Tax year', 'ustc2025') . '</label>';
        echo '<select name="TaxYear" required>';
        foreach (self::YEARS as $y) {
            echo '<option value="' . esc_attr($y) . '"' . selected($year, $y, false) . '>' . esc_html($y) . '</option>';
        }
        echo '</select></div>';
        echo '<div class="ustc2025-field"><label>' . esc_html__('Total income (USD)', 'ustc2025') . '</label>';
        echo '<input type="number" name="GrossIncome" step="0.01" min="0" required value="' . esc_attr($gross) . '" /></div>';
        echo '<div class="ustc2025-field"><label>' . esc_html__('Federal withholding (USD)', 'ustc2025') . '</label>';
        echo '<input type="number" name="FederalWithholding" step="0.01" min="0" required value="' . esc_attr($fwh) . '" /></div>';
        echo '<div class="ustc2025-field"><label>' . esc_html__('State', 'ustc2025') . '</label>';
        echo '<select name="state" required>';
        echo '<option value="" disabled ' . selected('', $state, false) . '>' . esc_html__('— Choose a state —', 'ustc2025') . '</option>';
        foreach ($this->states_info as $st) {
            echo '<option value="' . esc_attr($st['name']) . '"' . selected($state, $st['name'], false) . '>' . esc_html($st['name']) . '</option>';
        }
        echo '</select></div>';
        echo '<div class="ustc2025-field"><label>' . esc_html__('State withholding (USD)', 'ustc2025') . '</label>';
        echo '<input type="number" name="StateWithholding" step="0.01" min="0" value="' . esc_attr($swh) . '" /></div>';
        echo '</div>';
        if ($state === 'New York') {
            echo '<div class="ustc2025-disclaimer">' . esc_html__('If you paid New York local tax, please contact us for more detailed calculation.', 'ustc2025') . '</div>';
        }
        echo '<div class="ustc2025-actions">';
        echo '<button class="ustc2025-button" type="submit" name="ustc_calculate" value="1">' . esc_html__('Calculate', 'ustc2025') . '</button>';
        echo '<button class="ustc2025-reset" type="reset">' . esc_html__('Reset', 'ustc2025') . '</button>';
        echo '</div>';
        echo '</form>';
        echo '</div>';

        if ($is_submit) {
            $federal_resident = $this->calculate_federal_for_year($year, $gross, $fwh, $swh, 'resident');
            $federal_nonresident = $this->calculate_federal_for_year($year, $gross, $fwh, $swh, 'nonresident');
            $state_resident = $this->calculate_state_for_year($year, $state, $gross, $swh, 'resident', $federal_resident);
            $state_nonresident = $this->calculate_state_for_year($year, $state, $gross, $swh, 'nonresident', $federal_nonresident);

            $state_resident = !empty($state_resident) ? $state_resident : $state_nonresident;
            $state_nonresident = !empty($state_nonresident) ? $state_nonresident : $state_resident;

            $state_code = $this->get_state_code_by_name($state);

            echo '<div class="ustc2025-results">';
            echo $this->render_result_column(__('Non resident', 'ustc2025'), $federal_nonresident, $state_nonresident);
            echo $this->render_result_column(__('Resident', 'ustc2025'), $federal_resident, $state_resident);
            echo '</div>';
        }

        echo '</div>';

        return ob_get_clean();
    }

    private function render_result_column($title, $federal, $state)
    {
        $html = '<div class="ustc2025-card ustc2025-column">';
        $html .= '<h3>' . esc_html($title) . '</h3>';
        $html .= '<p><strong>' . esc_html($this->get_result_label('federal', $federal['tax_diff'])) . '</strong> ' . $this->format_result_message($federal['tax_diff']) . '</p>';
        $html .= '<p><strong>' . esc_html($this->get_result_label('state', $state['tax_diff'], !empty($state['na']))) . '</strong> ' . $this->format_result_message($state['tax_diff'], !empty($state['na'])) . '</p>';
        $html .= '</div>';
        return $html;
    }

    private function get_result_label($type, $tax_diff, $is_na = false)
    {
        if ($is_na) {
            return $type === 'federal' ? __('Federal Tax:', 'ustc2025') : __('State Tax:', 'ustc2025');
        }
        $is_refund = $tax_diff < 0;

        if ($type === 'federal') {
            return $is_refund ? __('Federal Tax Refund:', 'ustc2025') : __('Federal Tax Owed:', 'ustc2025');
        }

        return $is_refund ? __('State Tax Refund:', 'ustc2025') : __('State Tax Owed:', 'ustc2025');
    }

    /**
     * Whole dollars for display: half up on the absolute value (0.01-0.49 down,
     * 0.50-0.99 up). Rounding to 6 decimals first removes float noise such as
     * 0.29 + 0.21 = 0.49999999999999994, which must count as 0.50.
     */
    private function display_amount($tax_diff)
    {
        return round(round(abs((float) $tax_diff), 6), 0, PHP_ROUND_HALF_UP);
    }

    private function format_result_message($tax_diff, $is_na = false)
    {
        if ($is_na) {
            return esc_html__('N/A', 'ustc2025');
        }
        $class = $tax_diff > 0 ? 'ustc2025-owe' : 'ustc2025-refund';
        $message = $tax_diff > 0 ? __('', 'ustc2025') : __('', 'ustc2025');
        $amount = number_format($this->display_amount($tax_diff), 0);
        return '<span class="' . esc_attr($class) . '">' . esc_html($message . ' ' . $amount . ' USD') . '</span>';
    }

    private function calculate_federal_for_year($year, $gross, $federal_withholding, $state_withholding, $residency)
    {
        if ($year === 2026) {
            return $this->calculate_federal_2026($gross, $federal_withholding, $state_withholding, $residency, $this->get_federal_settings_2026());
        }
        return $this->calculate_federal($gross, $federal_withholding, $state_withholding, $residency, $this->get_federal_settings());
    }

    private function calculate_state_for_year($year, $state_name, $gross, $withholding, $residency, $federal_result)
    {
        $code = $this->get_state_code_by_name($state_name);
        if ($code === '') {
            return ['tax' => 0, 'tax_diff' => 0, 'breakdown' => [__('Unknown state.', 'ustc2025')], 'na' => true];
        }
        if ($year === 2026) {
            $all = $this->get_state_settings_2026();
            return $this->calculate_state_2026($code, $gross, $withholding, $residency, $all[$code], $federal_result);
        }
        if (in_array($code, $this->states_new_in_2026, true)) {
            return ['tax' => 0, 'tax_diff' => 0, 'breakdown' => [sprintf(__('No %1$d rules for %2$s.', 'ustc2025'), $year, $state_name)], 'na' => true];
        }
        $settings = $this->get_state_settings();
        return $this->calculate_state($state_name, $gross, $withholding, $residency, $this->get_state_settings_by_name($state_name, $settings), $federal_result);
    }

    private function calculate_federal($gross, $federal_withholding, $state_withholding, $residency, $settings)
    {
        $breakdown = [];
        $std_deduction = floatval($settings['std_deduction']);
        if ($residency === 'resident') {
            $agi = $gross - $std_deduction;
            $breakdown[] = sprintf(__('AGI = GrossIncome (%s) - StdDeduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($std_deduction, 2), number_format($agi, 2));
        } else {
            $agi = $gross - $state_withholding;
            $breakdown[] = sprintf(__('TaxableIncome = TotalIncome (%s) - StateWithholding (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($state_withholding, 2), number_format($agi, 2));
        }
        if ($agi < 0) {
            $agi = 0;
        }
        // Same brackets for residents and non-residents (non-residents used to stop at 24%,
        // leaving income above 197,300 untaxed).
        $brackets = [
            ['limit' => 11925, 'rate' => 0.10],
            ['limit' => 48475, 'rate' => 0.12],
            ['limit' => 103350, 'rate' => 0.22],
            ['limit' => 197300, 'rate' => 0.24],
            ['limit' => 250525, 'rate' => 0.32],
            ['limit' => 626350, 'rate' => 0.35],
            ['limit' => null, 'rate' => 0.37],
        ];
        $tax_data = $this->progressive_tax($agi, $brackets);
        $breakdown = array_merge($breakdown, $tax_data['breakdown']);
        $tax = $tax_data['tax'];
        $tax_diff = $tax - $federal_withholding;
        $breakdown[] = sprintf(__('Tax - FederalWithholding = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($federal_withholding, 2), number_format($tax_diff, 2));
        return [
            'tax' => $tax,
            'tax_diff' => $tax_diff,
            'breakdown' => $breakdown,
        ];
    }

    private function progressive_tax($income, $brackets)
    {
        $tax = 0;
        $prev_limit = 0;
        $lines = [];
        foreach ($brackets as $index => $bracket) {
            $limit = $bracket['limit'];
            $rate = $bracket['rate'];
            if ($limit !== null && $income > $limit) {
                $portion = $limit - $prev_limit;
                $tax += $portion * $rate;
                $lines[] = sprintf(__('Bracket %s: (%s - %s) * %s = %s', 'ustc2025'), $index + 1, number_format($limit, 2), number_format($prev_limit, 2), $rate, number_format($portion * $rate, 2));
                $prev_limit = $limit;
            } else {
                $portion = max(0, $income - $prev_limit);
                $tax += $portion * $rate;
                $lines[] = sprintf(__('Bracket %s: (%s - %s) * %s = %s', 'ustc2025'), $index + 1, number_format($income, 2), number_format($prev_limit, 2), $rate, number_format($portion * $rate, 2));
                break;
            }
        }
        return ['tax' => $tax, 'breakdown' => $lines];
    }

    private function calculate_state($state, $gross, $withholding, $residency, $settings, $federal_result = null)
    {
        $breakdown = [];
        $code = $this->get_state_code_by_name($state);
        if ($code === 'AL') {
            return $this->alabama_tax($gross, $withholding, $residency, $settings, $federal_result);
        }
        if ($code === 'AR') {
            return $this->arkansas_tax($gross, $withholding, $settings, $residency);
        }
        if ($code === 'CA') {
            return $this->california_tax($gross, $withholding, $settings, $breakdown);
        }
        if ($code === 'CT') {
            return $this->connecticut_tax($gross, $withholding, $settings, $residency);
        }
        if ($code === 'CO') {
            return $this->colorado_tax($gross, $withholding, $residency, $settings);
        }
        if ($code === 'HI') {
            return $this->hawaii_tax($gross, $withholding, $residency, $settings);
        }
        if ($code === 'OR') {
            return $this->oregon_tax($gross, $withholding, $residency, $settings, $federal_result);
        }
        if ($code === 'MN') {
            return $this->minnesota_tax($gross, $withholding, $residency, $settings);
        }
        if ($code === 'GE') {
            return $this->georgia_tax($gross, $withholding, $residency, $settings);
        }
        if ($code === 'DC') {
            $breakdown[] = __('Full refund of state withholding applied.', 'ustc2025');
            return ['tax' => 0, 'tax_diff' => -$withholding, 'breakdown' => $breakdown];
        }
        if (in_array($code, ['AK', 'FL', 'NV', 'NH', 'SD', 'TN', 'TX', 'WA', 'WY'], true)) {
            $breakdown[] = __('No state income tax; full refund of state withholding applied.', 'ustc2025');
            return ['tax' => 0, 'tax_diff' => -$withholding, 'breakdown' => $breakdown];
        }
        if ($code === 'ME') {
            return $this->maine_tax($gross, $withholding, $residency, $settings, $breakdown);
        }
        if ($code === 'ID') {
            return $this->idaho_tax($gross, $withholding, $residency, $settings, $breakdown);
        }
        if ($code === 'IA') {
            return $this->iowa_tax($gross, $withholding, $residency, $settings, $breakdown);
        }
        if ($code === 'KY') {
            return $this->kentucky_tax($gross, $withholding, $settings, $breakdown);
        }
        if ($code === 'LA') {
            return $this->louisiana_tax($gross, $withholding, $settings, $breakdown);
        }
        if ($code === 'ND') {
            return $this->north_dakota_tax($gross, $withholding, $residency, $settings, $breakdown);
        }
        if ($code === 'PA') {
            return $this->pennsylvania_tax($gross, $withholding, $settings, $breakdown);
        }
        if ($code === 'MO') {
            return $this->missouri_tax($gross, $withholding, $residency, $settings, $federal_result, $breakdown);
        }
        if ($code === 'VA') {
            return $this->virginia_tax($gross, $withholding, $residency, $settings, $breakdown);
        }
        if ($code === 'RI') {
            return $this->rhode_island_tax($gross, $withholding, $residency, $settings, $breakdown);
        }
        if ($code === 'WI') {
            return $this->wisconsin_tax($gross, $withholding, $residency, $settings, $breakdown);
        }
        if ($code === 'NY') {
            return $this->new_york_tax($gross, $withholding, $settings, $breakdown);
        }
        if ($code === 'MD') {
            return $this->maryland_tax_calculation($gross, $withholding, $residency, $settings);
        }
        if ($code === 'DE') {
            return $this->delaware_tax($gross, $withholding, $settings, $breakdown);
        }
        if ($code === 'UT') {
            return $this->utah_tax($gross, $withholding, $residency, $settings, $federal_result);
        }
        if ($code === 'SC') {
            return $this->south_carolina_tax($gross, $withholding, $residency, $settings);
        }
        if ($code === 'VT') {
            return $this->vermont_tax($gross, $withholding, $residency, $settings);
        }
        if ($code === 'MT') {
            return $this->montana_tax($gross, $withholding, $residency, $settings);
        }
        if ($code === 'OH') {
            return $this->ohio_tax($gross, $withholding, $residency, $settings);
        }
        if ($code === 'IL') {
            return $this->illinois_tax($gross, $withholding, $residency, $settings);
        }

        if ($code === 'NJ') {
            $threshold = isset($settings['full_refund_threshold']) ? floatval($settings['full_refund_threshold']) : 10000;
            if ($gross <= $threshold) {
                $breakdown[] = sprintf(__('Total income (%s) <= NJ full refund threshold (%s); state tax set to 0.', 'ustc2025'),
                    number_format($gross, 2), number_format($threshold, 2));
                return ['tax' => 0, 'tax_diff' => -$withholding, 'breakdown' => $breakdown];
            }
        }

        $personal_deduction = 0;
        $personal_credit = isset($settings['personal_credit']) ? floatval($settings['personal_credit']) : 0;
        $resident_deduction = isset($settings['deduction_resident']) ? floatval($settings['deduction_resident']) : 0;
        $nonresident_deduction = isset($settings['deduction_nonresident']) ? floatval($settings['deduction_nonresident']) : 0;
        $state_deduction = isset($settings['state_deduction']) ? floatval($settings['state_deduction']) : 0;

        if ($residency === 'resident' && $resident_deduction > 0) {
            $personal_deduction = $resident_deduction;
        } elseif ($residency === 'nonresident' && $nonresident_deduction > 0) {
            $personal_deduction = $nonresident_deduction;
        } elseif ($state_deduction > 0) {
            $personal_deduction = $state_deduction;
        }

        $taxable = max(0, $gross - $personal_deduction);
        if ($personal_deduction > 0) {
            $breakdown[] = sprintf(__('Taxable income = Total income (%s) - Deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($personal_deduction, 2), number_format($taxable, 2));
        } else {
            $breakdown[] = sprintf(__('Taxable income = Total income (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($taxable, 2));
        }

        if (!empty($settings['full_refund_threshold']) && $taxable < floatval($settings['full_refund_threshold'])) {
            $breakdown[] = __('Full refund threshold met; state tax set to 0.', 'ustc2025');
            return ['tax' => 0, 'tax_diff' => -$withholding, 'breakdown' => $breakdown];
        }

        $mode = isset($settings['calculation_mode']) ? $settings['calculation_mode'] : 'progressive_brackets';
        if ($mode === 'flat_rate') {
            $rate = isset($settings['flat_rate']) ? floatval($settings['flat_rate']) : 0;
            $tax = $taxable * ($rate / 100);
            $breakdown[] = sprintf(__('State tax = %s * %s%% = %s', 'ustc2025'), number_format($taxable, 2), $rate, number_format($tax, 2));
        } else {
            $brackets = isset($settings['brackets']) ? $settings['brackets'] : [];
            $tax = $this->apply_brackets($taxable, $brackets, $breakdown);
        }

        $tax_diff = $tax - $withholding - $personal_credit;
        if ($personal_credit > 0) {
            $breakdown[] = sprintf(__('Tax - withholding - credit = %s - %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($personal_credit, 2), number_format($tax_diff, 2));
        } else {
            $breakdown[] = sprintf(__('Tax - withholding = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        }
        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function arkansas_tax($gross, $withholding, $settings, $residency)
    {
        $breakdown = [];
        $taxable = $gross;
        $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s)', 'ustc2025'), number_format($taxable, 2));

        $brackets = isset($settings['brackets']) && is_array($settings['brackets']) && !empty($settings['brackets'])
            ? $settings['brackets']
            : [
                ['min_income' => 0, 'max_income' => 4500, 'rate' => 2],
                ['min_income' => 4500, 'max_income' => '', 'rate' => 3.9],
            ];

        usort($brackets, function ($a, $b) {
            return floatval($a['min_income']) <=> floatval($b['min_income']);
        });

        $tax = 0;
        foreach ($brackets as $row) {
            $min = floatval($row['min_income']);
            $max = $row['max_income'] === '' ? null : floatval($row['max_income']);
            $rate = floatval($row['rate']);

            if ($taxable <= $min) {
                continue;
            }

            $upper = $max === null ? $taxable : min($max, $taxable);
            $portion = max(0, $upper - $min);
            $segment_tax = $portion * ($rate / 100);
            $tax += $segment_tax;

            $range_label = $max === null ? sprintf(__('above %s', 'ustc2025'), number_format($min, 2)) : sprintf(__('between %s and %s', 'ustc2025'), number_format($min, 2), number_format($max, 2));
            $breakdown[] = sprintf(__('Bracket %s: (%s - %s) * %s%% = %s', 'ustc2025'), $range_label, number_format($upper, 2), number_format($min, 2), $rate, number_format($segment_tax, 2));

            if ($max !== null && $taxable <= $max) {
                break;
            }
        }

        $breakdown[] = sprintf(__('Arkansas tax before credits: %s', 'ustc2025'), number_format($tax, 2));
        $credits = isset($settings['ar_tax_credits']) ? floatval($settings['ar_tax_credits']) : 0;
        $final_tax = $tax - $credits;
        $breakdown[] = sprintf(__('Arkansas tax credits applied: %s', 'ustc2025'), number_format($credits, 2));
        $breakdown[] = sprintf(__('AR final tax = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($credits, 2), number_format($final_tax, 2));

        $tax_diff = $final_tax - $withholding;
        $breakdown[] = sprintf(__('Final tax - withholding = %s - %s = %s', 'ustc2025'), number_format($final_tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $final_tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function connecticut_tax($gross, $withholding, $settings, $residency)
    {
        $breakdown = [];

        if ($gross <= 15000) {
            $breakdown[] = sprintf(__('Total income (%s) at or below Connecticut refund threshold; refunding state withholding.', 'ustc2025'), number_format($gross, 2));
            return ['tax' => 0, 'tax_diff' => -$withholding, 'breakdown' => $breakdown];
        }

        $deduction = isset($settings['ct_deduction']) ? floatval($settings['ct_deduction']) : 0;
        $taxable = $gross - $deduction;
        $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - CT deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($deduction, 2), number_format($taxable, 2));
        if ($taxable < 0) {
            $taxable = 0;
        }

        $brackets = isset($settings['brackets']) && is_array($settings['brackets']) && !empty($settings['brackets'])
            ? $settings['brackets']
            : [
                ['min_income' => 0, 'max_income' => 10000, 'base_tax' => 0, 'rate' => 2],
                ['min_income' => 10000, 'max_income' => 50000, 'base_tax' => 200, 'rate' => 4.5],
                ['min_income' => 50000, 'max_income' => 100000, 'base_tax' => 2000, 'rate' => 5.5],
                ['min_income' => 100000, 'max_income' => 200000, 'base_tax' => 4750, 'rate' => 6],
                ['min_income' => 200000, 'max_income' => '', 'base_tax' => 10750, 'rate' => 6],
            ];

        $tax = $this->apply_brackets($taxable, $brackets, $breakdown);

        $tax_diff = $tax - $withholding;
        $result_label = $tax_diff < 0 ? __('State Tax Return', 'ustc2025') : __('State Tax Owed', 'ustc2025');
        $breakdown[] = sprintf(__('Connecticut tax - withholding = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        $breakdown[] = sprintf(__('%s %s', 'ustc2025'), $result_label, number_format($tax_diff, 2));

        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function colorado_tax($gross, $withholding, $residency, $settings)
    {
        $breakdown = [];
        $colorado_deduction = isset($settings['colorado_deduction']) ? floatval($settings['colorado_deduction']) : 15600;
        $resident_flat_rate = isset($settings['resident_flat_rate']) ? floatval($settings['resident_flat_rate']) : 4.4;
        $non_resident_flat_rate = isset($settings['non_resident_flat_rate']) ? floatval($settings['non_resident_flat_rate']) : 4.25;

        if ($residency === 'resident') {
            $taxable = $gross - $colorado_deduction;
            $breakdown[] = sprintf(__('Taxable income = Total income (%s) - Colorado deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($colorado_deduction, 2), number_format($taxable, 2));

            if ($taxable < 0) {
                $taxable = 0;
            }

            $tax = $taxable * ($resident_flat_rate / 100);
            $breakdown[] = sprintf(__('Colorado resident state tax = %s * %s%% = %s', 'ustc2025'), number_format($taxable, 2), $resident_flat_rate, number_format($tax, 2));
        } else {
            $tax = $gross * ($non_resident_flat_rate / 100);
            $breakdown[] = sprintf(__('Colorado non-resident state tax = Total income (%s) * %s%% = %s', 'ustc2025'), number_format($gross, 2), $non_resident_flat_rate, number_format($tax, 2));
        }

        $tax_diff = $tax - $withholding;
        $breakdown[] = sprintf(__('Tax - withholding = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function georgia_tax($gross, $withholding, $residency, $settings)
    {
        $breakdown = [];
        $deduction = isset($settings['ge_deduction']) ? floatval($settings['ge_deduction']) : 0;
        $credit = isset($settings['ge_credit']) ? floatval($settings['ge_credit']) : 0;
        $rate = isset($settings['flat_rate']) ? floatval($settings['flat_rate']) : 0;

        if ($residency === 'resident') {
            $taxable = $gross - $deduction;
            $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - GE deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($deduction, 2), number_format($taxable, 2));
            if ($taxable < 0) {
                $taxable = 0;
            }

            $tax = $taxable * ($rate / 100);
            $breakdown[] = sprintf(__('Georgia resident tax = %s * %s%% = %s', 'ustc2025'), number_format($taxable, 2), $rate, number_format($tax, 2));
            $tax_diff = $tax - $withholding;
            $breakdown[] = sprintf(__('Resident tax - withholding = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        } else {
            $taxable = $gross - $withholding;
            $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - StateWithholding (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($withholding, 2), number_format($taxable, 2));
            if ($taxable < 0) {
                $taxable = 0;
            }

            $tax = $taxable * ($rate / 100);
            $breakdown[] = sprintf(__('Georgia non-resident tax = %s * %s%% = %s', 'ustc2025'), number_format($taxable, 2), $rate, number_format($tax, 2));
            $breakdown[] = sprintf(__('Georgia credit applied for non-resident: %s', 'ustc2025'), number_format($credit, 2));
            $tax_diff = $tax - $withholding - $credit;
            $breakdown[] = sprintf(__('Non-resident tax - withholding - credit = %s - %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($credit, 2), number_format($tax_diff, 2));
        }

        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function hawaii_tax($gross, $withholding, $residency, $settings)
    {
        $breakdown = [];
        $state_deduction = isset($settings['state_deduction']) ? floatval($settings['state_deduction']) : 0;
        $personal_exemption = isset($settings['personal_credit']) ? floatval($settings['personal_credit']) : 0;

        if ($residency === 'resident') {
            $taxable = $gross - $state_deduction - $personal_exemption;
            $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - HI deduction (%s) - HI personal exemption (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($state_deduction, 2), number_format($personal_exemption, 2), number_format($taxable, 2));
        } else {
            $taxable = $gross - $personal_exemption;
            $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - HI personal exemption (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($personal_exemption, 2), number_format($taxable, 2));
        }

        if ($taxable < 0) {
            $taxable = 0;
        }

        $brackets = [
            ['min_income' => 0, 'max_income' => 9600, 'rate' => 1.4],
            ['min_income' => 9600, 'max_income' => 14400, 'rate' => 3.2],
            ['min_income' => 14400, 'max_income' => 19200, 'rate' => 5.5],
            ['min_income' => 19200, 'max_income' => 24000, 'rate' => 6.4],
            ['min_income' => 24000, 'max_income' => 36000, 'rate' => 6.8],
            ['min_income' => 36000, 'max_income' => 48000, 'rate' => 7.2],
            ['min_income' => 48000, 'max_income' => 125000, 'rate' => 7.6],
            ['min_income' => 125000, 'max_income' => null, 'rate' => 7.9],
        ];

        $tax = 0;
        foreach ($brackets as $row) {
            $min = floatval($row['min_income']);
            $max = $row['max_income'] === '' ? null : $row['max_income'];
            $rate = floatval($row['rate']);

            if ($taxable <= $min) {
                continue;
            }

            $upper = $max === null ? $taxable : min($max, $taxable);
            $portion = max(0, $upper - $min);
            $segment_tax = $portion * ($rate / 100);
            $tax += $segment_tax;

            $range_label = $max === null ? sprintf(__('above %s', 'ustc2025'), number_format($min, 2)) : sprintf(__('between %s and %s', 'ustc2025'), number_format($min, 2), number_format($max, 2));
            $breakdown[] = sprintf(__('Bracket %s: (%s - %s) * %s%% = %s', 'ustc2025'), $range_label, number_format($upper, 2), number_format($min, 2), $rate, number_format($segment_tax, 2));

            if ($max !== null && $taxable <= $max) {
                break;
            }
        }

        $tax_diff = $tax - $withholding;
        $breakdown[] = sprintf(__('Tax - withholding = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function oregon_tax($gross, $withholding, $residency, $settings, $federal_result)
    {
        $breakdown = [];
        $federal_withholding = isset($federal_result['tax']) ? floatval($federal_result['tax']) : 0;
        $or_resident_deduction = isset($settings['or_resident_deduction']) ? floatval($settings['or_resident_deduction']) : 2835;
        $personal_exemption = isset($settings['or_personal_exemption']) ? floatval($settings['or_personal_exemption']) : 256;

        if ($residency === 'resident') {
            $taxable = $gross - $or_resident_deduction - $federal_withholding;
            $breakdown[] = sprintf(__('Oregon resident: Taxable income = Total income (%s) - OR resident deduction (%s) - Federal withholding (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($or_resident_deduction, 2), number_format($federal_withholding, 2), number_format($taxable, 2));
        } else {
            $taxable = $gross - $federal_withholding;
            $breakdown[] = sprintf(__('Oregon non-resident: Taxable income = Total income (%s) - Federal withholding (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($federal_withholding, 2), number_format($taxable, 2));
        }

        if ($taxable < 0) {
            $taxable = 0;
        }

        $brackets = isset($settings['brackets']) ? $settings['brackets'] : [];
        if (empty($brackets)) {
            $state_tax = 0;
            $breakdown[] = __('No brackets configured; state tax set to 0.', 'ustc2025');
        } else {
            usort($brackets, function ($a, $b) {
                return floatval($a['min_income']) <=> floatval($b['min_income']);
            });

            $state_tax = 0;
            foreach ($brackets as $index => $row) {
                $min = floatval($row['min_income']);
                $max = $row['max_income'] === '' ? null : floatval($row['max_income']);
                $rate = floatval($row['rate']);

                if ($taxable <= $min) {
                    continue;
                }

                $upper = $max === null ? $taxable : min($max, $taxable);
                $portion = max(0, $upper - $min);
                $segment_tax = $portion * ($rate / 100);
                $state_tax += $segment_tax;

                $range_label = $max === null ? sprintf(__('above %s', 'ustc2025'), number_format($min, 2)) : sprintf(__('between %s and %s', 'ustc2025'), number_format($min, 2), number_format($max, 2));
                $breakdown[] = sprintf(__('Bracket %s: (%s - %s) * %s%% = %s', 'ustc2025'), $range_label, number_format($upper, 2), number_format($min, 2), $rate, number_format($segment_tax, 2));

                if ($max !== null && $taxable <= $max) {
                    break;
                }
            }
        }

        $breakdown[] = sprintf(__('State tax from brackets = %s', 'ustc2025'), number_format($state_tax, 2));

        $tax_after_exemption = $state_tax - $personal_exemption;
        $breakdown[] = sprintf(__('State tax - Personal exemption = %s - %s = %s', 'ustc2025'), number_format($state_tax, 2), number_format($personal_exemption, 2), number_format($tax_after_exemption, 2));

        if ($tax_after_exemption < 0) {
            $tax_diff = -$withholding;
            $breakdown[] = sprintf(__('Tax after exemption is negative, State Tax Refund = %s', 'ustc2025'), number_format($withholding, 2));
        } else {
            $final_state_tax = $tax_after_exemption - $withholding;
            $breakdown[] = sprintf(__('Final state tax = Tax after exemption (%s) - State withholding (%s) = %s', 'ustc2025'), number_format($tax_after_exemption, 2), number_format($withholding, 2), number_format($final_state_tax, 2));

            if ($final_state_tax > 0) {
                $breakdown[] = sprintf(__('State Tax Owed = %s', 'ustc2025'), number_format($final_state_tax, 2));
            } else {
                $breakdown[] = sprintf(__('State Tax Refund = %s', 'ustc2025'), number_format(abs($final_state_tax), 2));
            }
            $tax_diff = $final_state_tax;
        }

        return ['tax' => $state_tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function utah_tax($gross, $withholding, $residency, $settings, $federal_result)
    {
        $breakdown = [];
        $utah_deduction = isset($settings['utah_deduction']) ? floatval($settings['utah_deduction']) : 18213;
        $flat_rate = isset($settings['utah_flat_rate']) ? floatval($settings['utah_flat_rate']) : 4.5;
        $personal_exemption = isset($settings['personal_credit']) ? floatval($settings['personal_credit']) : 0;

        // Get federal standard deduction for residents
        $federal_settings = get_option($this->option_federal, []);
        $federal_standard_deduction = isset($federal_settings['std_deduction']) ? floatval($federal_settings['std_deduction']) : 15750;

        // Calculate ut_tax (same for both)
        $ut_tax = $gross * ($flat_rate / 100);
        $breakdown[] = sprintf(__('Utah tax = Total income (%s) × %s%% = %s', 'ustc2025'), number_format($gross, 2), $flat_rate, number_format($ut_tax, 2));

        // Calculate initial_credit_before_phase_out based on residency
        if ($residency === 'resident') {
            $initial_credit_before_phase_out = $federal_standard_deduction * 0.06;
            $breakdown[] = sprintf(__('Utah resident: Initial credit before phase out = Federal standard deduction (%s) × 6%% = %s', 'ustc2025'), number_format($federal_standard_deduction, 2), number_format($initial_credit_before_phase_out, 2));
        } else {
            $initial_credit_before_phase_out = $withholding * 0.06;
            $breakdown[] = sprintf(__('Utah non-resident: Initial credit before phase out = State withholding (%s) × 6%% = %s', 'ustc2025'), number_format($withholding, 2), number_format($initial_credit_before_phase_out, 2));
        }

        // Calculate phaseout_amount
        $phaseout_amount = ($gross - $utah_deduction) * 0.013;
        if ($phaseout_amount < 0) {
            $phaseout_amount = 0;
        }
        $breakdown[] = sprintf(__('Phaseout amount = (Total income (%s) - Utah deduction (%s)) × 1.3%% = %s', 'ustc2025'), number_format($gross, 2), number_format($utah_deduction, 2), number_format($phaseout_amount, 2));

        // Calculate tax_payer_credit
        $credit_diff = $initial_credit_before_phase_out - $phaseout_amount;
        if ($credit_diff < 0) {
            $tax_payer_credit = 0;
            $breakdown[] = sprintf(__('Taxpayer credit = Initial credit (%s) - Phaseout (%s) = %s (set to 0 as negative)', 'ustc2025'), number_format($initial_credit_before_phase_out, 2), number_format($phaseout_amount, 2), number_format($credit_diff, 2));
        } else {
            $tax_payer_credit = $credit_diff;
            $breakdown[] = sprintf(__('Taxpayer credit = Initial credit (%s) - Phaseout (%s) = %s', 'ustc2025'), number_format($initial_credit_before_phase_out, 2), number_format($phaseout_amount, 2), number_format($tax_payer_credit, 2));
        }

        // Calculate state_tax
        $state_tax = $ut_tax - $tax_payer_credit;
        $breakdown[] = sprintf(__('State tax = Utah tax (%s) - Taxpayer credit (%s) = %s', 'ustc2025'), number_format($ut_tax, 2), number_format($tax_payer_credit, 2), number_format($state_tax, 2));

        if ($state_tax > 0) {
            // final_ut_tax = state_tax - state_withholding
            $final_ut_tax = $state_tax - $withholding;
            $breakdown[] = sprintf(__('Final Utah tax = State tax (%s) - State withholding (%s) = %s', 'ustc2025'), number_format($state_tax, 2), number_format($withholding, 2), number_format($final_ut_tax, 2));

            if ($final_ut_tax > 0) {
                $breakdown[] = sprintf(__('State Tax Owed = %s', 'ustc2025'), number_format($final_ut_tax, 2));
            } else {
                $breakdown[] = sprintf(__('State Tax Refund = %s', 'ustc2025'), number_format(abs($final_ut_tax), 2));
            }
            $tax_diff = $final_ut_tax;
        } else {
            // state_tax <= 0: Full refund of withholding
            $check_value = $state_tax - $personal_exemption;
            if ($check_value < 0) {
                $breakdown[] = sprintf(__('State tax (%s) is negative; State Tax Refund = %s', 'ustc2025'), number_format($state_tax, 2), number_format($withholding, 2));
                $tax_diff = -$withholding;
            } else {
                $tax_diff = $state_tax - $withholding;
                $breakdown[] = sprintf(__('Final Utah tax = State tax (%s) - State withholding (%s) = %s', 'ustc2025'), number_format($state_tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
            }
        }

        return ['tax' => $ut_tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function minnesota_tax($gross, $withholding, $residency, $settings)
    {
        $breakdown = [];
        $deduction = isset($settings['state_deduction']) ? floatval($settings['state_deduction']) : 0;

        $taxable = $gross - $deduction;
        $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - MN deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($deduction, 2), number_format($taxable, 2));
        if ($taxable < 0) {
            $taxable = 0;
        }

        $brackets = isset($settings['brackets']) ? $settings['brackets'] : [];
        if (empty($brackets)) {
            $tax = 0;
            $breakdown[] = __('No brackets configured; state tax set to 0.', 'ustc2025');
        } else {
            usort($brackets, function ($a, $b) {
                return floatval($a['min_income']) <=> floatval($b['min_income']);
            });

            $tax = 0;
            foreach ($brackets as $row) {
                $min = floatval($row['min_income']);
                $max = $row['max_income'] === '' ? null : floatval($row['max_income']);
                $rate = floatval($row['rate']);

                if ($taxable <= $min) {
                    continue;
                }

                $upper = $max === null ? $taxable : min($max, $taxable);
                $portion = max(0, $upper - $min);
                $segment_tax = $portion * ($rate / 100);
                $tax += $segment_tax;

                $range_label = $max === null ? sprintf(__('above %s', 'ustc2025'), number_format($min, 2)) : sprintf(__('between %s and %s', 'ustc2025'), number_format($min, 2), number_format($max, 2));
                $breakdown[] = sprintf(__('Bracket %s: (%s - %s) * %s%% = %s', 'ustc2025'), $range_label, number_format($upper, 2), number_format($min, 2), $rate, number_format($segment_tax, 2));

                if ($max !== null && $taxable <= $max) {
                    break;
                }
            }
        }

        $tax_diff = $tax - $withholding;
        $breakdown[] = sprintf(__('Tax - withholding = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function alabama_tax($gross, $withholding, $residency, $settings, $federal_result)
    {
        $breakdown = [];
        $state_deduction = isset($settings['state_deduction']) ? floatval($settings['state_deduction']) : 0;
        $personal_exemption = isset($settings['personal_credit']) ? floatval($settings['personal_credit']) : 0;
        $federal_refund = 0;

        if ($residency === 'resident') {
            $taxable = $gross - $state_deduction - $personal_exemption;
            $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - AL deduction (%s) - AL personal exemption (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($state_deduction, 2), number_format($personal_exemption, 2), number_format($taxable, 2));
        } else {
            if ($federal_result !== null && isset($federal_result['tax_diff'])) {
                $federal_refund = max(0, -floatval($federal_result['tax_diff']));
            }
            $taxable = $gross - $state_deduction - $personal_exemption - $federal_refund;
            $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - AL deduction (%s) - AL personal exemption (%s) - Federal refund (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($state_deduction, 2), number_format($personal_exemption, 2), number_format($federal_refund, 2), number_format($taxable, 2));
        }

        if ($taxable < 0) {
            $taxable = 0;
        }

        $brackets = [
            ['min_income' => 0, 'max_income' => 500, 'rate' => 2],
            ['min_income' => 500, 'max_income' => 3000, 'rate' => 4],
            ['min_income' => 3000, 'max_income' => null, 'rate' => 5],
        ];

        $tax = 0;
        foreach ($brackets as $row) {
            $min = floatval($row['min_income']);
            $max = $row['max_income'] === '' ? null : $row['max_income'];
            $rate = floatval($row['rate']);

            if ($taxable <= $min) {
                continue;
            }

            $upper = $max === null ? $taxable : min($max, $taxable);
            $portion = max(0, $upper - $min);
            $segment_tax = $portion * ($rate / 100);
            $tax += $segment_tax;

            $range_label = $max === null ? sprintf(__('above %s', 'ustc2025'), number_format($min, 2)) : sprintf(__('between %s and %s', 'ustc2025'), number_format($min, 2), number_format($max, 2));
            $breakdown[] = sprintf(__('Bracket %s: (%s - %s) * %s%% = %s', 'ustc2025'), $range_label, number_format($upper, 2), number_format($min, 2), $rate, number_format($segment_tax, 2));

            if ($max !== null && $taxable <= $max) {
                break;
            }
        }

        $tax_diff = $tax - $withholding;
        $breakdown[] = sprintf(__('Tax - withholding = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function apply_brackets($taxable, $brackets, &$breakdown)
    {
        if ($taxable <= 0 || empty($brackets)) {
            return 0;
        }

        usort($brackets, function ($a, $b) {
            return floatval($a['min_income']) <=> floatval($b['min_income']);
        });

        foreach ($brackets as $row) {
            $min = floatval($row['min_income']);
            $max = $row['max_income'] === '' ? null : floatval($row['max_income']);
            $base = floatval($row['base_tax']);
            $rate = floatval($row['rate']);
            if ($taxable < $min) {
                continue;
            }
            if ($max !== null && $taxable > $max) {
                continue;
            }
            $tax = $base + ($taxable - $min) * ($rate / 100);
            $range = $max ? sprintf(__('between %s and %s', 'ustc2025'), number_format($min, 2), number_format($max, 2)) : sprintf(__('above %s', 'ustc2025'), number_format($min, 2));
            $breakdown[] = sprintf(__('Bracket %s: base %s + (%s - %s) * %s%% = %s', 'ustc2025'), $range, number_format($base, 2), number_format($taxable, 2), number_format($min, 2), $rate, number_format($tax, 2));
            return $tax;
        }

        $last = end($brackets);
        $min = floatval($last['min_income']);
        $base = floatval($last['base_tax']);
        $rate = floatval($last['rate']);
        $tax = $base + ($taxable - $min) * ($rate / 100);
        $breakdown[] = sprintf(__('Top bracket: base %s + (%s - %s) * %s%% = %s', 'ustc2025'), number_format($base, 2), number_format($taxable, 2), number_format($min, 2), $rate, number_format($tax, 2));
        return $tax;
    }

    private function maryland_tax_calculation($gross, $withholding, $residency, $settings)
    {
        $breakdown = [];
        $poverty_credit = isset($settings['poverty_credit']) ? floatval($settings['poverty_credit']) : 15650;

        // Check if total income qualifies for poverty credit (full refund)
        if ($gross < $poverty_credit) {
            $breakdown[] = sprintf(__('Total income (%s) is below poverty credit threshold (%s). Full refund of state withholding.', 'ustc2025'), number_format($gross, 2), number_format($poverty_credit, 2));
            $tax_diff = -$withholding;
            $breakdown[] = sprintf(__('Tax difference = 0 - State withholding (%s) = %s', 'ustc2025'), number_format($withholding, 2), number_format($tax_diff, 2));
            return ['tax' => 0, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
        }

        $state_deduction = isset($settings['state_deduction']) ? floatval($settings['state_deduction']) : 6550;

        $taxable = $gross - $state_deduction;
        if ($taxable < 0) {
            $taxable = 0;
        }

        $breakdown[] = sprintf(__('Taxable income = Total income (%s) - Maryland deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($state_deduction, 2), number_format($taxable, 2));

        $state_tax_md = $this->maryland_tax($taxable, $breakdown);

        if ($residency === 'nonresident') {
            $local_tax = 0.0225 * $taxable;
            $breakdown[] = sprintf(__('Local tax (2.25%% of taxable income): %s', 'ustc2025'), number_format($local_tax, 2));
            $total_tax = $state_tax_md + $local_tax;
            $breakdown[] = sprintf(__('Total state tax (nonresident) = State tax (%s) + Local tax (%s) = %s', 'ustc2025'), number_format($state_tax_md, 2), number_format($local_tax, 2), number_format($total_tax, 2));
            $tax_diff = $total_tax - $withholding;
            $breakdown[] = sprintf(__('Tax difference = Total state tax (%s) - State withholding (%s) = %s', 'ustc2025'), number_format($total_tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
            return ['tax' => $total_tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
        } else {
            $local_tax = 0.0225 * $taxable;
            $breakdown[] = sprintf(__('Local tax (2.25%% of taxable income): %s', 'ustc2025'), number_format($local_tax, 2));
            $total_tax = $state_tax_md + $local_tax;
            $breakdown[] = sprintf(__('Total state tax (resident) = State tax (%s) + Local tax (%s) = %s', 'ustc2025'), number_format($state_tax_md, 2), number_format($local_tax, 2), number_format($total_tax, 2));
            $tax_diff = $total_tax - $withholding;
            $breakdown[] = sprintf(__('Tax difference = Total state tax (%s) - State withholding (%s) = %s', 'ustc2025'), number_format($total_tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
            return ['tax' => $total_tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
        }
    }

    private function maryland_tax($taxable, &$breakdown)
    {
        if ($taxable <= 0) {
            $breakdown[] = __('Taxable income is zero or below; tax is 0.', 'ustc2025');
            return 0;
        } elseif ($taxable <= 1000) {
            $tax = 0.02 * $taxable;
        } elseif ($taxable <= 2000) {
            $tax = 20 + 0.03 * ($taxable - 1000);
        } elseif ($taxable <= 3000) {
            $tax = 50 + 0.04 * ($taxable - 2000);
        } elseif ($taxable <= 100000) {
            $tax = 90 + 0.0475 * ($taxable - 3000);
        } else {
            $tax = 4697.75 + 0.05 * ($taxable - 100000);
        }
        $breakdown[] = sprintf(__('Maryland tax computed: %s', 'ustc2025'), number_format($tax, 2));
        return $tax;
    }

    private function new_jersey_tax($gross, $exemption, &$breakdown)
    {
        if ($gross <= 10000) {
            $breakdown[] = __('Income <= 10,000; tax is 0.', 'ustc2025');
            return 0;
        }
        $taxable = $gross - $exemption;
        $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - exemption (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($exemption, 2), number_format($taxable, 2));
        if ($taxable <= 0) {
            return 0;
        }
        $I = $taxable;
        $state_tax = 0;
        $state_tax += 0.014 * min($I, 20000);
        if ($I > 20000) {
            $state_tax += 0.0175 * (min($I, 35000) - 20000);
        }
        if ($I > 35000) {
            $state_tax += 0.035 * (min($I, 40000) - 35000);
        }
        if ($I > 40000) {
            $state_tax += 0.05525 * (min($I, 75000) - 40000);
        }
        if ($I > 75000) {
            $state_tax += 0.0637 * (min($I, 500000) - 75000);
        }
        if ($I > 500000) {
            $state_tax += 0.0897 * (min($I, 1000000) - 500000);
        }
        if ($I > 1000000) {
            $state_tax += 0.1075 * ($I - 1000000);
        }
        $breakdown[] = sprintf(__('New Jersey tax computed: %s', 'ustc2025'), number_format($state_tax, 2));
        return $state_tax;
    }

    private function new_york_tax($gross, $withholding, $settings, &$breakdown)
    {
        // New York state deduction
        $ny_deduction = isset($settings['state_deduction']) ? floatval($settings['state_deduction']) : 0;

        // Calculate taxable income
        $taxable = max(0, $gross - $ny_deduction);

        if ($ny_deduction > 0) {
            $breakdown[] = sprintf(__('Taxable income = Total income (%s) - NY Deduction (%s) = %s', 'ustc2025'),
                number_format($gross, 2), number_format($ny_deduction, 2), number_format($taxable, 2));
        } else {
            $breakdown[] = sprintf(__('Taxable income = Total income (%s) = %s', 'ustc2025'),
                number_format($gross, 2), number_format($taxable, 2));
        }

        // Progressive tax brackets for New York
        // $0 to $8,500 -> 4%
        // $8,501 to $11,700 -> 4.5%
        // $11,701 to $13,900 -> 5.25%
        // $13,901 to $80,650 -> 5.50%
        // $80,651 to $215,400 -> 6.00%
        // Above $215,400 -> 6.00%

        $tax = 0;

        if ($taxable <= 8500) {
            $tax = 0.04 * $taxable;
            $breakdown[] = sprintf(__('Tax = %s * 4%% = %s', 'ustc2025'),
                number_format($taxable, 2), number_format($tax, 2));
        } elseif ($taxable <= 11700) {
            $tax = 340 + 0.045 * ($taxable - 8500);
            $breakdown[] = sprintf(__('Tax = $340 + (%s - $8,500) * 4.5%% = %s', 'ustc2025'),
                number_format($taxable, 2), number_format($tax, 2));
        } elseif ($taxable <= 13900) {
            $tax = 484 + 0.0525 * ($taxable - 11700);
            $breakdown[] = sprintf(__('Tax = $484 + (%s - $11,700) * 5.25%% = %s', 'ustc2025'),
                number_format($taxable, 2), number_format($tax, 2));
        } elseif ($taxable <= 80650) {
            $tax = 600 + 0.055 * ($taxable - 13900);
            $breakdown[] = sprintf(__('Tax = $600 + (%s - $13,900) * 5.5%% = %s', 'ustc2025'),
                number_format($taxable, 2), number_format($tax, 2));
        } elseif ($taxable <= 215400) {
            $tax = 4271 + 0.06 * ($taxable - 80650);
            $breakdown[] = sprintf(__('Tax = $4,271 + (%s - $80,650) * 6%% = %s', 'ustc2025'),
                number_format($taxable, 2), number_format($tax, 2));
        } else {
            // Above $215,400 continues at 6%
            $tax = 12356 + 0.06 * ($taxable - 215400);
            $breakdown[] = sprintf(__('Tax = $12,356 + (%s - $215,400) * 6%% = %s', 'ustc2025'),
                number_format($taxable, 2), number_format($tax, 2));
        }

        // Calculate personal credit based on total income
        $personal_credit = 0;
        $personal_credit_brackets = isset($settings['personal_credit_brackets']) ? $settings['personal_credit_brackets'] : [];

        if (!empty($personal_credit_brackets)) {
            foreach ($personal_credit_brackets as $bracket) {
                $min = floatval($bracket['min_income']);
                $max = $bracket['max_income'] === '' ? null : floatval($bracket['max_income']);
                $credit = floatval($bracket['credit']);

                if ($gross >= $min && ($max === null || $gross <= $max)) {
                    $personal_credit = $credit;
                    $breakdown[] = sprintf(__('Personal credit based on total income (%s): $%s', 'ustc2025'),
                        number_format($gross, 2), number_format($personal_credit, 2));
                    break;
                }
            }
        }

        // Calculate tax after personal credit
        $tax_after_credit = $tax - $personal_credit;

        if ($personal_credit > 0) {
            $breakdown[] = sprintf(__('Tax after personal credit = Tax (%s) - Personal credit (%s) = %s', 'ustc2025'),
                number_format($tax, 2), number_format($personal_credit, 2), number_format($tax_after_credit, 2));
        }

        // Apply refund logic
        if ($tax_after_credit <= 0) {
            // Full refund of state withholding
            $breakdown[] = sprintf(__('Tax after credit is zero or negative; full refund of state withholding: %s', 'ustc2025'),
                number_format($withholding, 2));
            return ['tax' => 0, 'tax_diff' => -$withholding, 'breakdown' => $breakdown];
        }

        // Calculate final tax owed or refund
        $tax_diff = $tax_after_credit - $withholding;

        $breakdown[] = sprintf(__('Tax difference = Tax after credit (%s) - Withholding (%s) = %s', 'ustc2025'),
            number_format($tax_after_credit, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $tax_after_credit, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function delaware_tax($gross, $withholding, $settings, &$breakdown)
    {
        // Check for full refund threshold based on total income
        if ($gross <= 9400) {
            $breakdown[] = sprintf(__('Total income (%s) at or below Delaware full refund threshold ($9,400); full refund of state withholding.', 'ustc2025'),
                number_format($gross, 2));
            return ['tax' => 0, 'tax_diff' => -$withholding, 'breakdown' => $breakdown];
        }

        // Delaware deduction and personal tax credit
        $delaware_deduction = 3250;
        $personal_tax_credit = 110;

        // Calculate taxable income
        $taxable = max(0, $gross - $delaware_deduction);

        $breakdown[] = sprintf(__('Taxable income = Total income (%s) - Delaware Deduction (%s) = %s', 'ustc2025'),
            number_format($gross, 2), number_format($delaware_deduction, 2), number_format($taxable, 2));

        // Progressive tax brackets for Delaware
        // $0 to $2,000 -> 0.00%
        // $2,001 to $5,000 -> 2.20%
        // $5,001 to $10,000 -> 3.90%
        // $10,001 to $20,000 -> 4.80%
        // $20,001 to $25,000 -> 5.20%
        // $25,001 to $60,000 -> 5.55%
        // $60,001 or more -> 6.60%

        $state_tax = 0;

        if ($taxable <= 2000) {
            $state_tax = 0;
            $breakdown[] = sprintf(__('Tax = %s * 0%% = %s', 'ustc2025'),
                number_format($taxable, 2), number_format($state_tax, 2));
        } elseif ($taxable <= 5000) {
            $state_tax = 0.022 * ($taxable - 2000);
            $breakdown[] = sprintf(__('Tax = (%s - $2,000) * 2.2%% = %s', 'ustc2025'),
                number_format($taxable, 2), number_format($state_tax, 2));
        } elseif ($taxable <= 10000) {
            $state_tax = 66 + 0.039 * ($taxable - 5000);
            $breakdown[] = sprintf(__('Tax = $66 + (%s - $5,000) * 3.9%% = %s', 'ustc2025'),
                number_format($taxable, 2), number_format($state_tax, 2));
        } elseif ($taxable <= 20000) {
            $state_tax = 261 + 0.048 * ($taxable - 10000);
            $breakdown[] = sprintf(__('Tax = $261 + (%s - $10,000) * 4.8%% = %s', 'ustc2025'),
                number_format($taxable, 2), number_format($state_tax, 2));
        } elseif ($taxable <= 25000) {
            $state_tax = 741 + 0.052 * ($taxable - 20000);
            $breakdown[] = sprintf(__('Tax = $741 + (%s - $20,000) * 5.2%% = %s', 'ustc2025'),
                number_format($taxable, 2), number_format($state_tax, 2));
        } elseif ($taxable <= 60000) {
            $state_tax = 1001 + 0.0555 * ($taxable - 25000);
            $breakdown[] = sprintf(__('Tax = $1,001 + (%s - $25,000) * 5.55%% = %s', 'ustc2025'),
                number_format($taxable, 2), number_format($state_tax, 2));
        } else {
            $state_tax = 2943.50 + 0.066 * ($taxable - 60000);
            $breakdown[] = sprintf(__('Tax = $2,943.50 + (%s - $60,000) * 6.6%% = %s', 'ustc2025'),
                number_format($taxable, 2), number_format($state_tax, 2));
        }

        // Apply personal tax credit
        $tax_after_credit = $state_tax - $personal_tax_credit;

        $breakdown[] = sprintf(__('Tax after personal credit = Tax (%s) - Personal Tax Credit (%s) = %s', 'ustc2025'),
            number_format($state_tax, 2), number_format($personal_tax_credit, 2), number_format($tax_after_credit, 2));

        // If tax after credit is <= 0, full refund of withholding
        if ($tax_after_credit <= 0) {
            $breakdown[] = __('Tax after credit is at or below zero; full refund of state withholding.', 'ustc2025');
            return ['tax' => 0, 'tax_diff' => -$withholding, 'breakdown' => $breakdown];
        }

        // Calculate tax difference: tax_after_credit - withholding
        $tax_diff = $tax_after_credit - $withholding;

        $breakdown[] = sprintf(__('State tax difference = Tax after credit (%s) - Withholding (%s) = %s', 'ustc2025'),
            number_format($tax_after_credit, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $tax_after_credit, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function california_tax($gross, $withholding, $settings, &$breakdown)
    {
        // Get California deduction and personal tax credit
        $california_deduction = isset($settings['state_deduction']) ? floatval($settings['state_deduction']) : 5706;
        $personal_tax_credit = isset($settings['personal_credit']) ? floatval($settings['personal_credit']) : 153;

        // Calculate taxable income
        $taxable_income = $gross - $california_deduction;
        if ($taxable_income < 0) {
            $taxable_income = 0;
        }
        $breakdown[] = sprintf(__('Taxable income = Total income (%s) - California deduction (%s) = %s', 'ustc2025'),
            number_format($gross, 2), number_format($california_deduction, 2), number_format($taxable_income, 2));

        // Apply tax brackets
        $brackets = isset($settings['brackets']) ? $settings['brackets'] : [];
        $state_tax = $this->apply_brackets($taxable_income, $brackets, $breakdown);

        // Calculate povracaj_za_korisnika_state = state_tax - personal_tax_credit
        $povracaj_za_korisnika_state = $state_tax - $personal_tax_credit;
        $breakdown[] = sprintf(__('Tax after personal credit = State tax (%s) - Personal tax credit (%s) = %s', 'ustc2025'),
            number_format($state_tax, 2), number_format($personal_tax_credit, 2), number_format($povracaj_za_korisnika_state, 2));

        // If povracaj_za_korisnika_state <= 0, full refund of state withholding
        if ($povracaj_za_korisnika_state <= 0) {
            $breakdown[] = __('Tax after credit is at or below zero; full refund of state withholding.', 'ustc2025');
            return ['tax' => 0, 'tax_diff' => -$withholding, 'breakdown' => $breakdown];
        }

        // Calculate total_tax_owned = povracaj_za_korisnika_state - state_withholding
        $total_tax_owned = $povracaj_za_korisnika_state - $withholding;
        $breakdown[] = sprintf(__('Total tax difference = Tax after credit (%s) - State withholding (%s) = %s', 'ustc2025'),
            number_format($povracaj_za_korisnika_state, 2), number_format($withholding, 2), number_format($total_tax_owned, 2));

        // Return the result
        return ['tax' => $povracaj_za_korisnika_state, 'tax_diff' => $total_tax_owned, 'breakdown' => $breakdown];
    }

    private function missouri_tax($gross, $withholding, $residency, $settings, $federal_result, &$breakdown)
    {
        $deduction = isset($settings['state_deduction']) ? floatval($settings['state_deduction']) : 0;
        $taxable = 0;

        if ($residency === 'resident') {
            $taxable = $gross - $deduction;
            $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - MO deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($deduction, 2), number_format($taxable, 2));
        } else {
            $federal_tax = isset($federal_result['tax']) ? floatval($federal_result['tax']) : 0;
            $income_ranges = isset($settings['income_range_brackets']) ? $settings['income_range_brackets'] : [];
            $range_rate = 0;

            usort($income_ranges, function ($a, $b) {
                return floatval($a['min_income']) <=> floatval($b['min_income']);
            });

            foreach ($income_ranges as $row) {
                $min = floatval($row['min_income']);
                $max = $row['max_income'] === '' ? null : floatval($row['max_income']);
                $rate = floatval($row['rate']);

                if ($federal_tax < $min) {
                    continue;
                }

                if ($max === null || $federal_tax <= $max) {
                    $range_rate = $rate;
                    $label = $max === null ? sprintf(__('above %s', 'ustc2025'), number_format($min, 2)) : sprintf(__('between %s and %s', 'ustc2025'), number_format($min, 2), number_format($max, 2));
                    $breakdown[] = sprintf(__('Income range bracket %s at %s%% selected from federal tax %s', 'ustc2025'), $label, $rate, number_format($federal_tax, 2));
                    break;
                }
            }

            $mo_income_range = $federal_tax * ($range_rate / 100);
            $breakdown[] = sprintf(__('MO income range factor = FederalTax (%s) * %s%% = %s', 'ustc2025'), number_format($federal_tax, 2), $range_rate, number_format($mo_income_range, 2));
            $taxable = $gross - $mo_income_range;
            $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - MO income range (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($mo_income_range, 2), number_format($taxable, 2));
        }

        if ($taxable < 0) {
            $taxable = 0;
        }

        $brackets = isset($settings['brackets']) ? $settings['brackets'] : [];
        $tax = $this->apply_brackets($taxable, $brackets, $breakdown);
        $tax_diff = $tax - $withholding;
        $breakdown[] = sprintf(__('Tax - withholding = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function virginia_tax($gross, $withholding, $residency, $settings, &$breakdown)
    {
        $state_deduction = isset($settings['state_deduction']) ? floatval($settings['state_deduction']) : 0;
        $personal_deduction = isset($settings['va_personal_deduction']) ? floatval($settings['va_personal_deduction']) : 0;
        $low_income_credit = isset($settings['va_low_income_credit']) ? floatval($settings['va_low_income_credit']) : 0;
        $brackets = isset($settings['brackets']) ? $settings['brackets'] : [];

        if ($residency === 'resident') {
            $taxable = $gross - $state_deduction - $personal_deduction;
            $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - VA deduction (%s) - VA personal deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($state_deduction, 2), number_format($personal_deduction, 2), number_format($taxable, 2));
        } else {
            $taxable = $gross - $personal_deduction;
            $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - VA personal deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($personal_deduction, 2), number_format($taxable, 2));
        }

        if ($taxable < 0) {
            $taxable = 0;
        }

        if (empty($brackets)) {
            $tax = 0;
            $breakdown[] = __('No brackets configured; state tax set to 0.', 'ustc2025');
        } else {
            $tax = $this->apply_brackets($taxable, $brackets, $breakdown);
        }

        if ($gross <= 15060) {
            $final_tax = $tax - $low_income_credit;
            $breakdown[] = sprintf(__('Low income credit applied: VA tax (%s) - credit (%s) = %s', 'ustc2025'), number_format($tax, 2), number_format($low_income_credit, 2), number_format($final_tax, 2));
        } else {
            $final_tax = $tax;
            $breakdown[] = __('Income above low-income credit threshold; no credit applied.', 'ustc2025');
        }

        $tax_diff = $final_tax - $withholding;
        $breakdown[] = sprintf(__('Final VA tax - withholding = %s - %s = %s', 'ustc2025'), number_format($final_tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $final_tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function south_carolina_tax($gross, $withholding, $residency, $settings)
    {
        $breakdown = [];
        $sc_resident_deduction = isset($settings['sc_resident_deduction']) ? floatval($settings['sc_resident_deduction']) : 15750;

        // Residents get the deduction, non-residents do not
        if ($residency === 'resident') {
            $taxable = max(0, $gross - $sc_resident_deduction);
            $breakdown[] = sprintf(__('South Carolina resident: Taxable income = Total income (%s) - SC resident deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($sc_resident_deduction, 2), number_format($taxable, 2));
        } else {
            $taxable = $gross;
            $breakdown[] = sprintf(__('South Carolina non-resident: Taxable income = Total income (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($taxable, 2));
        }

        // Apply South Carolina tax brackets
        // $0 to $3,560 -> 0%
        // $3,561 to $17,830 -> 3%
        // $17,831 or more -> 6.2%
        $b1 = 3560;
        $b2 = 17830;
        $r1 = 0.00;
        $r2 = 0.03;
        $r3 = 0.062;

        if ($taxable <= $b1) {
            $tax = $taxable * $r1;
            $breakdown[] = sprintf(__('Tax bracket: $0-$3,560 at 0%%: %s', 'ustc2025'), number_format($tax, 2));
        } elseif ($taxable <= $b2) {
            $tax = ($taxable - $b1) * $r2;
            $breakdown[] = sprintf(__('Tax bracket: $3,561-$17,830 at 3%%: %s', 'ustc2025'), number_format($tax, 2));
        } else {
            $tax_bracket2 = ($b2 - $b1) * $r2;
            $tax_bracket3 = ($taxable - $b2) * $r3;
            $tax = $tax_bracket2 + $tax_bracket3;
            $breakdown[] = sprintf(__('Tax bracket: $3,561-$17,830 at 3%%: %s', 'ustc2025'), number_format($tax_bracket2, 2));
            $breakdown[] = sprintf(__('Tax bracket: $17,831+ at 6.2%%: %s', 'ustc2025'), number_format($tax_bracket3, 2));
        }

        $breakdown[] = sprintf(__('South Carolina state tax computed: %s', 'ustc2025'), number_format($tax, 2));

        $tax_diff = $tax - $withholding;
        if ($tax_diff < 0) {
            $breakdown[] = sprintf(__('State Tax Return: %s - %s = %s', 'ustc2025'), number_format($withholding, 2), number_format($tax, 2), number_format(abs($tax_diff), 2));
        } else {
            $breakdown[] = sprintf(__('State Tax Owed: %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        }

        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function vermont_tax($gross, $withholding, $residency, $settings)
    {
        $breakdown = [];
        $vermont_deduction = isset($settings['vermont_deduction']) ? floatval($settings['vermont_deduction']) : 12950;

        // Same formula for both resident and non-resident
        $taxable = max(0, $gross - $vermont_deduction);
        if ($residency === 'resident') {
            $breakdown[] = sprintf(__('Vermont resident: Taxable income = Total income (%s) - Vermont deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($vermont_deduction, 2), number_format($taxable, 2));
        } else {
            $breakdown[] = sprintf(__('Vermont non-resident: Taxable income = Total income (%s) - Vermont deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($vermont_deduction, 2), number_format($taxable, 2));
        }

        // Apply Vermont tax brackets from settings
        $brackets = isset($settings['brackets']) ? $settings['brackets'] : [];
        $tax = $this->apply_brackets($taxable, $brackets, $breakdown);

        $breakdown[] = sprintf(__('Vermont state tax computed: %s', 'ustc2025'), number_format($tax, 2));

        $tax_diff = $tax - $withholding;
        if ($tax_diff > 0) {
            $breakdown[] = sprintf(__('State Tax Owed: %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        } else {
            $breakdown[] = sprintf(__('State Tax Refund: %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        }

        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function montana_tax($gross, $withholding, $residency, $settings)
    {
        $breakdown = [];
        $montana_deduction = isset($settings['montana_deduction']) ? floatval($settings['montana_deduction']) : 15750;

        // Residents: taxable_income = total_income - montana_deduction
        // Non-residents: taxable_income = total_income + state_withholding
        if ($residency === 'resident') {
            $taxable = max(0, $gross - $montana_deduction);
            $breakdown[] = sprintf(__('Montana resident: Taxable income = Total income (%s) - Montana deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($montana_deduction, 2), number_format($taxable, 2));
        } else {
            $taxable = $gross + $withholding;
            $breakdown[] = sprintf(__('Montana non-resident: Taxable income = Total income (%s) + State withholding (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($withholding, 2), number_format($taxable, 2));
        }

        // Apply Montana tax brackets
        // $0 to $21,100 -> 4.7%
        // $21,101 or more -> 5.9%
        $b1 = 21100;
        $r1 = 0.047;
        $r2 = 0.059;

        $tax = 0;

        if ($taxable <= $b1) {
            $tax = $taxable * $r1;
            $breakdown[] = sprintf(__('Tax bracket: $0 to $21,100 at 4.7%%: %s', 'ustc2025'), number_format($tax, 2));
        } else {
            $tax_bracket1 = $b1 * $r1;
            $tax_bracket2 = ($taxable - $b1) * $r2;
            $tax = $tax_bracket1 + $tax_bracket2;
            $breakdown[] = sprintf(__('Tax bracket: $0 to $21,100 at 4.7%%: %s', 'ustc2025'), number_format($tax_bracket1, 2));
            $breakdown[] = sprintf(__('Tax bracket: $21,101+ at 5.9%%: %s', 'ustc2025'), number_format($tax_bracket2, 2));
        }

        $breakdown[] = sprintf(__('Montana state tax computed: %s', 'ustc2025'), number_format($tax, 2));

        $tax_diff = $tax - $withholding;
        if ($tax_diff > 0) {
            $breakdown[] = sprintf(__('State Tax Owed: %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        } else {
            $breakdown[] = sprintf(__('State Tax Refund: %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        }

        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function ohio_tax($gross, $withholding, $residency, $settings)
    {
        $breakdown = [];
        $ohio_deduction = isset($settings['ohio_deduction']) ? floatval($settings['ohio_deduction']) : 2400;
        $ohio_tax_addon = isset($settings['ohio_tax_addon']) ? floatval($settings['ohio_tax_addon']) : 342;

        // Same formula for both resident and non-resident
        $taxable = max(0, $gross - $ohio_deduction);
        if ($residency === 'resident') {
            $breakdown[] = sprintf(__('Ohio resident: Taxable income = Total income (%s) - Ohio deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($ohio_deduction, 2), number_format($taxable, 2));
        } else {
            $breakdown[] = sprintf(__('Ohio non-resident: Taxable income = Total income (%s) - Ohio deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($ohio_deduction, 2), number_format($taxable, 2));
        }

        // Apply Ohio tax brackets
        // $0 to $26,050 -> 0%
        // $26,051 to $100,000 -> 2.75%
        // $100,001 or more -> 3.50%
        $b1 = 26050;
        $b2 = 100000;
        $r1 = 0.00;
        $r2 = 0.0275;
        $r3 = 0.035;

        $state_tax = 0;

        if ($taxable <= $b1) {
            $state_tax = $taxable * $r1;
            $breakdown[] = sprintf(__('Tax bracket: $0 to $26,050 at 0.00%%: %s', 'ustc2025'), number_format($state_tax, 2));
        } elseif ($taxable <= $b2) {
            $tax_bracket1 = 0; // First bracket is 0%
            $tax_bracket2 = ($taxable - $b1) * $r2;
            $state_tax = $tax_bracket1 + $tax_bracket2;
            $breakdown[] = sprintf(__('Tax bracket: $0 to $26,050 at 0.00%%: %s', 'ustc2025'), number_format($tax_bracket1, 2));
            $breakdown[] = sprintf(__('Tax bracket: $26,051 to $100,000 at 2.75%%: %s', 'ustc2025'), number_format($tax_bracket2, 2));
        } else {
            $tax_bracket1 = 0; // First bracket is 0%
            $tax_bracket2 = ($b2 - $b1) * $r2;
            $tax_bracket3 = ($taxable - $b2) * $r3;
            $state_tax = $tax_bracket1 + $tax_bracket2 + $tax_bracket3;
            $breakdown[] = sprintf(__('Tax bracket: $0 to $26,050 at 0.00%%: %s', 'ustc2025'), number_format($tax_bracket1, 2));
            $breakdown[] = sprintf(__('Tax bracket: $26,051 to $100,000 at 2.75%%: %s', 'ustc2025'), number_format($tax_bracket2, 2));
            $breakdown[] = sprintf(__('Tax bracket: $100,001 or more at 3.50%%: %s', 'ustc2025'), number_format($tax_bracket3, 2));
        }

        $breakdown[] = sprintf(__('State tax from brackets: %s', 'ustc2025'), number_format($state_tax, 2));

        // Add Ohio tax addon (only when taxable income is above the 0% bracket)
        if ($taxable > $b1) {
            $oh_state_tax = $state_tax + $ohio_tax_addon;
            $breakdown[] = sprintf(__('Ohio state tax = State tax (%s) + Ohio tax addon (%s) = %s', 'ustc2025'), number_format($state_tax, 2), number_format($ohio_tax_addon, 2), number_format($oh_state_tax, 2));
        } else {
            $oh_state_tax = $state_tax;
            $breakdown[] = sprintf(__('Taxable income (%s) <= %s: no Ohio tax addon; Ohio state tax = %s', 'ustc2025'), number_format($taxable, 2), number_format($b1, 2), number_format($oh_state_tax, 2));
        }

        $tax_diff = $oh_state_tax - $withholding;
        if ($tax_diff > 0) {
            $breakdown[] = sprintf(__('State Tax Owed: %s - %s = %s', 'ustc2025'), number_format($oh_state_tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        } else {
            $breakdown[] = sprintf(__('State Tax Return: %s - %s = %s', 'ustc2025'), number_format($oh_state_tax, 2), number_format($withholding, 2), number_format(abs($tax_diff), 2));
        }

        return ['tax' => $oh_state_tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function illinois_tax($gross, $withholding, $residency, $settings)
    {
        $breakdown = [];
        $illinois_deduction = isset($settings['illinois_deduction']) ? floatval($settings['illinois_deduction']) : 2850;
        $flat_rate = isset($settings['flat_rate']) ? floatval($settings['flat_rate']) : 4.95;

        // Same formula for both resident and non-resident
        $taxable = max(0, $gross - $illinois_deduction);
        if ($residency === 'resident') {
            $breakdown[] = sprintf(__('Illinois resident: Taxable income = Total income (%s) - Illinois deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($illinois_deduction, 2), number_format($taxable, 2));
        } else {
            $breakdown[] = sprintf(__('Illinois non-resident: Taxable income = Total income (%s) - Illinois deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($illinois_deduction, 2), number_format($taxable, 2));
        }

        // Apply Illinois flat rate tax
        $tax = $taxable * ($flat_rate / 100);
        $breakdown[] = sprintf(__('Illinois flat rate tax: %s × %.2f%% = %s', 'ustc2025'), number_format($taxable, 2), $flat_rate, number_format($tax, 2));

        $breakdown[] = sprintf(__('Illinois state tax computed: %s', 'ustc2025'), number_format($tax, 2));

        $tax_diff = $tax - $withholding;
        if ($tax_diff > 0) {
            $breakdown[] = sprintf(__('State Tax Owed: %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        } else {
            $breakdown[] = sprintf(__('State Tax Refund: %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        }

        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function wisconsin_tax($gross, $withholding, $residency, $settings, &$breakdown)
    {
        $wisconsin_deduction = isset($settings['wisconsin_deduction']) ? floatval($settings['wisconsin_deduction']) : 14260;
        $non_resident_wisconsin_deduction = isset($settings['non_resident_wisconsin_deduction']) ? floatval($settings['non_resident_wisconsin_deduction']) : 700;

        if ($residency === 'resident') {
            $personal_deduction = $wisconsin_deduction;
            $breakdown[] = sprintf(__('Wisconsin resident: Taxable income = Total income (%s) - Wisconsin deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($personal_deduction, 2), number_format($gross - $personal_deduction, 2));
        } else {
            $personal_deduction = $non_resident_wisconsin_deduction;
            $breakdown[] = sprintf(__('Wisconsin non-resident: Taxable income = Total income (%s) - Non-resident deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($personal_deduction, 2), number_format($gross - $personal_deduction, 2));
        }

        $taxable = max(0, $gross - $personal_deduction);

        // Apply Wisconsin tax brackets from settings
        $brackets = isset($settings['brackets']) ? $settings['brackets'] : [];
        $tax = $this->apply_brackets($taxable, $brackets, $breakdown);

        $tax = round($tax, 2);
        $tax_diff = $tax - $withholding;
        $breakdown[] = sprintf(__('Tax - withholding = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function idaho_tax($gross, $withholding, $residency, $settings, &$breakdown)
    {
        $flat_rate = isset($settings['flat_rate']) ? floatval($settings['flat_rate']) : 5.3;
        $id_deduction = isset($settings['id_deduction']) ? floatval($settings['id_deduction']) : 15000;
        $pbf_tax = isset($settings['permanent_building_fund_tax']) ? floatval($settings['permanent_building_fund_tax']) : 10;
        $non_taxable_amount = 4811;

        if ($residency === 'resident') {
            $taxable = max(0, $gross - $id_deduction - $non_taxable_amount);
            $breakdown[] = sprintf(__('Idaho resident: Taxable income = Total income (%s) - Idaho deduction (%s) - Non-taxable amount (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($id_deduction, 2), number_format($non_taxable_amount, 2), number_format($taxable, 2));
        } else {
            $taxable = max(0, $gross - $non_taxable_amount);
            $breakdown[] = sprintf(__('Idaho non-resident: Taxable income = Total income (%s) - Non-taxable amount (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($non_taxable_amount, 2), number_format($taxable, 2));
        }

        $rate_decimal = $flat_rate / 100;
        $id_tax = $taxable * $rate_decimal;
        $breakdown[] = sprintf(__('Idaho tax = %s * %s%% = %s', 'ustc2025'), number_format($taxable, 2), $flat_rate, number_format($id_tax, 2));

        $final_tax = $id_tax + $pbf_tax;
        $breakdown[] = sprintf(__('Idaho final tax = Idaho tax (%s) + Permanent building fund tax (%s) = %s', 'ustc2025'), number_format($id_tax, 2), number_format($pbf_tax, 2), number_format($final_tax, 2));

        $tax_diff = $final_tax - $withholding;
        if ($tax_diff < 0) {
            $breakdown[] = sprintf(__('State Tax Return = Idaho final tax (%s) - State withholding (%s) = %s', 'ustc2025'), number_format($final_tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        } else {
            $breakdown[] = sprintf(__('State Tax Owed = Idaho final tax (%s) - State withholding (%s) = %s', 'ustc2025'), number_format($final_tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        }

        return ['tax' => $final_tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function iowa_tax($gross, $withholding, $residency, $settings, &$breakdown)
    {
        $federal_settings = $this->get_federal_settings();
        $federal_deduction = isset($federal_settings['std_deduction']) ? floatval($federal_settings['std_deduction']) : 0;
        $flat_rate = isset($settings['flat_rate']) ? floatval($settings['flat_rate']) : 0;
        $personal_credit = isset($settings['ia_personal_credit']) ? floatval($settings['ia_personal_credit']) : 0;

        if ($residency === 'resident') {
            $taxable = max(0, $gross - $withholding);
            $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - State withholding (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($withholding, 2), number_format($taxable, 2));
        } else {
            $taxable = max(0, $gross - $federal_deduction);
            $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - Federal deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($federal_deduction, 2), number_format($taxable, 2));
        }

        $ia_tax = $taxable * ($flat_rate / 100);
        $breakdown[] = sprintf(__('Iowa tax = %s * %s%% = %s', 'ustc2025'), number_format($taxable, 2), $flat_rate, number_format($ia_tax, 2));

        $final_tax = $ia_tax - $personal_credit;
        $breakdown[] = sprintf(__('Final Iowa tax = Iowa tax (%s) - Iowa personal credit (%s) = %s', 'ustc2025'), number_format($ia_tax, 2), number_format($personal_credit, 2), number_format($final_tax, 2));

        $tax_diff = $final_tax - $withholding;
        $breakdown[] = sprintf(__('Tax - withholding = %s - %s = %s', 'ustc2025'), number_format($final_tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $final_tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function louisiana_tax($gross, $withholding, $settings, &$breakdown)
    {
        $standard_deduction = isset($settings['state_deduction']) ? floatval($settings['state_deduction']) : 0;
        $flat_rate = isset($settings['flat_rate']) ? floatval($settings['flat_rate']) : 0;

        $taxable = max(0, $gross - $standard_deduction);
        $breakdown[] = sprintf(__('TaxableIncome = Total income (%s) - LA standard deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($standard_deduction, 2), number_format($taxable, 2));

        $la_tax = $taxable * ($flat_rate / 100);
        $breakdown[] = sprintf(__('Louisiana tax = %s * %s%% = %s', 'ustc2025'), number_format($taxable, 2), $flat_rate, number_format($la_tax, 2));

        $tax_diff = $la_tax - $withholding;
        $breakdown[] = sprintf(__('Tax - withholding = %s - %s = %s', 'ustc2025'), number_format($la_tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $la_tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function north_dakota_tax($gross, $withholding, $residency, $settings, &$breakdown)
    {
        $federal_settings = $this->get_federal_settings();
        $federal_deduction = isset($federal_settings['std_deduction']) ? floatval($federal_settings['std_deduction']) : 0;

        if ($residency === 'resident') {
            $taxable = $gross - $federal_deduction;
            $breakdown[] = sprintf(__('ND taxable income (resident) = Total income (%s) - Federal deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($federal_deduction, 2), number_format($taxable, 2));
        } else {
            $taxable = $gross - $withholding;
            $breakdown[] = sprintf(__('ND taxable income (non-resident) = Total income (%s) - State withholding (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($withholding, 2), number_format($taxable, 2));
        }

        if ($taxable < 0) {
            $taxable = 0;
        }

        $brackets = isset($settings['brackets']) && !empty($settings['brackets']) ? $settings['brackets'] : [
            ['min_income' => 0, 'max_income' => 55975, 'rate' => 0],
            ['min_income' => 55975, 'max_income' => 252325, 'rate' => 1.95],
            ['min_income' => 252325, 'max_income' => null, 'rate' => 2.5],
        ];

        usort($brackets, function ($a, $b) {
            return floatval($a['min_income']) <=> floatval($b['min_income']);
        });

        $tax = 0;
        foreach ($brackets as $row) {
            $min = floatval($row['min_income']);
            $max = $row['max_income'] === '' ? null : $row['max_income'];
            $rate = floatval($row['rate']);

            if ($taxable <= $min) {
                continue;
            }

            $upper = $max === null ? $taxable : min($max, $taxable);
            $portion = max(0, $upper - $min);
            $segment_tax = $portion * ($rate / 100);
            $tax += $segment_tax;

            $range_label = $max === null ? sprintf(__('above %s', 'ustc2025'), number_format($min, 2)) : sprintf(__('between %s and %s', 'ustc2025'), number_format($min, 2), number_format($max, 2));
            $breakdown[] = sprintf(__('Bracket %s: (%s - %s) * %s%% = %s', 'ustc2025'), $range_label, number_format($upper, 2), number_format($min, 2), $rate, number_format($segment_tax, 2));

            if ($max !== null && $taxable <= $max) {
                break;
            }
        }

        $tax_diff = $tax - $withholding;
        $breakdown[] = sprintf(__('ND tax - withholding = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function pennsylvania_tax($gross, $withholding, $settings, &$breakdown)
    {
        $flat_rate = isset($settings['flat_rate']) ? floatval($settings['flat_rate']) : 0;

        $taxable = max(0, $gross);
        $breakdown[] = sprintf(__('TaxableIncome = Total income (%s)', 'ustc2025'), number_format($taxable, 2));

        $pa_tax = $taxable * ($flat_rate / 100);
        $breakdown[] = sprintf(__('Pennsylvania tax = %s * %s%% = %s', 'ustc2025'), number_format($taxable, 2), $flat_rate, number_format($pa_tax, 2));

        $tax_diff = $pa_tax - $withholding;
        $breakdown[] = sprintf(__('Tax - withholding = %s - %s = %s', 'ustc2025'), number_format($pa_tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $pa_tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function kentucky_tax($gross, $withholding, $settings, &$breakdown)
    {
        $standard_deduction = isset($settings['state_deduction']) ? floatval($settings['state_deduction']) : 0;
        $flat_rate = isset($settings['flat_rate']) ? floatval($settings['flat_rate']) : 0;

        $taxable = max(0, $gross - $standard_deduction);
        $breakdown[] = sprintf(__('TaxableIncome = Total income (%s) - KY standard deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($standard_deduction, 2), number_format($taxable, 2));

        $ky_tax = $taxable * ($flat_rate / 100);
        $breakdown[] = sprintf(__('Kentucky tax = %s * %s%% = %s', 'ustc2025'), number_format($taxable, 2), $flat_rate, number_format($ky_tax, 2));

        if ($taxable <= 15650) {
            $personal_credit = $ky_tax;
            $breakdown[] = sprintf(__('KY personal credit at 100%% of tax because taxable income <= 15,650: %s', 'ustc2025'), number_format($personal_credit, 2));
        } elseif ($taxable < 20865) {
            $personal_credit = $ky_tax * 0.8;
            $breakdown[] = sprintf(__('KY personal credit at 80%% of tax because taxable income between 15,650 and 20,865: %s', 'ustc2025'), number_format($personal_credit, 2));
        } else {
            $personal_credit = 0;
            $breakdown[] = __('KY personal credit not applied because taxable income exceeds 20,865.', 'ustc2025');
        }

        $final_tax = $ky_tax - $personal_credit;
        $breakdown[] = sprintf(__('Final Kentucky tax = KY tax (%s) - KY personal credit (%s) = %s', 'ustc2025'), number_format($ky_tax, 2), number_format($personal_credit, 2), number_format($final_tax, 2));

        $tax_diff = $final_tax - $withholding;
        $breakdown[] = sprintf(__('Tax - withholding = %s - %s = %s', 'ustc2025'), number_format($final_tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $final_tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function maine_tax($gross, $withholding, $residency, $settings, &$breakdown)
    {
        $resident_deduction = isset($settings['deduction_resident']) ? floatval($settings['deduction_resident']) : 0;
        $nonresident_deduction = isset($settings['deduction_nonresident']) ? floatval($settings['deduction_nonresident']) : 0;
        $deduction = $residency === 'resident' ? $resident_deduction : $nonresident_deduction;
        $taxable = max(0, $gross - $deduction);
        $breakdown[] = sprintf(__('TaxableIncome = GrossIncome (%s) - deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($deduction, 2), number_format($taxable, 2));

        $brackets = isset($settings['brackets']) ? $settings['brackets'] : [];
        if (empty($brackets)) {
            $tax = 0;
            $breakdown[] = __('No brackets configured; state tax set to 0.', 'ustc2025');
        } else {
            usort($brackets, function ($a, $b) {
                return floatval($a['min_income']) <=> floatval($b['min_income']);
            });

            $tax = 0;
            foreach ($brackets as $row) {
                $min = floatval($row['min_income']);
                $max = $row['max_income'] === '' ? null : floatval($row['max_income']);
                $rate = floatval($row['rate']);

                if ($taxable <= $min) {
                    continue;
                }

                $upper = $max === null ? $taxable : min($max, $taxable);
                $portion = max(0, $upper - $min);
                $segment_tax = $portion * ($rate / 100);
                $tax += $segment_tax;

                $range_label = $max === null ? sprintf(__('above %s', 'ustc2025'), number_format($min, 2)) : sprintf(__('between %s and %s', 'ustc2025'), number_format($min, 2), number_format($max, 2));
                $breakdown[] = sprintf(__('Bracket %s: (%s - %s) * %s%% = %s', 'ustc2025'), $range_label, number_format($upper, 2), number_format($min, 2), $rate, number_format($segment_tax, 2));

                if ($max !== null && $taxable <= $max) {
                    break;
                }
            }
        }

        $tax_diff = $tax - $withholding;
        $breakdown[] = sprintf(__('Tax - withholding = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));
        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    private function rhode_island_tax($gross, $withholding, $residency, $settings, &$breakdown)
    {
        $rh_personal_deduction_res = isset($settings['rh_personal_deduction_res']) ? floatval($settings['rh_personal_deduction_res']) : 16000;
        $rh_personal_deduction_nonres = isset($settings['rh_personal_deduction_nonres']) ? floatval($settings['rh_personal_deduction_nonres']) : 5100;

        if ($residency === 'resident') {
            $personal_deduction = $rh_personal_deduction_res;
            $breakdown[] = sprintf(__('Rhode Island resident: Taxable income = Total income (%s) - Personal deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($personal_deduction, 2), number_format($gross - $personal_deduction, 2));
        } else {
            $personal_deduction = $rh_personal_deduction_nonres;
            $breakdown[] = sprintf(__('Rhode Island non-resident: Taxable income = Total income (%s) - Personal deduction (%s) = %s', 'ustc2025'), number_format($gross, 2), number_format($personal_deduction, 2), number_format($gross - $personal_deduction, 2));
        }

        $taxable = max(0, $gross - $personal_deduction);

        // Apply Rhode Island tax brackets
        $b1 = 79900;
        $b2 = 181650;
        $r1 = 0.0375;
        $r2 = 0.0475;
        $r3 = 0.0599;

        if ($taxable <= $b1) {
            $tax = $taxable * $r1;
            $breakdown[] = sprintf(__('Tax bracket: $0 to $79,900 at 3.75%% = %s * 3.75%% = %s', 'ustc2025'), number_format($taxable, 2), number_format($tax, 2));
        } elseif ($taxable <= $b2) {
            $tax = ($b1 * $r1) + (($taxable - $b1) * $r2);
            $breakdown[] = sprintf(__('Tax bracket: $0 to $79,900 at 3.75%% = %s', 'ustc2025'), number_format($b1 * $r1, 2));
            $breakdown[] = sprintf(__('Tax bracket: $79,900 to $181,650 at 4.75%% = (%s - %s) * 4.75%% = %s', 'ustc2025'), number_format($taxable, 2), number_format($b1, 2), number_format(($taxable - $b1) * $r2, 2));
            $breakdown[] = sprintf(__('Total Rhode Island state tax = %s', 'ustc2025'), number_format($tax, 2));
        } else {
            $tax = ($b1 * $r1) + (($b2 - $b1) * $r2) + (($taxable - $b2) * $r3);
            $breakdown[] = sprintf(__('Tax bracket: $0 to $79,900 at 3.75%% = %s', 'ustc2025'), number_format($b1 * $r1, 2));
            $breakdown[] = sprintf(__('Tax bracket: $79,900 to $181,650 at 4.75%% = %s', 'ustc2025'), number_format(($b2 - $b1) * $r2, 2));
            $breakdown[] = sprintf(__('Tax bracket: $181,650 or more at 5.99%% = (%s - %s) * 5.99%% = %s', 'ustc2025'), number_format($taxable, 2), number_format($b2, 2), number_format(($taxable - $b2) * $r3, 2));
            $breakdown[] = sprintf(__('Total Rhode Island state tax = %s', 'ustc2025'), number_format($tax, 2));
        }

        $tax = round($tax, 2);
        $tax_diff = $tax - $withholding;
        $breakdown[] = sprintf(__('Tax - withholding = %s - %s = %s', 'ustc2025'), number_format($tax, 2), number_format($withholding, 2), number_format($tax_diff, 2));

        return ['tax' => $tax, 'tax_diff' => $tax_diff, 'breakdown' => $breakdown];
    }

    /* ---------------------------------------------------------------------
     * Tax year 2026: calculation
     * All amounts carry cents; nothing is rounded here (only the displayed
     * result is rounded, in format_result_message()).
     * ------------------------------------------------------------------- */

    private function money_2026($value)
    {
        return number_format($value, 2);
    }

    private function num_2026($settings, $key)
    {
        return isset($settings[$key]) && $settings[$key] !== '' ? floatval($settings[$key]) : 0.0;
    }

    /**
     * The one marginal bracket function for 2026: sums tax per segment.
     * Rows are [up_to, rate(%)]; '' as up_to = no upper limit. If the last row
     * has a limit anyway, its rate continues above it (income is never left untaxed).
     */
    private function marginal_tax_2026($taxable, $brackets, &$breakdown)
    {
        $taxable = max(0, $taxable);
        if ($taxable <= 0) {
            $breakdown[] = __('Taxable income is 0: no tax from brackets.', 'ustc2025');
            return 0.0;
        }
        $rows = $this->sort_rows_2026(array_values(is_array($brackets) ? $brackets : []), 'up_to');
        $tax = 0.0;
        $lower = 0.0;
        $last_rate = 0.0;
        foreach ($rows as $row) {
            $upper = $row['up_to'] === '' ? INF : floatval($row['up_to']);
            $rate = floatval($row['rate']);
            $last_rate = $rate;
            if ($upper <= $lower) {
                continue;
            }
            $top = min($taxable, $upper);
            $portion = $top - $lower;
            $part = $portion * $rate / 100;
            $tax += $part;
            $breakdown[] = sprintf(__('%1$s to %2$s at %3$s%%: %4$s x %3$s%% = %5$s', 'ustc2025'),
                $this->money_2026($lower), $this->money_2026($top), $rate, $this->money_2026($portion), $this->money_2026($part));
            $lower = $upper;
            if ($taxable <= $upper) {
                break;
            }
        }
        if ($taxable > $lower) {
            $portion = $taxable - $lower;
            $part = $portion * $last_rate / 100;
            $tax += $part;
            $breakdown[] = sprintf(__('Above %1$s at %2$s%% (last bracket continues): %3$s x %2$s%% = %4$s', 'ustc2025'),
                $this->money_2026($lower), $last_rate, $this->money_2026($portion), $this->money_2026($part));
        }
        $breakdown[] = sprintf(__('Tax from brackets = %s', 'ustc2025'), $this->money_2026($tax));
        return $tax;
    }

    /** First row whose limit column is >= $x ('' = no limit); null when no row matches. */
    private function lookup_2026($rows, $limit_col, $value_col, $x)
    {
        if (!is_array($rows)) {
            return null;
        }
        foreach ($this->sort_rows_2026(array_values($rows), $limit_col) as $row) {
            if ($row[$limit_col] === '' || $x <= floatval($row[$limit_col])) {
                return floatval($row[$value_col]);
            }
        }
        return null;
    }

    /** Taxable = max(0, G - standard deduction (by residency) - exemption). */
    private function taxable_2026($gross, $residency, $s, &$breakdown)
    {
        $std_key = $residency === 'resident' ? 'std_deduction_r' : 'std_deduction_nr';
        $std = $this->num_2026($s, $std_key);
        $exemption = $this->num_2026($s, 'exemption');
        $taxable = max(0, $gross - $std - $exemption);
        if (isset($s['exemption'])) {
            $breakdown[] = sprintf(__('Taxable income = max(0, total income %1$s - standard deduction %2$s - exemption %3$s) = %4$s', 'ustc2025'),
                $this->money_2026($gross), $this->money_2026($std), $this->money_2026($exemption), $this->money_2026($taxable));
        } else {
            $breakdown[] = sprintf(__('Taxable income = max(0, total income %1$s - standard deduction %2$s) = %3$s', 'ustc2025'),
                $this->money_2026($gross), $this->money_2026($std), $this->money_2026($taxable));
        }
        return $taxable;
    }

    /** Flat rate when the state has one, otherwise its brackets. */
    private function base_tax_2026($taxable, $s, &$breakdown)
    {
        if (isset($s['flat_rate'])) {
            $rate = $this->num_2026($s, 'flat_rate');
            $tax = $taxable * $rate / 100;
            $breakdown[] = sprintf(__('Tax = %1$s x %2$s%% = %3$s', 'ustc2025'), $this->money_2026($taxable), $rate, $this->money_2026($tax));
            return $tax;
        }
        return $this->marginal_tax_2026($taxable, isset($s['brackets']) ? $s['brackets'] : [], $breakdown);
    }

    /** Tax after credit, never below 0. */
    private function apply_credit_2026($tax, $credit, $label, &$breakdown)
    {
        if ($credit == 0) {
            return $tax;
        }
        $after = max(0, $tax - $credit);
        $breakdown[] = sprintf(__('Tax after %1$s = max(0, %2$s - %3$s) = %4$s', 'ustc2025'), $label, $this->money_2026($tax), $this->money_2026($credit), $this->money_2026($after));
        if ($after == 0 && $tax > 0) {
            $breakdown[] = __('Credit covers the whole tax: full refund of state withholding.', 'ustc2025');
        }
        return $after;
    }

    private function finish_2026($tax, $withholding, $breakdown)
    {
        $tax = max(0, $tax);
        $diff = $tax - $withholding;
        $breakdown[] = sprintf(__('Result = tax %1$s - state withholding %2$s = %3$s (%4$s)', 'ustc2025'),
            $this->money_2026($tax), $this->money_2026($withholding), $this->money_2026($diff), $diff < 0 ? __('refund', 'ustc2025') : __('owed', 'ustc2025'));
        return ['tax' => $tax, 'tax_diff' => $diff, 'breakdown' => $breakdown];
    }

    private function full_refund_2026($withholding, $reason, $breakdown)
    {
        $breakdown[] = $reason;
        $breakdown[] = sprintf(__('Tax = 0; result = -state withholding = %s (full refund)', 'ustc2025'), $this->money_2026(-$withholding));
        return ['tax' => 0.0, 'tax_diff' => -$withholding, 'breakdown' => $breakdown];
    }

    private function calculate_federal_2026($gross, $federal_withholding, $state_withholding, $residency, $settings)
    {
        $breakdown = [__('Federal, tax year 2026', 'ustc2025')];
        if ($residency === 'resident') {
            $std = $this->num_2026($settings, 'std_deduction');
            $taxable = max(0, $gross - $std);
            $breakdown[] = sprintf(__('Taxable income = max(0, total income %1$s - standard deduction %2$s) = %3$s', 'ustc2025'),
                $this->money_2026($gross), $this->money_2026($std), $this->money_2026($taxable));
        } else {
            $taxable = max(0, $gross - $state_withholding);
            $breakdown[] = sprintf(__('Taxable income = max(0, total income %1$s - state withholding %2$s) = %3$s', 'ustc2025'),
                $this->money_2026($gross), $this->money_2026($state_withholding), $this->money_2026($taxable));
        }
        $tax = $this->marginal_tax_2026($taxable, isset($settings['brackets']) ? $settings['brackets'] : [], $breakdown);
        $diff = $tax - $federal_withholding;
        $breakdown[] = sprintf(__('Result = tax %1$s - federal withholding %2$s = %3$s', 'ustc2025'),
            $this->money_2026($tax), $this->money_2026($federal_withholding), $this->money_2026($diff));
        return ['tax' => $tax, 'tax_diff' => $diff, 'breakdown' => $breakdown];
    }

    private function calculate_state_2026($code, $gross, $withholding, $residency, $s, $federal_result)
    {
        $all_meta = $this->meta_2026();
        $meta = $all_meta[$code];
        $breakdown = [sprintf(__('%1$s, tax year 2026, %2$s', 'ustc2025'), $code, $residency === 'resident' ? __('resident', 'ustc2025') : __('non-resident', 'ustc2025'))];

        if ($meta['method'] === 'none') {
            return $this->full_refund_2026($withholding, __('No state income tax.', 'ustc2025'), $breakdown);
        }

        if (isset($s['full_refund_gross']) && (!$meta['full_refund_resident_only'] || $residency === 'resident')) {
            $threshold = $this->num_2026($s, 'full_refund_gross');
            $hit = $meta['full_refund_compare'] === 'lt' ? $gross < $threshold : $gross <= $threshold;
            if ($hit) {
                return $this->full_refund_2026($withholding, sprintf(__('Total income %1$s %2$s threshold %3$s.', 'ustc2025'),
                    $this->money_2026($gross), $meta['full_refund_compare'] === 'lt' ? '<' : '<=', $this->money_2026($threshold)), $breakdown);
            }
        }

        if ($meta['method'] === 'generic') {
            return $this->generic_state_2026($gross, $withholding, $residency, $s, $breakdown);
        }
        $method = $meta['method'];
        return $this->$method($gross, $withholding, $residency, $s, $federal_result, $breakdown);
    }

    /** Deduction(s) -> flat rate or brackets -> credit (floored at 0) -> tax - W. */
    private function generic_state_2026($gross, $withholding, $residency, $s, $breakdown)
    {
        $taxable = $this->taxable_2026($gross, $residency, $s, $breakdown);
        $tax = $this->base_tax_2026($taxable, $s, $breakdown);
        $credit = $this->num_2026($s, $residency === 'resident' ? 'credit_r' : 'credit_nr');
        $tax = $this->apply_credit_2026($tax, $credit, __('credit', 'ustc2025'), $breakdown);
        return $this->finish_2026($tax, $withholding, $breakdown);
    }

    /* ---- 2026 states with special logic. Each receives the breakdown started
     * by calculate_state_2026() and ends with finish_2026(). ---- */

    /** AL: standard deduction slides with G; personal exemption; same for R and NR. */
    private function alabama_tax_2026($gross, $withholding, $residency, $s, $federal_result, $breakdown)
    {
        $max = $this->num_2026($s, 'al_std_max');
        $min = $this->num_2026($s, 'al_std_min');
        $start = $this->num_2026($s, 'al_phase_start');
        $step = $this->num_2026($s, 'al_phase_step');
        $reduction = $this->num_2026($s, 'al_phase_reduction');
        if ($gross < $start || $step <= 0) {
            $std = $max;
            $breakdown[] = sprintf(__('Standard deduction: total income below %1$s, deduction = %2$s', 'ustc2025'), $this->money_2026($start), $this->money_2026($std));
        } else {
            $steps = floor(($gross - $start) / $step) + 1;
            $std = max($min, $max - $reduction * $steps);
            $breakdown[] = sprintf(__('Standard deduction = max(%1$s, %2$s - %3$s x %4$d started steps of %5$s above %6$s) = %7$s', 'ustc2025'),
                $this->money_2026($min), $this->money_2026($max), $this->money_2026($reduction), $steps, $this->money_2026($step), $this->money_2026($start), $this->money_2026($std));
        }
        $exemption = $this->num_2026($s, 'exemption');
        $taxable = max(0, $gross - $std - $exemption);
        $breakdown[] = sprintf(__('Taxable income = max(0, %1$s - %2$s - personal exemption %3$s) = %4$s', 'ustc2025'),
            $this->money_2026($gross), $this->money_2026($std), $this->money_2026($exemption), $this->money_2026($taxable));
        $tax = $this->marginal_tax_2026($taxable, $s['brackets'], $breakdown);
        return $this->finish_2026($tax, $withholding, $breakdown);
    }

    /** ID: flat rate + Permanent Building Fund; no tax at all when taxable income is 0. */
    private function idaho_tax_2026($gross, $withholding, $residency, $s, $federal_result, $breakdown)
    {
        $taxable = $this->taxable_2026($gross, $residency, $s, $breakdown);
        if ($taxable <= 0) {
            $breakdown[] = __('Taxable income is 0: no Idaho tax and no Permanent Building Fund.', 'ustc2025');
            return $this->finish_2026(0.0, $withholding, $breakdown);
        }
        $tax = $this->base_tax_2026($taxable, $s, $breakdown);
        $fund = $this->num_2026($s, 'building_fund');
        $total = $tax + $fund;
        $breakdown[] = sprintf(__('Tax = %1$s + Permanent Building Fund %2$s = %3$s', 'ustc2025'), $this->money_2026($tax), $this->money_2026($fund), $this->money_2026($total));
        return $this->finish_2026($total, $withholding, $breakdown);
    }

    /** KY: flat rate; credit = percentage of the tax, chosen by taxable income. */
    private function kentucky_tax_2026($gross, $withholding, $residency, $s, $federal_result, $breakdown)
    {
        $taxable = $this->taxable_2026($gross, $residency, $s, $breakdown);
        $tax = $this->base_tax_2026($taxable, $s, $breakdown);
        $percent = $this->lookup_2026($s['ky_credit_tiers'], 'taxable_up_to', 'credit_percent', $taxable);
        $percent = $percent === null ? 0.0 : $percent;
        $credit = $tax * $percent / 100;
        $breakdown[] = sprintf(__('Credit = %1$s%% of tax (taxable income %2$s) = %3$s', 'ustc2025'), $percent, $this->money_2026($taxable), $this->money_2026($credit));
        $tax = $this->apply_credit_2026($tax, $credit, __('credit', 'ustc2025'), $breakdown);
        return $this->finish_2026($tax, $withholding, $breakdown);
    }

    /** MD: state brackets + local tax on taxable income. */
    private function maryland_tax_2026($gross, $withholding, $residency, $s, $federal_result, $breakdown)
    {
        $taxable = $this->taxable_2026($gross, $residency, $s, $breakdown);
        $state_tax = $this->marginal_tax_2026($taxable, $s['brackets'], $breakdown);
        $rate = $this->num_2026($s, 'local_rate');
        $local = $taxable * $rate / 100;
        $breakdown[] = sprintf(__('Local tax = %1$s x %2$s%% = %3$s', 'ustc2025'), $this->money_2026($taxable), $rate, $this->money_2026($local));
        $total = $state_tax + $local;
        $breakdown[] = sprintf(__('Total tax = state %1$s + local %2$s = %3$s', 'ustc2025'), $this->money_2026($state_tax), $this->money_2026($local), $this->money_2026($total));
        return $this->finish_2026($total, $withholding, $breakdown);
    }

    /** MO: resident standard deduction; non-resident subtracts federal tax x factor (factor by federal tax). */
    private function missouri_tax_2026($gross, $withholding, $residency, $s, $federal_result, $breakdown)
    {
        if ($residency === 'resident') {
            $taxable = $this->taxable_2026($gross, $residency, $s, $breakdown);
        } else {
            $federal_tax = isset($federal_result['tax']) ? floatval($federal_result['tax']) : 0.0;
            $percent = $this->lookup_2026($s['mo_nr_factors'], 'federal_tax_up_to', 'percent', $federal_tax);
            $percent = $percent === null ? 0.0 : $percent;
            $subtract = $federal_tax * $percent / 100;
            $taxable = max(0, $gross - $subtract);
            $breakdown[] = sprintf(__('Federal tax %1$s x factor %2$s%% = %3$s', 'ustc2025'), $this->money_2026($federal_tax), $percent, $this->money_2026($subtract));
            $breakdown[] = sprintf(__('Taxable income = max(0, %1$s - %2$s) = %3$s', 'ustc2025'), $this->money_2026($gross), $this->money_2026($subtract), $this->money_2026($taxable));
        }
        $tax = $this->marginal_tax_2026($taxable, $s['brackets'], $breakdown);
        return $this->finish_2026($tax, $withholding, $breakdown);
    }

    /** MT: resident standard deduction; non-resident taxable = G - state withholding. */
    private function montana_tax_2026($gross, $withholding, $residency, $s, $federal_result, $breakdown)
    {
        if ($residency === 'resident') {
            $taxable = $this->taxable_2026($gross, $residency, $s, $breakdown);
        } else {
            $taxable = max(0, $gross - $withholding);
            $breakdown[] = sprintf(__('Taxable income = max(0, total income %1$s - state withholding %2$s) = %3$s', 'ustc2025'),
                $this->money_2026($gross), $this->money_2026($withholding), $this->money_2026($taxable));
        }
        $tax = $this->marginal_tax_2026($taxable, $s['brackets'], $breakdown);
        return $this->finish_2026($tax, $withholding, $breakdown);
    }

    /** NY: brackets; credit chosen by total income. */
    private function new_york_tax_2026($gross, $withholding, $residency, $s, $federal_result, $breakdown)
    {
        $taxable = $this->taxable_2026($gross, $residency, $s, $breakdown);
        $tax = $this->marginal_tax_2026($taxable, $s['brackets'], $breakdown);
        $credit = $this->lookup_2026($s['ny_credit_table'], 'gross_up_to', 'credit', $gross);
        $credit = $credit === null ? 0.0 : $credit;
        $breakdown[] = sprintf(__('Credit for total income %1$s = %2$s', 'ustc2025'), $this->money_2026($gross), $this->money_2026($credit));
        $tax = $this->apply_credit_2026($tax, $credit, __('credit', 'ustc2025'), $breakdown);
        return $this->finish_2026($tax, $withholding, $breakdown);
    }

    /** OH: no tax up to the threshold; above it base tax + rate on the excess. */
    private function ohio_tax_2026($gross, $withholding, $residency, $s, $federal_result, $breakdown)
    {
        $taxable = $this->taxable_2026($gross, $residency, $s, $breakdown);
        $threshold = $this->num_2026($s, 'oh_threshold');
        if ($taxable <= $threshold) {
            $breakdown[] = sprintf(__('Taxable income %1$s <= %2$s: no tax.', 'ustc2025'), $this->money_2026($taxable), $this->money_2026($threshold));
            return $this->finish_2026(0.0, $withholding, $breakdown);
        }
        $base = $this->num_2026($s, 'oh_base_tax');
        $rate = $this->num_2026($s, 'oh_rate');
        $tax = $base + ($taxable - $threshold) * $rate / 100;
        $breakdown[] = sprintf(__('Tax = %1$s + (%2$s - %3$s) x %4$s%% = %5$s', 'ustc2025'),
            $this->money_2026($base), $this->money_2026($taxable), $this->money_2026($threshold), $rate, $this->money_2026($tax));
        return $this->finish_2026($tax, $withholding, $breakdown);
    }

    /** OR: taxable = G - deduction - calculated federal tax; resident credit. */
    private function oregon_tax_2026($gross, $withholding, $residency, $s, $federal_result, $breakdown)
    {
        $std = $this->num_2026($s, $residency === 'resident' ? 'std_deduction_r' : 'std_deduction_nr');
        $federal_tax = isset($federal_result['tax']) ? floatval($federal_result['tax']) : 0.0;
        $taxable = max(0, $gross - $std - $federal_tax);
        $breakdown[] = sprintf(__('Taxable income = max(0, total income %1$s - deduction %2$s - calculated federal tax %3$s) = %4$s', 'ustc2025'),
            $this->money_2026($gross), $this->money_2026($std), $this->money_2026($federal_tax), $this->money_2026($taxable));
        $tax = $this->marginal_tax_2026($taxable, $s['brackets'], $breakdown);
        $credit = $this->num_2026($s, $residency === 'resident' ? 'credit_r' : 'credit_nr');
        $tax = $this->apply_credit_2026($tax, $credit, __('credit', 'ustc2025'), $breakdown);
        return $this->finish_2026($tax, $withholding, $breakdown);
    }

    /** SC: low rate below the switch; high rate minus a subtraction from it. */
    private function south_carolina_tax_2026($gross, $withholding, $residency, $s, $federal_result, $breakdown)
    {
        $taxable = $this->taxable_2026($gross, $residency, $s, $breakdown);
        $threshold = $this->num_2026($s, 'sc_threshold');
        if ($taxable < $threshold) {
            $rate = $this->num_2026($s, 'sc_low_rate');
            $tax = $taxable * $rate / 100;
            $breakdown[] = sprintf(__('Taxable income below %1$s: tax = %2$s x %3$s%% = %4$s', 'ustc2025'),
                $this->money_2026($threshold), $this->money_2026($taxable), $rate, $this->money_2026($tax));
        } else {
            $rate = $this->num_2026($s, 'sc_high_rate');
            $subtract = $this->num_2026($s, 'sc_high_subtract');
            $tax = max(0, $taxable * $rate / 100 - $subtract);
            $breakdown[] = sprintf(__('Taxable income from %1$s: tax = max(0, %2$s x %3$s%% - %4$s) = %5$s', 'ustc2025'),
                $this->money_2026($threshold), $this->money_2026($taxable), $rate, $this->money_2026($subtract), $this->money_2026($tax));
        }
        return $this->finish_2026($tax, $withholding, $breakdown);
    }

    /** UT: G x rate; resident credit phases out above a total income threshold. */
    private function utah_tax_2026($gross, $withholding, $residency, $s, $federal_result, $breakdown)
    {
        $rate = $this->num_2026($s, 'flat_rate');
        $tax = $gross * $rate / 100;
        $breakdown[] = sprintf(__('Utah tax = total income %1$s x %2$s%% = %3$s', 'ustc2025'), $this->money_2026($gross), $rate, $this->money_2026($tax));
        if ($residency === 'resident') {
            $max = $this->num_2026($s, 'ut_credit_max');
            $start = $this->num_2026($s, 'ut_phaseout_start');
            $po_rate = $this->num_2026($s, 'ut_phaseout_rate');
            $credit = min($max, max(0, $max - ($gross - $start) * $po_rate / 100));
            $breakdown[] = sprintf(__('Credit = %1$s - %2$s%% x (%3$s - %4$s), between 0 and %1$s = %5$s', 'ustc2025'),
                $this->money_2026($max), $po_rate, $this->money_2026($gross), $this->money_2026($start), $this->money_2026($credit));
            $tax = $this->apply_credit_2026($tax, $credit, __('credit', 'ustc2025'), $breakdown);
        } else {
            $breakdown[] = __('Non-resident: no credit.', 'ustc2025');
        }
        return $this->finish_2026($tax, $withholding, $breakdown);
    }

    /** VA: brackets; low-income credit when total income is at or below the limit. */
    private function virginia_tax_2026($gross, $withholding, $residency, $s, $federal_result, $breakdown)
    {
        $taxable = $this->taxable_2026($gross, $residency, $s, $breakdown);
        $tax = $this->marginal_tax_2026($taxable, $s['brackets'], $breakdown);
        $limit = $this->num_2026($s, 'va_low_income_gross');
        if ($gross <= $limit) {
            $tax = $this->apply_credit_2026($tax, $this->num_2026($s, 'va_low_income_credit'), __('low-income credit', 'ustc2025'), $breakdown);
        } else {
            $breakdown[] = sprintf(__('Total income above %s: no low-income credit.', 'ustc2025'), $this->money_2026($limit));
        }
        return $this->finish_2026($tax, $withholding, $breakdown);
    }
}

new USTaxCalculator2025();
