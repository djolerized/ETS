<?php
/** Minimal WordPress stubs for running the plugin from the CLI. */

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
$GLOBALS['ustc_test_shortcodes'] = [];
$GLOBALS['ustc_test_actions'] = [];
function add_shortcode($tag, $cb) { $GLOBALS['ustc_test_shortcodes'][$tag][] = $cb; }
function add_action($hook, $cb, $prio = 10, $args = 1) { $GLOBALS['ustc_test_actions'][$hook][] = $cb; }
function update_option($name, $value) { $GLOBALS['ustc_test_options'][$name] = $value; return true; }
function current_user_can($cap) { return true; }
function settings_fields($group) { echo '<input type="hidden" name="option_page" value="' . htmlspecialchars($group) . '" />'; }
function submit_button($text = null) { echo '<button type="submit">' . htmlspecialchars((string) ($text ?? 'Save')) . '</button>'; }
function admin_url($path = '') { return 'http://example.test/wp-admin/' . $path; }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function esc_js($text) { return addslashes((string) $text); }
function wp_nonce_field($action) { echo '<input type="hidden" name="_wpnonce" value="x" />'; }
function check_admin_referer($action) { return true; }
function wp_register_style() {}
function wp_enqueue_style() {}
function wp_add_inline_style() {}
function wp_register_script() {}
function wp_enqueue_script() {}
function wp_add_inline_script() {}
function add_menu_page($page_title, $menu_title, $cap, $slug, $cb) { $GLOBALS['ustc_test_menus'][] = $slug; }
function register_setting($group, $option, $args = []) { $GLOBALS['ustc_test_settings'][] = $option; }
function get_option($name, $default = false) {
    return array_key_exists($name, $GLOBALS['ustc_test_options']) ? $GLOBALS['ustc_test_options'][$name] : $default;
}
function wp_parse_args($args, $defaults = []) { return array_merge($defaults, (array) $args); }
function selected($a, $b, $echo = true) { return (string) $a === (string) $b ? ' selected="selected"' : ''; }
