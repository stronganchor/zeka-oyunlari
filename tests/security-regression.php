<?php
/**
 * Static security regression checks for the single-file plugin.
 */

$source_path = dirname(__DIR__) . '/zeka-oyunlari.php';
$source = file_get_contents($source_path);
if (!is_string($source)) {
	fwrite(STDERR, "Could not read zeka-oyunlari.php.\n");
	exit(1);
}

$roster_path = dirname(__DIR__) . '/games/roster-1000/game.php';
$roster_source = file_get_contents($roster_path);
if (!is_string($roster_source)) {
	fwrite(STDERR, "Could not read games/roster-1000/game.php.\n");
	exit(1);
}

$agent_rules = file_get_contents(dirname(__DIR__) . '/AGENTS.md');
$security_policy = file_get_contents(dirname(__DIR__) . '/SECURITY.md');
if (!is_string($agent_rules) || !is_string($security_policy)) {
	fwrite(STDERR, "Could not read AGENTS.md or SECURITY.md.\n");
	exit(1);
}

$failures = array();
$require_text = static function ($needle, $message) use ($source, &$failures) {
	if (strpos($source, $needle) === false) {
		$failures[] = $message;
	}
};

if (!preg_match('/^\s*\*\s+Version:\s+([^\s]+)$/m', $source, $header_match) ||
	!preg_match("/define\\('ZO_PLUGIN_VERSION',\\s*'([^']+)'\\);/", $source, $constant_match) ||
	$header_match[1] !== $constant_match[1]) {
	$failures[] = 'Plugin header and ZO_PLUGIN_VERSION must remain synchronized.';
}

$require_text("'.private/zeka-oyunlari/codex-reports'", 'The default report mirror must remain outside the WordPress webroot.');
$require_text("defined('ZO_CODEX_REPORT_MIRROR_DIR')", 'The private report mirror must remain explicitly configurable.');
$require_text("zo_get_public_report_mirror_roots()", 'Configured report paths must remain checked against public roots.');
$require_text("add_action('init', 'zo_remove_legacy_public_report_mirror', 1)", 'Legacy public report files must be removed independently of private mirror availability.');
$require_text('if (is_link($path))', 'Private report writes must reject a symlink destination.');
$require_text("zo_write_private_report_mirror_file(\$jsonl_path, \$jsonl)", 'The JSONL mirror must remain a bounded rewrite of recent reports.');
$require_text('function zo_insert_admitted_game_report(', 'The public report handler must retain serialized admission.');
$require_text("SELECT GET_LOCK(%s, 1)", 'Report admission must require a bounded database lock.');
$require_text("SELECT IS_USED_LOCK(%s) = CONNECTION_ID()", 'Report admission must check lock ownership.');
$require_text("SELECT RELEASE_LOCK(%s)", 'Report admission must release its database lock.');
$require_text("post_date_gmt > %s", 'Global and per-peer budgets must read fresh persisted report dates.');
$require_text("'_zo_report_peer_hash'", 'The per-peer admission budget must remain persisted privately.');
$require_text("'_zo_report_duplicate_hash'", 'Duplicate admission must remain persisted privately.');
$require_text('zo_game_report_storage_cap()', 'The public report handler must retain its total storage cap.');
$require_text("add_action('admin_post_zo_report_screenshot', 'zo_serve_report_screenshot')", 'The reviewer image action must require login.');
$reports = substr($source, strpos($source, 'function zo_private_screenshot_path('),
    strpos($source, 'function zo_add_game_report_meta_box(') - strpos($source, 'function zo_private_screenshot_path('));
if (strpos($source, 'admin_post_nopriv_zo_report_screenshot') !== false ||
    strpos($reports, 'wp_handle_upload(') !== false || strpos($reports, 'wp_insert_attachment(') !== false) {
    $failures[] = 'Report images must not be public WordPress uploads.';
}
$handler_start = strpos($source, 'function zo_handle_game_report_submission()');
$admission_start = strpos($source, '$post_id = zo_insert_admitted_game_report(', $handler_start);
$upload_start = strpos($source, 'zo_store_report_screenshot(', $handler_start);
$admission_error = strpos($source, 'if (is_wp_error($post_id))', $admission_start);
if ($handler_start === false || $admission_start === false || $upload_start === false ||
	$admission_error === false || $admission_error > $upload_start || $admission_start > $upload_start) {
	$failures[] = 'Durable report admission must succeed before any screenshot upload.';
}

