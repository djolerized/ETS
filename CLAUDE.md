# CLAUDE.md - AI Assistant Guide for ETS (US Tax Calculator)

## Project Overview

A WordPress plugin that calculates US federal and state income tax refunds/amounts owed for **tax years 2025 and 2026**. The user picks the tax year in the form (default 2026). Each result is shown for both resident and non-resident scenarios.

- Frontend: `[us_tax_calculator_2025]` shortcode. The shortcode and the file name keep "2025" so existing pages keep working.
- Admin: **US Tax Calculator 2025** menu with a year switch (2025 / 2026) above the Federal / States / Control tabs.
- Rules: 2025 follows the existing code (described in `docs/ets-pravila-po-drzavama.md`) plus the fixes listed below. 2026 follows `docs/ets-specifikacija-2026.md`, which is the source of truth (in Serbian).

Coverage: 2025 covers 43 states + DC. 2026 adds Kansas, New Mexico and West Virginia (46 states + DC); those three show **N/A** when 2025 is selected. **IN, MS, NE, OK are not covered** in either year.

## Repository Structure

```
ETS/
├── us-tax-calculator-2025.php      # The whole plugin (single file, ~4000 lines)
├── docs/
│   ├── ets-specifikacija-2026.md   # 2026 rules (source of truth, Serbian)
│   └── ets-pravila-po-drzavama.md  # How the 2025 code behaves, incl. known bugs
├── tests/
│   ├── run.php                     # CLI test runner (php tests/run.php)
│   ├── baseline-2025.json          # 2025 results recorded before the 2026 work
│   ├── show.php                    # Print one calculation with its breakdown
│   ├── coexist.php                 # Checks two plugin files can be active together
│   └── wp-stubs.php                # Minimal WordPress function stubs
├── tools/
│   └── build-test-edition.php      # Builds the side-by-side TEST edition into dist/
└── CLAUDE.md
```

`dist/` is git-ignored build output.

## Architecture

### Single class: `USTaxCalculator2025`

| Section | Lines (approx.) | Purpose |
|---------|-----------------|---------|
| Properties & constructor | 1–155 | Option names, edition config (live/test), state list, `states_for_year()`, test-edition settings copy |
| 2025 defaults | 155–640 | `defaults_federal()`, `defaults_states()` |
| WP integration | 640–740 | Assets, admin menu, `register_settings()` (4 options) |
| 2025 sanitizing | 740–930 | `sanitize_state_settings()` |
| 2026 settings & admin | 930–1370 | `defaults_*_2026()`, `meta_2026()`, `notes_2026()`, labels, `sanitize_*_settings_2026()`, `render_admin_2026()` |
| Admin page | 1370–1750 | `render_admin_page()`: year switch, then the 2025 tabs (unchanged) or the 2026 tabs |
| Control tool, shortcode, display | 1745–1930 | `render_control_tool()`, `render_shortcode()`, `display_amount()`, `format_result_message()` |
| Year dispatch | 1930–1955 | `calculate_federal_for_year()`, `calculate_state_for_year()` |
| 2025 calculation | 1955–3595 | `calculate_federal()`, `calculate_state()` and the 2025 `*_tax()` methods |
| 2026 calculation | 3595–end | Engine (`marginal_tax_2026()`, generic routine, federal) and the 12 special `*_tax_2026()` methods |

### Data flow

1. The user submits tax year, total income (G), federal withholding, state withholding (W) and state.
2. `calculate_federal_for_year()` and `calculate_state_for_year()` route by year. Federal is computed for both residencies, and each state scenario gets the federal result for the same residency (OR and MO use it).
3. Every calculation returns `['tax' => float, 'tax_diff' => float, 'breakdown' => array]` and may add `'na' => true`.
4. `tax_diff` = tax − withholding (negative = refund, positive = owed).
5. Display: `display_amount()` rounds `abs(tax_diff)` to whole dollars, half up (0.01–0.49 down, 0.50–0.99 up). Calculations keep cents; nothing else is rounded.

### Tax year 2025

- Options: `ustc2025_federal_settings`, `us_tax_calculator_states_2025`. **Do not rename or migrate them**: the client has saved values.
- Code is unchanged except for these fixes: Idaho sign (`tax − W`), Ohio 342 add-on only when taxable > 26,050, and federal non-resident brackets now include 32/35/37%.
- Do not change 2025 behaviour without an explicit request. `tests/baseline-2025.json` records the results from before the 2026 work, and the test runner allows only the three fixes above to differ.

### Tax year 2026

