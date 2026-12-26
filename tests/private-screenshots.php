<?php
// CLI-only private image lifecycle. Use only a generated fixture, never a real report.
if (PHP_SAPI !== 'cli') { exit; }
$source = file_get_contents(dirname(__DIR__) . '/zeka-oyunlari.php');
$start = strpos($source, 'function zo_private_screenshot_path(');
$end = strpos($source, 'function zo_game_report_global_rate_limit(', $start);
$code = substr($source, $start, $end - $start);
if (strpos($code, 'is_uploaded_file(') === false) { throw new RuntimeException('Upload provenance missing'); }
eval(str_replace('is_uploaded_file(', 'fixture_uploaded_file(', $code));
function add_action(...$args) {}
function get_current_blog_id() { return 1; }
function zo_prepare_codex_report_mirror_dir() { return $GLOBALS['dir']; }
function zo_get_codex_report_mirror_dir() { return $GLOBALS['dir']; }
function zo_get_public_report_mirror_roots() { return array($GLOBALS['base'].'/public'); }
function zo_report_mirror_path_is_within($path, $root) { return $path === $root; }
function is_wp_error($dir) { return false; }
function zo_game_report_screenshot_is_allowed($file) { return true; }
function fixture_uploaded_file($file) { return $GLOBALS['upload_ok']; }
function update_post_meta($id, $key, $value) {
	if (!$GLOBALS['can_save']) { return false; }
	$GLOBALS['meta'][$id][$key] = $value;
	return true;
}
function get_post_meta($id, $key, $single) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function get_post_type($id) { return $id === 8 ? 'page' : 'zo_game_report'; }
function current_user_can($cap, $id = 0) { return !empty($GLOBALS['caps'][$cap]); }
function wp_delete_file($path) { unlink($path); }
function check($result, $why) {
	if (!$result) { throw new RuntimeException($why); }
	$GLOBALS['checks']++;
}
$checks = 0;
$base = sys_get_temp_dir() . '/zo-private-' . bin2hex(random_bytes(8));
mkdir($base, 0700); mkdir($base.'/public', 0700);
$dir = $base;
$path = $base.'/screenshots/report-1-7.bin';
$tmp = $base.'/synthetic';
$file = array('tmp_name' => $tmp, 'size' => file_put_contents($tmp, 'test'));
try {
	$upload_ok = false; $can_save = true;
	check(!zo_store_report_screenshot(7,$file), 'Untrusted input accepted');
	$upload_ok = true; $dir = $base.'/public';
	check(!zo_store_report_screenshot(7,$file), 'Public directory accepted');
	$dir = $base; $can_save = false;
	check(!zo_store_report_screenshot(7,$file) && !file_exists($path), 'Failed save left a copy');
	$can_save = true;
	check(zo_store_report_screenshot(7,$file), 'Storage failed');
	check(file_get_contents($path) === 'test', 'Incorrect bytes');
	check(DIRECTORY_SEPARATOR !== '/' || (fileperms($path) & 0777) === 0600, 'File mode');
	check(!zo_store_report_screenshot(7,$file), 'Would overwrite an existing image');
	$caps = array();
	check(!zo_can_read_report_screenshot(7), 'Anonymous access');
	$caps['edit_post'] = true;
	check(!zo_can_read_report_screenshot(7), 'Missing private privilege');
	$caps['read_private_posts'] = true;
	check(zo_can_read_report_screenshot(7), 'Reviewer rejected');
	$meta[8] = $meta[7];
	check(!zo_can_read_report_screenshot(8), 'Wrong post type');
	check(!zo_can_read_report_screenshot(9), 'Unrelated report');
	$caps['edit_post'] = false;
	check(!zo_can_read_report_screenshot(7), 'Missing report capability');
	zo_remove_deleted_report_screenshot(7, (object) array('post_type'=>'page'));
	check(file_exists($path), 'Unrelated deletion');
	zo_remove_deleted_report_screenshot(7, (object) array('post_type'=>'zo_game_report'));
	check(!file_exists($path), 'Image left after permanent report deletion');
	echo "PASS: $checks private report screenshot checks\n";
} finally {
	if (file_exists($path)) { unlink($path); }
	unlink($tmp);
	if (is_dir($base.'/screenshots')) { rmdir($base.'/screenshots'); }
	rmdir($base.'/public'); rmdir($base);
}