if (strpos($source, 'FILE_APPEND') !== false) {
	$failures[] = 'The private JSONL mirror must not return to unbounded append behavior.';
}

$account_disable = strpos($source, 'SECURITY HARD-DISABLE (2026-08-12)');
$empty_account_shortcode = strpos($source, "\treturn '';", $account_disable);
$legacy_wordpress_account = strpos($source, 'wp_insert_user(', $account_disable);
$account_cleanup_stop = strpos($source, "wp_add_inline_script('zo-account-security-cleanup'", $account_disable);
$legacy_pin_storage = strpos($source, 'localStorage.setItem(storeKey', $account_disable);

if ($account_disable === false || $empty_account_shortcode === false ||
	$account_cleanup_stop === false ||
	$legacy_wordpress_account !== false || $legacy_pin_storage !== false) {
	$failures[] = 'The insecure game-account UI must remain absent and its legacy credential code must remain removed.';
}

if (strpos($source, 'wp_ajax_nopriv_zo_shared_account') !== false ||
	strpos($source, 'function zo_shared_account_ajax') !== false ||
	strpos($source, 'sessionStorage.setItem(currentPin') !== false ||
	strpos($source, 'data-zo-shared-account') !== false ||
	strpos($source, 'name="zo_account_pin"') !== false) {
	$failures[] = 'Anonymous shared-account handlers and browser PIN persistence must remain removed.';
}

if (strpos($source, 'sessionStorage.removeItem("zoSharedCurrentAccountV1")') === false ||
	strpos($source, 'sessionStorage.removeItem("zoSharedCurrentPinV1")') === false) {
	$failures[] = 'The security cleanup must remove shared-account session data left by the regressed release.';
}

$roster_disable = strpos($roster_source, 'SECURITY HARD-DISABLE (2026-08-12)');
$roster_early_return = strpos($roster_source, "'render_callback' => 'zo_game_roster_1000_security_disabled_render'", $roster_disable);

if ($roster_disable === false || $roster_early_return === false) {
	$failures[] = 'Roster 1000 must remain explicitly hard-disabled.';
}

if (strpos($roster_source, 'function zo_roster_1000_ajax_') !== false ||
	strpos($roster_source, 'wp_ajax_zo_roster_1000') !== false ||
	strpos($roster_source, 'ACCOUNT_STORE_KEY') !== false ||
	strpos($roster_source, 'localStorage.setItem') !== false) {
	$failures[] = 'Roster 1000 legacy account, progress, and plaintext-PIN code must remain removed.';
}

if (strpos($roster_source, '5549 tokens truncated') !== false) {
	$failures[] = 'Roster 1000 must not contain a generated truncation marker in executable source.';
}

if (strpos($roster_source, 'Ã¢â‚¬Â¦5549 tokens truncatedÃ¢â‚¬Â¦') !== false) {
	$failures[] = 'Roster 1000 must not contain the Unicode form of the generated truncation marker.';
}

if (strpos($roster_source, 'wp_ajax_nopriv_zo_roster_1000') !== false) {
	$failures[] = 'Roster 1000 must not restore anonymous account or progress AJAX handlers.';
}

if (strpos($roster_source, "sessionStorage.removeItem('zoSharedCurrentPinV1')") === false) {
	$failures[] = 'Roster 1000 must clear the session-stored PIN left by the regressed release.';
}

if (strpos($agent_rules, 'explicit approval from an adult') === false ||
	strpos($agent_rules, 'Never store a password or PIN') === false ||
	strpos($security_policy, 'Game-account creation and the Roster 1000 game are intentionally disabled') === false) {
	$failures[] = 'The adult-approval and credential-safety project guidance must remain documented.';
}

if (!empty($failures)) {
	fwrite(STDERR, "FAILED\n- " . implode("\n- ", $failures) . "\n");
	exit(1);
}

echo "PASS: Zeka report and game-account security invariants\n";