- Options: `ustc2026_federal_settings`, `us_tax_calculator_states_2026`.
- **Every 2026 number lives in settings** (editable in admin). Calculation methods only read settings; never hardcode a 2026 value in a method.
- `defaults_states_2026()`: per state, only numbers and tables. Common keys are `std_deduction_r`, `std_deduction_nr`, `exemption` (both residencies), `flat_rate` **or** `brackets`, `credit_r`, `credit_nr` and `full_refund_gross`. Special states add prefixed keys (`al_*`, `oh_*`, `sc_*`, `ut_*`, `va_*`, `building_fund`, `local_rate`, `ky_credit_tiers`, `mo_nr_factors`, `ny_credit_table`).
- Brackets: `[['up_to' => float|'', 'rate' => percent], ...]`, where `''` means "and above". There is no `min_income` and no `base_tax`.
- `meta_2026()`: fixed, non-editable logic per state: `method` (`none`, `generic` or a `*_tax_2026` method name), `full_refund_compare` (`lte`/`lt`) and `full_refund_resident_only`.
- `marginal_tax_2026()` is **the only** bracket function for 2026 (sum per segment). Do not use `apply_brackets()` or `progressive_tax()` for 2026.
- `calculate_state_2026()` handles no-tax states and full-refund thresholds, then runs either `generic_state_2026()` (deductions → flat or brackets → credit floored at 0 → `tax − W`) or a special method.
- Special methods: AL, ID, KY, MD, MO, MT, NY, OH, OR, SC, UT, VA. Each has the signature `($gross, $withholding, $residency, $s, $federal_result, $breakdown)`, reuses `taxable_2026()`, `base_tax_2026()`, `apply_credit_2026()` and `lookup_2026()`, and ends with `finish_2026()`.
- Taxable income is floored at 0, and tax after credits is floored at 0.
- Federal 2026: resident G − standard deduction; non-resident G − state withholding; the same brackets for both, from settings. Federal 2026 rates are percentages, unlike 2025 federal rates, which are decimals.

### Adding or changing a 2026 state

1. Put its numbers in `defaults_states_2026()` and add a label for each new key in `field_labels_2026()` (and `column_labels_2026()` for new table columns). Admin rendering and sanitizing are generated from the defaults.
2. If the generic routine fits, there is nothing else to do: `meta_2026()` defaults to `generic`.
3. Otherwise add a `{state}_tax_2026()` method, register it in `meta_2026()` and describe the rule in `notes_2026()`.
4. Add expected values to `tests/run.php`.

### Editions (live / test)

The constructor takes `['edition' => 'test']` to switch the option names (`ustc_test_*`), shortcode (`[us_tax_calculator_test]`), admin menu slug (`ustc-test`), settings groups and asset handles. `php tools/build-test-edition.php` writes `dist/us-tax-calculator-test/us-tax-calculator-test.php` (class `USTaxCalculatorTestEdition`), which can be active next to the live plugin, old or new.

- On its first run, the test edition copies the live 2025 settings. Its admin has a button to copy them again.
- Each form posts a hidden `ustc_instance`, and an edition handles only its own submissions. The old live plugin (before 2026) ignores that field, so with both shortcodes on one page a test-form submission also shows the old plugin's 2025 result.
- Never hardcode the menu slug `ustc2025` or option names. Use `$this->menu_slug`, `$this->option_*` and `$this->group_prefix`.

## Development Workflow

There is no build system or package manager. The plugin is pure PHP with inline CSS/JS.

### Tests

```
php tests/run.php                       # all checks (should end with "0 failed")
php tests/show.php 2026 "Ohio" resident 40000 500 3000   # one case with breakdown
php -l us-tax-calculator-2025.php
php tools/build-test-edition.php
php tests/coexist.php OLD_OR_NEW_LIVE.php dist/us-tax-calculator-test/us-tax-calculator-test.php
```

`tests/run.php` covers:
- the 2025 regression against the baseline (all states, both residencies, 7 incomes)
- the 2026 expected values from the spec, plus hand-computed boundary cases
- invariants for every state and residency: tax ≥ 0, Rez = tax − W, non-empty breakdown
- display rounding
- the 2026 settings form round trip and admin labels
- rendering of every admin tab, the shortcode and the Control tool, with PHP notices counted as failures

Never re-record the baseline (`--record-baseline`) to make a failing 2025 check pass.

### Installation

Live: copy `us-tax-calculator-2025.php` into `wp-content/plugins/<folder>/` (replace the existing file to upgrade; the settings stay). Test edition: upload `dist/us-tax-calculator-test.zip` via Plugins → Add New → Upload and put `[us_tax_calculator_test]` on a page.

## Conventions

- PSR-12 style PHP, 4-space indentation; WordPress APIs for hooks and options.
- Escape output (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`); sanitize input (`sanitize_text_field`, casts).
- User-facing strings use `__()` with the `ustc2025` text domain.
- Every calculation step appends a readable line to the breakdown.
- Georgia uses the code `GE`, not `GA`. Do not change it.
- Commit messages: `Add {State} ({code}) ...`, `Fix {State} tax calculation ...`, `Update {State} ...`.

## Key Gotchas

- **Rate formats**: state rates are percentages in both years. Federal rates are decimals in 2025 (hardcoded in `calculate_federal()`) and percentages in 2026 settings.
- **2025 state methods** have inconsistent signatures (some take `&$breakdown`), and 2025 uses `apply_brackets()` (single row + `base_tax`). Leave them as they are unless asked.
- **2025 generic fallback** in `calculate_state()` handles AZ, MA, MI, NC and NJ. `new_jersey_tax()` is dead code. In the 2025 generic path the credit is subtracted from `tax_diff` without a floor.
- **Oregon 2025** is calculated from `or_resident_deduction` and `or_personal_exemption`. Its admin tab edits those two fields, and `sanitize_state_settings()` keeps them. The 2025 sanitizer drops any custom key it does not list explicitly, so a new 2025 custom field needs a line there too.
- **Settings forms post all states at once** (hidden tabs). A state missing from the form is reset to defaults by the sanitizer.
