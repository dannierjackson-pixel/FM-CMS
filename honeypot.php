<?php
/**
 * Family Market CMS - Path honeypot trap entry point
 * Common probe paths are routed here by the root .htaccess file.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/path-honeypot.php';

PathHoneypot::handle();

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo "Not Found\n";
