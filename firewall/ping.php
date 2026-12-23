<?php
// FM CMS Firewall status probe. It exposes no secrets or configuration.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$loaded = defined('NFW_STATUS') || in_array('X-FM-CMS-Firewall: active', headers_list(), true);
echo json_encode([
    'firewall_loaded' => $loaded,
    'status' => defined('NFW_STATUS') ? NFW_STATUS : null,
]);
