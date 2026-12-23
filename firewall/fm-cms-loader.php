<?php
// FM CMS Firewall stable loader for the .user.ini auto_prepend_file setting.
// This copy is an include_path fallback for the project-root fm-cms-loader.php.
// It contains no host-specific paths and loads the runtime guard only when the
// guard and firewall engine exist.
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string) $_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

$fmcms_project = '';
if (is_file(__DIR__ . '/firewall/firewall.php')) {
    $fmcms_project = __DIR__;
} elseif (is_file(__DIR__ . '/firewall.php')) {
    $fmcms_project = dirname(__DIR__);
}
if ($fmcms_project === '' || !is_file($fmcms_project . '/firewall/firewall.php')) {
    return;
}

$fmcms_project = str_replace('\\', '/', $fmcms_project);
$fmcms_roots = [];
if (!empty($_SERVER['DOCUMENT_ROOT'])) {
    $fmcms_roots[] = rtrim(str_replace('\\', '/', (string) $_SERVER['DOCUMENT_ROOT']), '/');
}
$fmcms_roots[] = $fmcms_project;
$fmcms_roots[] = dirname($fmcms_project);

foreach (array_unique($fmcms_roots) as $fmcms_root) {
    $fmcms_guard = $fmcms_root . '/.fm-cms-firewall-loader.php';
    if (is_file($fmcms_guard)) {
        require $fmcms_guard;
        return;
    }
}
return;
