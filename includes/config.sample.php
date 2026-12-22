<?php
/**
 * Family Market CMS - Sample Config
 * This file is copied to config.php by the installer.
 * Do not edit this sample; edit config.php after installation.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

// Database (SQLite)
define('DB_PATH', __DIR__ . '/../data/cms.sqlite');

// Site
define('SITE_URL', 'http://localhost'); // change after install
define('SITE_NAME', 'Family Market CMS');

// Security
define('ADMIN_SESSION_NAME', 'fmcms_admin');
define('CSRF_TOKEN_NAME', 'fmcms_csrf');

// Paths
define('UPLOADS_DIR', __DIR__ . '/../uploads');
define('UPLOADS_URL', '/uploads'); // relative to site root

// Version
define('CMS_VERSION', '1.0.0');
