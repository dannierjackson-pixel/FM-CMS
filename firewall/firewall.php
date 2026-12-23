<?php
/*
 +=====================================================================+
 |    _   _ _        _       _____ _                        _ _        |
 |   | \ | (_)_ __  (_) __ _|  ___(_)_ __ _____      ____ _| | |       |
 |   |  \| | | '_ \ | |/ _` | |_  | | '__/ _ \ \ /\ / / _` | | |       |
 |   | |\  | | | | || | (_| |  _| | | | |  __/\ V  V / (_| | | |       |
 |   |_| \_|_|_| |_|/ |\__,_|_|   |_|_|  \___| \_/\_/ \__,_|_|_|       |
 |                |__/                                                 |
 |  (c) NinTechNet Limited ~ https://nintechnet.com/                   |
 +=====================================================================+
*/

if ( strpos($_SERVER['SCRIPT_NAME'], '/nfwlog/') !== FALSE
	|| $_SERVER['SCRIPT_FILENAME'] == __FILE__ ) {
		die('Forbidden');
}
if ( defined('NFW_STATUS') ) {
	return;
}

$nfw_ = [];
/**
 * Used for benchmarks purpose.
 */
$nfw_['fw_starttime'] = nfw_fc_metrics('start');

/**
 * Optional NinjaFirewall configuration file
 * see https://blog.nintechnet.com/ninjafirewall-pro-edition-the-htninja-configuration-file/
 */
if ( @is_file( $nfw_['file'] = dirname( $_SERVER['DOCUMENT_ROOT'] ) .'/.htninja') ||
	@is_file( $nfw_['file'] = $_SERVER['DOCUMENT_ROOT'] .'/.htninja') ) {
	$nfw_['res'] = @include_once $nfw_['file'];
	/**
	 * Allow and stop filtering.
	 */
	if ( $nfw_['res'] == 'ALLOW') {
		define('NFW_STATUS', 22 );
		unset( $nfw_ );
		return;
	}
	/**
	 * Reject immediately.
	 */
	if ( $nfw_['res'] == 'BLOCK') {
		header('HTTP/1.1 403 Forbidden');
		header('Status: 403 Forbidden');
		header('Pragma: no-cache');
		header('Cache-Control: no-cache, no-store, must-revalidate');
		header('Expires: 0');
		die('403 Forbidden');
	}
}

// Check if we are connecting over HTTPS
nfw_is_https();

if (! @include_once __DIR__ . '/conf/options.php' ) {
	define( 'NFW_STATUS', 1 );
	unset($nfw_);
	return;
}

$nfw_['nfw_options'] = @unserialize($nfw_options);
if (! isset( $nfw_['nfw_options']['enabled']) ) {
	define( 'NFW_STATUS', 2 );
	unset($nfw_);
	return;
}

if (! empty($nfw_['nfw_options']['clogs_pubkey']) && isset($_POST['clogs_req']) ) {
	include_once __DIR__ .'/lib/fw_centlog.php';
	fw_centlog(__DIR__ . '/nfwlog');
	exit;
}

if ( empty($nfw_['nfw_options']['enabled']) ) {
	define( 'NFW_STATUS', 22 );
	unset($nfw_);
	return;
}

if (! empty($nfw_['nfw_options']['response_headers']) && function_exists('header_register_callback')) {
	define('NFW_RESHEADERS', $nfw_['nfw_options']['response_headers']);
	if (! empty( $nfw_['nfw_options']['response_headers'][6] ) && ! empty( $nfw_['nfw_options']['csp_frontend_data'] ) ) {
		define( 'CSP_FRONTEND_DATA', $nfw_['nfw_options']['csp_frontend_data']);
	}
	header_register_callback('nfw_response_headers');
}

nfw_fm_prepare_remote_ip();
nfw_check_ip();

// Modified for FM CMS: advertise an active firewall and protect the administrator.
$GLOBALS['fm_fw_options'] = $nfw_['nfw_options'];
if (! headers_sent() ) {
	header('X-FM-CMS-Firewall: active');
}
if ( nfw_fm_admin_login_path() || nfw_fm_admin_whitelisted() || nfw_fm_admin_session_bypass() ) {
	define( 'NFW_STATUS', 22 );
	unset( $nfw_ );
	return;
}

// Superglobals override
if (! empty($nfw_['nfw_options']['php_superglobals']) ) {
	$sgs = array(
		'_GET', '_POST', '_SESSION', '_COOKIE',
		'_SERVER', '_FILES', '_ENV',  '_REQUEST', 'GLOBALS'
	);
	foreach( $sgs as $sg ) {
		if ( isset( $_GET[$sg] ) ) {
			nfw_log('Superglobals override attempt', "\$_GET[$sg]: ". serialize( $_GET[$sg] ), 6, 0);
			unset( $_GET[$sg] );
		}
		if ( isset( $_POST[$sg] ) ) {
			nfw_log('Superglobals override attempt', "\$_POST[$sg]: ". serialize( $_POST[$sg] ), 6, 0);
			unset( $_POST[$sg] );
		}
		if ( isset( $_COOKIE[$sg] ) ) {
			nfw_log('Superglobals override attempt', "\$_COOKIE[$sg]: ". serialize( $_COOKIE[$sg] ), 6, 0);
			unset( $_COOKIE[$sg] );
		}
	}
}

if (! empty($nfw_['nfw_options']['php_errors']) ) {
	@error_reporting(0);
	@ini_set('display_errors', 0);
}

// Scan HTTP traffic only... ?
if ( @$nfw_['nfw_options']['scan_protocol'] == 1 && NFW_IS_HTTPS == true ) {
	define( 'NFW_STATUS', 22 );
	unset($nfw_);
	return;
}
// ...or HTTPS only ?
if ( @$nfw_['nfw_options']['scan_protocol'] == 2 && NFW_IS_HTTPS == false ) {
	define( 'NFW_STATUS', 22 );
	unset($nfw_);
	return;
}

if ( $_SERVER['SCRIPT_FILENAME'] == __DIR__ .'/index.php' || $_SERVER['SCRIPT_FILENAME'] == __DIR__ .'/login.php' || $_SERVER['SCRIPT_FILENAME'] == __DIR__ .'/install.php' ) {
	if (! @include_once __DIR__ . '/conf/rules.php' ) {
		define( 'NFW_STATUS', 3 );
	} else {
		$nfw_['nfw_rules'] = @unserialize($nfw_rules);
		if (! isset( $nfw_['nfw_rules']['1']) ) {
			define( 'NFW_STATUS', 4 );
		} else {
			define( 'NFW_STATUS', 22 );
		}
	}
	unset($nfw_);
	return;
}

// Modified for FM CMS: status probe, live log, access control, file guard and web filter.
if ( realpath( (string) ($_SERVER['SCRIPT_FILENAME'] ?? '') ) === realpath( __DIR__ . '/ping.php' ) ) {
	define( 'NFW_STATUS', 22 );
	unset( $nfw_ );
	return;
}
nfw_fm_live_log_write();
$fm_fw_ac = nfw_fm_access_control();
if ( $fm_fw_ac === 'allow' ) {
	define( 'NFW_STATUS', 22 );
	unset( $nfw_ );
	return;
}
nfw_fm_fileguard_check();
nfw_fm_webfilter_start();

if (! empty($nfw_['nfw_options']['ban_ip']) ) {
	$nfw_['ipbk'] = __DIR__ .'/nfwlog/cache/ipbk.'. $_SERVER['SERVER_NAME'] .'_-_'. NFW_REMOTE_ADDR .'.php';
	if ( is_file( $nfw_['ipbk'] ) ) {
		$nfw_['mtime'] = filemtime($nfw_['ipbk']);
		if ( time() - $nfw_['mtime'] > $nfw_['nfw_options']['ban_time'] * 60 ) {
			@unlink($nfw_['ipbk']);
		} else {
			nfw_block(0);
		}
	}
}

if (! empty($nfw_['nfw_options']['request_method']) ) {
	if ( strpos('GETPOSTHEAD', $_SERVER['REQUEST_METHOD']) === false ) {
		nfw_log('REQUEST_METHOD is not allowed by policy', $_SERVER['REQUEST_METHOD'], 2, 0);
		nfw_block(2);
	}
}

if (! empty($nfw_['nfw_options']['no_host_ip']) && @filter_var(parse_url('http://'.$_SERVER['HTTP_HOST'], PHP_URL_HOST), FILTER_VALIDATE_IP) ) {
	nfw_log('HTTP_HOST is an IP', $_SERVER['HTTP_HOST'], 2, 0);
   nfw_block(2);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
	if (! empty($nfw_['nfw_options']['referer_post']) && empty($_SERVER['HTTP_REFERER']) ) {
		nfw_log('POST method without HTTP_REFERER header', 'N/A', 1, 0);
		nfw_block(1);
	}
	$ua = ! empty($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'N/A';
	if (! empty($nfw_['nfw_options']['ua_mozilla']) && stripos($ua, 'Mozilla') === FALSE ) {
		nfw_log('POST method from user-agent without Mozilla-compatible signature', $ua, 1, 0);
		nfw_block(1);
	}
	if (! empty($nfw_['nfw_options']['ua_accept']) && empty($_SERVER['HTTP_ACCEPT']) ) {
		nfw_log('POST method without HTTP_ACCEPT header', 'N/A', 1, 0);
		nfw_block(1);
	}
	if (! empty($nfw_['nfw_options']['ua_accept_lang']) && empty($_SERVER['HTTP_ACCEPT_LANGUAGE']) ) {
		nfw_log('POST method without HTTP_ACCEPT_LANGUAGE header', 'N/A', 1, 0);
		nfw_block(1);
	}
}

nfw_check_upload();

if (! include_once __DIR__ . '/conf/rules.php' ) {
	define( 'NFW_STATUS', 3 );
	unset($nfw_);
	return;
}
$nfw_['nfw_rules'] = @unserialize($nfw_rules);
if (! isset( $nfw_['nfw_rules']['1']) ) {
	define( 'NFW_STATUS', 4 );
	unset($nfw_);
	return;
}

nfw_check_request( $nfw_['nfw_rules'], $nfw_['nfw_options'] );

if (! empty($nfw_['nfw_options']['get_sanitise']) && ! empty($_GET) ){
	$_GET = nfw_sanitise( $_GET, 'GET');
}
if (! empty($nfw_['nfw_options']['post_sanitise']) && ! empty($_POST) ){
	$_POST = nfw_sanitise( $_POST, 'POST');
}
if (! empty($nfw_['nfw_options']['request_sanitise']) && ! empty($_REQUEST) ){
	$_REQUEST = nfw_sanitise( $_REQUEST, 'REQUEST');
}
if (! empty($nfw_['nfw_options']['cookies_sanitise']) && ! empty($_COOKIE) ) {
	$_COOKIE = nfw_sanitise( $_COOKIE, 'COOKIE');
}
if (! empty($nfw_['nfw_options']['ua_sanitise']) && ! empty($_SERVER['HTTP_USER_AGENT']) ) {
	$_SERVER['HTTP_USER_AGENT'] = nfw_sanitise( $_SERVER['HTTP_USER_AGENT'], 'HTTP_USER_AGENT');
}
if (! empty($nfw_['nfw_options']['referer_sanitise']) && ! empty($_SERVER['HTTP_REFERER']) ) {
	$_SERVER['HTTP_REFERER'] = nfw_sanitise( $_SERVER['HTTP_REFERER'], 'HTTP_REFERER');
}
if (! empty($nfw_['nfw_options']['php_path_i']) && ! empty($_SERVER['PATH_INFO']) ) {
	$_SERVER['PATH_INFO'] = nfw_sanitise( $_SERVER['PATH_INFO'], 'PATH_INFO');
}
if (! empty($nfw_['nfw_options']['php_path_t']) && ! empty($_SERVER['PATH_TRANSLATED']) ) {
	$_SERVER['PATH_TRANSLATED'] = nfw_sanitise( $_SERVER['PATH_TRANSLATED'], 'PATH_TRANSLATED');
}
if (! empty($nfw_['nfw_options']['php_self']) && ! empty($_SERVER['PHP_SELF']) ) {
	$_SERVER['PHP_SELF'] = nfw_sanitise( $_SERVER['PHP_SELF'], 'PHP_SELF');
}

if (! empty($nfw_dblink) ) { @$nfw_dblink->close(); }
// Keep $nfw_ for deferred Web Filter logging at shutdown.
define( 'NFW_STATUS', 22 );

return;

// ---------------------------------------------------------------------

function nfw_check_ip() {

	if ( defined('NFW_REMOTE_ADDR') ) { return; }

	global $nfw_;

	if (strpos($_SERVER['REMOTE_ADDR'], ',') !== false) {
		// Ensure we have a proper and single IP (a user may use the .htninja file
		// to redirect HTTP_X_FORWARDED_FOR, which may contain more than one IP,
		// to REMOTE_ADDR):
		$nfw_['match'] = array_map('trim', @explode(',', $_SERVER['REMOTE_ADDR']));
		foreach($nfw_['match'] as $nfw_['m']) {
			if ( filter_var($nfw_['m'], FILTER_VALIDATE_IP) )  {
				define( 'NFW_REMOTE_ADDR', $nfw_['m']);
				break;
			}
		}
	}
	if (! defined('NFW_REMOTE_ADDR') ) {
		define('NFW_REMOTE_ADDR', htmlspecialchars($_SERVER['REMOTE_ADDR']) );
	}

	if ( filter_var( NFW_REMOTE_ADDR, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
		define( 'NFW_REMOTE_ADDR_IPV6', true );
	} else {
		define( 'NFW_REMOTE_ADDR_IPV6', false );
	}

	if (filter_var( NFW_REMOTE_ADDR, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
		define( 'NFW_REMOTE_ADDR_PRIVATE', false );
	} else {
		define( 'NFW_REMOTE_ADDR_PRIVATE', true );
	}
}

// ---------------------------------------------------------------------
// Check for HTTPS.

function nfw_is_https() {

	// Can be defined in the .htninja:
	if ( defined('NFW_IS_HTTPS') ) { return; }

	if ( ( isset( $_SERVER['SERVER_PORT'] ) && $_SERVER['SERVER_PORT'] == 443 ) ||
		( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https') ||
		( isset( $_SERVER['HTTPS'] ) && $_SERVER['HTTPS'] !== 'off' ) ) {
		define('NFW_IS_HTTPS', true);
	} else {
		define('NFW_IS_HTTPS', false);
	}
}

// ---------------------------------------------------------------------

function nfw_log($loginfo, $logdata, $loglevel, $ruleid) {

	global $nfw_;

	$nfw_['num_incident'] = mt_rand(1000000, 9000000);

	if ( $loglevel == 6) {
		$http_ret_code = '200';
	} else {
		if (! empty($nfw_['nfw_options']['debug']) ) {
			$loglevel = 7;
			$http_ret_code = '200';
		} else {
			$http_ret_code = $nfw_['nfw_options']['ret_code'];
		}
	}

	if (empty($nfw_['nfw_options']['logging']) ) {
		return;
	}

   if (strlen($logdata) > 200) { $logdata = mb_substr($logdata, 0, 200, 'utf-8') . '...'; }
	$res = '';
	$string = str_split($logdata);
	foreach ( $string as $char ) {
		if ( ord($char) < 32 || ord($char) > 126 ) {
			$res .= '%' . bin2hex($char);
		} else {
			$res .= $char;
		}
	}

	if (empty($nfw_['nfw_options']['tzset']) ) {
		date_default_timezone_set($nfw_['nfw_options']['timezone']);
	}

	$cur_month = date('Y-m');
	$log_file = __DIR__ . '/nfwlog/firewall_' . $cur_month;
	$log_file_ext = $log_file . '.php';

	if (! empty($nfw_['nfw_options']['log_rotate'] ) ) {
		if ( is_file( $log_file_ext ) ) {
			$log_stat = filesize($log_file_ext);
			if ( $log_stat > $nfw_['nfw_options']['log_maxsize']) {
				$log_ext = 1;
				while ( is_file( $log_file . '.' . sprintf('%02d', $log_ext ) . '.php') ) {
					++$log_ext;
				}
				rename($log_file_ext, $log_file . '.' . sprintf('%02d', $log_ext) . '.php');
			}
		}
	}

	if (! is_file( $log_file_ext ) ) {
		$tmp = '<?php exit; ?>' . "\n";
	} else {
		$tmp = '';
	}

	// Which encoding to use?
	if ( defined('NFW_LOG_ENCODING') ) {
		if ( NFW_LOG_ENCODING == 'b64' ) {
			$encoding = '[b64:' . base64_encode( $res ) . ']';
		} elseif ( NFW_LOG_ENCODING == 'none' ) {
			$encoding = '[' . $res . ']';
		} else {
			$unp = unpack('H*', $res);
			$encoding = '[hex:' . array_shift( $unp )  . ']';
		}
	} else {
		$unp = unpack('H*', $res);
		$encoding = '[hex:' . array_shift( $unp )  . ']';
	}

	$elapse = nfw_fc_metrics('stop', $nfw_['fw_starttime']);
   @file_put_contents( $log_file_ext,
      $tmp . '[' . time() . '] ' . '[' . $elapse . '] ' .
      '[' . $_SERVER['SERVER_NAME'] . '] ' . '[#' . $nfw_['num_incident'] . '] ' .
      '[' . $ruleid . '] ' .
      '[' . $loglevel . '] ' . '[' . nfw_anonymize_ip() . '] ' .
      '[' . $http_ret_code . '] ' . '[' . $_SERVER['REQUEST_METHOD'] . '] ' .
      '[' . $_SERVER['SCRIPT_NAME'] . '] ' . '[' . $loginfo . '] ' .
      $encoding . "\n", FILE_APPEND | LOCK_EX);

	// Syslog?
	if (! empty( $nfw_['nfw_options']['syslog'] ) ) {
		$levels = array( '', 'MEDIUM', 'HIGH', 'CRITICAL', 'ERROR', 'UPLOAD', 'INFO', 'DEBUG_ON' );
		@openlog( 'ninjafirewall', LOG_NDELAY|LOG_PID, LOG_USER );
		@syslog( LOG_NOTICE, "{$levels[$loglevel]}: #{$nfw_['num_incident']}: {$loginfo} from ". nfw_anonymize_ip() . " on {$_SERVER['SERVER_NAME']}" );
		@closelog();
	}
}

// ---------------------------------------------------------------------

function nfw_fc_metrics( $action = 'start', $starttime = 0 ) {

	if ( function_exists('hrtime') ) {
		$metrics = 'hrtime';
	} else {
		$metrics = 'microtime';
	}

	// Start chrono
	if ( $action == 'start') {
		return $metrics( true );
	}

	// Stop chrono and return elapsed time
	if ( $metrics == 'hrtime') {
		return number_format( ( $metrics( true ) - $starttime ) / 1000000000, 5 );
	} else {
		return number_format( $metrics( true ) - $starttime, 5 );
	}
}

// ---------------------------------------------------------------------
function nfw_anonymize_ip() {

	global $nfw_;

	if (! empty( $nfw_['nfw_options']['anon_ip'] ) && NFW_REMOTE_ADDR_PRIVATE === false ) {
		return substr( NFW_REMOTE_ADDR, 0, -3 ) .'xxx';
	}
	return NFW_REMOTE_ADDR;
}

// ---------------------------------------------------------------------

function nfw_block( $lev ) {

	if ( defined('NFW_STATUS') ) { return; }

	global $nfw_;

	if (! empty($nfw_['nfw_options']['debug']) ) {
		return;
	}

	$http_codes = array(
      400 => '400 Bad Request', 403 => '403 Forbidden',
      404 => '404 Not Found', 406 => '406 Not Acceptable',
      418 => "418 I'm a teapot",  500 => '500 Internal Server Error',
      503 => '503 Service Unavailable'
   );

	if (empty($nfw_['num_incident']) ) { $nfw_['num_incident'] = '000000'; }
	$tmp = str_replace( '%%NUM_INCIDENT%%', $nfw_['num_incident'],  base64_decode($nfw_['nfw_options']['blocked_msg']) );
	$tmp = str_replace( '%%REM_ADDRESS%%', NFW_REMOTE_ADDR, $tmp );
	if (! headers_sent() ) {
		header('HTTP/1.0 ' . $http_codes[$nfw_['nfw_options']['ret_code']] );
		header('Status: ' .  $http_codes[$nfw_['nfw_options']['ret_code']] );
		header('Pragma: no-cache');
		header('Cache-Control: no-cache, no-store, must-revalidate');
		header('Expires: 0');
	}

	echo '<!DOCTYPE HTML PUBLIC "-//IETF//DTD HTML 2.0//EN">' . "\n" .
		'<html><head><title>' . $http_codes[$nfw_['nfw_options']['ret_code']] .
		'</title><style>body{font-family:sans-serif;font-size:13px;color:#000;}</style><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body bgcolor="white">' . $tmp . '</body></html>';

	if ($lev > 0 && $lev < 4 && $nfw_['nfw_options']['ban_ip']) {
		if ( $nfw_['nfw_options']['ban_ip'] == 3 || ($nfw_['nfw_options']['ban_ip'] == 2 && $lev > 1) || ($nfw_['nfw_options']['ban_ip'] == 1 && $lev == 3) ) {
			touch( __DIR__ .'/nfwlog/cache/ipbk.'. $_SERVER['SERVER_NAME'] .'_-_'. NFW_REMOTE_ADDR .'.php');
			nfw_log('Banning IP for ' . $nfw_['nfw_options']['ban_time'] . ' minute(s)', 'User IP: '. NFW_REMOTE_ADDR, 6, 0);
		}
	}
	exit;
}

// ---------------------------------------------------------------------

function nfw_check_upload() {

	if ( defined('NFW_STATUS') ) { return; }

	global $nfw_;

	$f_uploaded = array();
	$f_uploaded = nfw_fetch_uploads();
	$tmp = '';
	if ( empty($nfw_['nfw_options']['uploads']) ) {
		$tmp = '';
		foreach ($f_uploaded as $key => $value) {
			if (! $f_uploaded[$key]['name']) { continue; }
			if ( empty( $f_uploaded[$key]['size'] ) ) { $f_uploaded[$key]['size'] = 0; }
			$tmp .= $f_uploaded[$key]['name'] . ' (' . number_format($f_uploaded[$key]['size']) . ' bytes) ';
      }
      if ( $tmp ) {
			nfw_log('Blocked file upload attempt', rtrim($tmp, ' '), 3, 0);
			nfw_block(3);
		}
	} else {
		foreach ($f_uploaded as $key => $value) {
			if (! $f_uploaded[$key]['name']) { continue; }
			if ( empty( $f_uploaded[$key]['size'] ) ) { $f_uploaded[$key]['size'] = 0; }
			if ( $f_uploaded[$key]['size'] > $nfw_['nfw_options']['upload_maxsize'] ) {
				nfw_log('Attempt to upload a file > ' . ($nfw_['nfw_options']['upload_maxsize'] / 1024) .
					' KB' , $f_uploaded[$key]['name'] . ' (' . number_format($f_uploaded[$key]['size']) . ' bytes)', 1, 0);
				nfw_block(1);
			}
			$data = '';

			if ( $nfw_['nfw_options']['uploads'] == 2 ) {
				// ZIP archive
				if ( preg_match( '`\.zip$`', $f_uploaded[$key]['name'] ) && ! empty( $nfw_['nfw_options']['scan_zip'] ) ) {
					$zip_file = $f_uploaded[$key]['tmp_name'];
					$zip = new ZipArchive();
					$zip_files_list = array();
					if ( $zip->open( $zip_file ) === true ) {
						for ( $i = 0; $i < $zip->numFiles; ++$i ) {
							$stat = $zip->statIndex( $i );
							// Ignore folders:
							if ( substr( $stat['name'], -1 ) == '/' ) {
								continue;
							}
							$zip_files_list[ $stat['name'] ] = $stat['size'];
						}
						$zip->close();
					}
					if (! empty( $zip_files_list ) ) {
						foreach( $zip_files_list as $file => $size ) {
							nfw_checkfile_content( $file, $size, "zip://{$zip_file}#{$file}", "zip://{$f_uploaded[$key]['name']}#" );
						}
					}
				// Non-ZIP file
				} else {
					nfw_checkfile_content( $f_uploaded[$key]['name'], $f_uploaded[$key]['size'], $f_uploaded[$key]['tmp_name'] );
				}
			}

			if ( $f_uploaded[$key]['size'] > 67 && $f_uploaded[$key]['size'] < 129 ) {
				if ( empty($data) ) {
					$data = file_get_contents( $f_uploaded[$key]['tmp_name'] );
				}
				if ( preg_match('`^X5O!P%@AP' . '\[4\\\PZX54\(P\^\)7CC\)7}\$EIC' .
				                'AR-STANDARD-ANTIVI' . 'RUS-TEST-FILE!\$H' . '\+H\*' .
				                '[\x09\x10\x13\x20\x1A]*`', $data) ) {
					nfw_log('EICAR Standard Anti-Virus Test File blocked', $f_uploaded[$key]['name'] . ' (' . number_format($f_uploaded[$key]['size']) . ' bytes)', 3, 0);
					nfw_block(3);
				}
			}


			if (! empty($nfw_['nfw_options']['sanitise_fn']) ) {
				if ( empty( $nfw_['nfw_options']['substitute'] ) ) {
					$nfw_['nfw_options']['substitute'] = 'X';
				}
				$tmp = '';
				$f_uploaded_name = $f_uploaded[$key]['name'];
				$f_uploaded[$key]['name'] = preg_replace('/[^\w\.\-]/i', $nfw_['nfw_options']['substitute'], $f_uploaded[$key]['name'], -1, $count);

				// Sanitize double (or more) extensions (e.g., foo.php.gif => foo.php_.gif)
				$ret = array();
				$ret = nfw_sanitize_extensions( $f_uploaded[$key]['name'] );
				if (! empty( $ret['count'] ) ) {
					$count += $ret['count'];
					$f_uploaded[$key]['name'] = $ret['name'];
				}

				if ($count) {
					$tmp = ' (sanitising '. $count . ' char. from filename)';
					$_FILES = nfw_sanitize_filename( $_FILES, $f_uploaded_name, $f_uploaded[$key]['name'] );
				}

			}

			if (! isset( $f_uploaded[$key]['size'] ) ) {
				$size = 'n/a';
			} else {
				$size = number_format( $f_uploaded[$key]['size'] );
			}
			nfw_log('File upload detected, no action taken' . $tmp , "{$f_uploaded[$key]['name']} ($size bytes)", 5, 0);
		}
	}
}

// ---------------------------------------------------------------------
// Scan files, including ZIP archives, for dangerous files

function nfw_checkfile_content( $fname, $fsize, $ftmp_name, $zip = '' ) {

	// System files
	if (preg_match('/\.ht(?:access|passwd)|(?:php\d?|\.user)\.ini|\.ph(?:p([34x7]|5\d?)?|t(ml)?)(?:\.|$)/', $fname) ) {
		nfw_log('Attempt to upload a script or system file', $zip.$fname .' ('. number_format($fsize) .' bytes)', 3, 0);
		nfw_block(3);
	}

	$data = file_get_contents( $ftmp_name, true, null, 0, 4000000 );

	// ELF
	if (preg_match('`^\x7F\x45\x4C\x46`', $data) ) {
		nfw_log('Attempt to upload an executable file (ELF)', $zip.$fname .' ('. number_format($fsize) .' bytes)', 3, 0);
		nfw_block(3);
	}
	// MZ header
	if (preg_match('`^\x4D\x5A`', $data) ) {
		nfw_log('Attempt to upload an executable file (Microsoft MZ header)', $zip.$fname .' ('. number_format($fsize) .' bytes)', 3, 0);
		nfw_block(3);
	}
	// Script
	if (preg_match('`(<\?(?i:php\s|=\s[\s\x21-\x7e]{10})|#!/(?:usr|bin)/.+?\s|\s#include\s+<[\w/.]+?>|\W\$\{\s*([\'"])\w+\2|\b(?i:__HALT_COMPILER)\s*\(\s*\).+?\?>|<script.*?>.+?<\\\?/script\s*>)`', $data, $match) ) {
		nfw_log('Attempt to upload a script', $zip.$fname .' ('. number_format($fsize) .' bytes), pattern: '. $match[1], 3, 0);
		nfw_block(3);
	}
	// Suspicious SVG file
	if ( preg_match( '`(?i)<svg.*>.*?(<[a-z].+?\bon[a-z]{3,29}\b\s*=.{5}|<script.*?>.+?</script\s*>|data:image/.+?;base64|javascript:|ev:event=).*?</svg\s*>`s', $data, $match ) ) {
		nfw_log('Attempt to upload an SVG file containing Javascript/XML events', $zip.$fname .' ('. number_format($fsize) .' bytes), pattern: '. $match[1], 3, 0);
		nfw_block(3);
	}
}

// ---------------------------------------------------------------------

function nfw_fetch_uploads() {

	global $file_buffer, $upload_array, $prop_key;
	$upload_array = array();

	foreach( $_FILES as $f_key => $f_value ) {

		foreach( $f_value as $prop_key => $prop_value ) {

			// Fetch all but 'error':
			if (! in_array( $prop_key, array( 'name', 'type', 'tmp_name', 'size' ) ) ) { continue; }

			$file_buffer = $f_key;

			if ( is_array( $_FILES[$f_key][$prop_key] ) ) {
				nfw_recursive_upload( $_FILES[$f_key][$prop_key] );
			} else {
				if (! empty( $_FILES[$f_key][$prop_key] ) ) {
					$upload_array[$f_key][$prop_key] = $_FILES[$f_key][$prop_key];
				}
			}
		}
	}
	return $upload_array;
}

// ---------------------------------------------------------------------

function nfw_recursive_upload( $data ) {

	global $file_buffer, $upload_array, $prop_key;

	foreach( $data as $data_key => $data_value ) {
		if ( is_array( $data_value ) ) {
			$file_buffer .= "_{$data_key}";
			nfw_recursive_upload( $data_value );
		} else {
			if ( empty( $data_value ) ) { continue; }
			$upload_array["{$file_buffer}_{$data_key}"][$prop_key] = $data_value;
		}
	}
}

// ---------------------------------------------------------------------

function nfw_sanitize_filename( $array, $key, $value ) {

	array_walk_recursive(
		$array, function( &$v, $k ) use ( $key, $value ) {
			if (! empty( $v ) && $v == $key ) { $v = $value; }
		}
	);
	return $array;
}

function nfw_sanitize_extensions( $filename ) {

	$ret = array();
	$ret['count'] = 0;
	$parts = explode( '.', $filename );
	$ret['name'] = array_shift( $parts );
	$extension = array_pop( $parts );
	foreach ( $parts as $part ) {
		if (! empty( $part ) ) {
			$ret['name'] .= ".{$part}_";
			++$ret['count'];
		}
	}
	if ( $extension ) {
		$ret['name'] .= ".{$extension}";
	}
	return $ret;
}

// ---------------------------------------------------------------------

function nfw_check_request( $nfw_rules, $nfw_options ) {

	if ( defined('NFW_STATUS') ) { return; }

	global $nfw_, $HTTP_RAW_POST_DATA;

	foreach ( $nfw_rules as $id => $rules ) {

		if ( empty( $rules['ena']) ) {
			continue;
		}

		$wherelist = explode('|', $rules['cha'][1]['whe']);

		foreach ($wherelist as $where) {

			if ( nfw_disabled_scan( $where, $nfw_options ) ) { continue; }

			// ------------------------------------------------------------
			if ( $where == 'RAW' ) {
				if (! isset( $HTTP_RAW_POST_DATA ) ) {
					@$HTTP_RAW_POST_DATA = file_get_contents( 'php://input' );
				}

				if ( nfw_matching( 'RAW', $_SERVER['REQUEST_METHOD'], $nfw_rules, $rules, 1, $id, $nfw_options, $HTTP_RAW_POST_DATA ) ) {
					nfw_check_subrule( 'RAW', $_SERVER['REQUEST_METHOD'], $nfw_rules, $nfw_options, $rules, $id );
				}
				continue;
			}

			// ------------------------------------------------------------
			if ( $where == 'POST' || $where == 'GET' || $where == 'COOKIE' ||
				$where == 'SERVER' || $where == 'REQUEST' || $where == 'FILES' ||
				$where == 'SESSION'
			) {

				if ( empty($GLOBALS['_' . $where]) ) {continue;}

				foreach ($GLOBALS['_' . $where] as $key => $val) {

					if ( nfw_fm_input_is_unfiltered( $where, $key ) ) {
						continue;
					}

					if ( nfw_matching( $where, $key, $nfw_rules, $rules, 1, $id, $nfw_options ) ) {
						nfw_check_subrule( $where, $key, $nfw_rules, $nfw_options, $rules, $id );
					}

				}

				continue;
			}

			// ------------------------------------------------------------

			if ( isset( $_SERVER[$where] ) ) {

				if ( nfw_matching( 'SERVER', $where, $nfw_rules, $rules, 1, $id, $nfw_options ) ) {
					nfw_check_subrule( 'SERVER', $where, $nfw_rules, $nfw_options, $rules, $id );
				}
				continue;
			}

			// ------------------------------------------------------------

			$w = explode(':', $where);

			if ( empty($w[1]) || ! isset( $GLOBALS['_'.$w[0]][$w[1]] ) || nfw_disabled_scan( $w[0], $nfw_options ) ) {
				continue;
			}

			if ( nfw_matching( $w[0], $w[1], $nfw_rules, $rules, 1, $id, $nfw_options ) ) {
				nfw_check_subrule( $w[0], $w[1], $nfw_rules, $nfw_options, $rules, $id );
			}

			// ------------------------------------------------------------
		}
	}
}

// ---------------------------------------------------------------------

function nfw_check_subrule( $w0, $w1, $nfw_rules, $nfw_options, $rules, $id ) {

	if ( isset( $rules['cha'][1]['cap'] ) ) {
		nfw_matching( $w0, $w1, $nfw_rules, $rules, 2, $id, $nfw_options );

	} else {
		$w = explode(':', $rules['cha'][2]['whe']);

		if (! isset( $w[1] ) ) {

			if ( $w[0] == 'RAW' ) {
				if ( nfw_disabled_scan( 'POST', $nfw_options) && $_SERVER['REQUEST_METHOD'] == 'POST' ) {
					return;
				}
				global $HTTP_RAW_POST_DATA;
				if (! isset( $HTTP_RAW_POST_DATA ) ) {
					@$HTTP_RAW_POST_DATA = file_get_contents( 'php://input' );
				}
				nfw_matching( $_SERVER['REQUEST_METHOD'], 'RAW', $nfw_rules, $rules, 2, $id, $nfw_options, $HTTP_RAW_POST_DATA );
				return;
			}
			$w[2] = $w[1] = $w[0];
			$w[0] = 'SERVER';
		} else {
			$w[2] = null;
		}

		if (! isset( $GLOBALS['_'.$w[0]][$w[1]] ) ) {
			return;
		}

		if ( nfw_disabled_scan( $w[0], $nfw_options, $w[2] ) ) {
			return;
		} else {
			nfw_matching( $w[0], $w[1], $nfw_rules, $rules, 2, $id, $nfw_options );
		}
	}
}

// ---------------------------------------------------------------------

function nfw_disabled_scan( $where, $nfw_options, $extra = null ) {

	if ( $extra ) { $where = $extra; }

	if ( $where == 'POST' && empty($nfw_options['post_scan']) ||
		$where == 'GET' && empty($nfw_options['get_scan']) ||
		$where == 'COOKIE' && empty($nfw_options['cookies_scan']) ||
		$where == 'HTTP_USER_AGENT' && empty($nfw_options['ua_scan']) ||
		$where == 'HTTP_REFERER' && empty($nfw_options['referer_scan'])
	) {
		return 1;
	}
	return 0;
}

// ---------------------------------------------------------------------

function nfw_matching( $where, $key, $nfw_rules, $rules, $subid, $id, $nfw_options, $RAW_POST = null ) {

	global $nfw_;

	if ( isset( $RAW_POST ) ) {
		$val = $RAW_POST;
	} else {
		$val = $GLOBALS['_'.$where][$key];
	}

	if ( is_array($val) ) {
		if ( isset( $nfw_['flattened'][$where][$key] ) ) {
			$val = $nfw_['flattened'][$where][$key];
		} else {
			$val = nfw_flatten( ' ', $val );
			$nfw_['flattened'][$where][$key] = $val;
		}
	}

	if ( $where == 'POST' && ! empty($nfw_options['post_b64']) && ! isset($nfw_['b64'][$where][$key]) && $val ) {
		nfw_check_b64($key, $val);
		$nfw_['b64'][$where][$key] = 1;
	}

	$transform = 1;
	if ( isset( $rules['cha'][$subid]['exe'] ) ) {
		$transform = 0;
		if ( function_exists( $rules['cha'][$subid]['exe'] ) ) {
			$val = @$rules['cha'][$subid]['exe']( $val );
		}
	}
	if ( isset( $rules['cha'][$subid]['exm'] ) ) {
		$transform = 0;
		$exe = explode( '|', $rules['cha'][$subid]['exm'] );
		foreach ( $exe as $f ) {
			if (! function_exists( $f ) ) { break; }
			$val = @$f( $val );
		}
	}

	$t = '';

	if ( isset( $rules['cha'][$subid]['nor'] ) ) {
		$t .= 'N';
		if ( isset( $nfw_[$t][$where][$key] ) && $transform ) {
			$val = $nfw_[$t][$where][$key];
		} else {
			$val = nfw_normalize( $val, $nfw_rules );
			if ( $transform ) {
				$nfw_[$t][$where][$key] = $val;
			}
		}
	}

	if ( isset( $rules['cha'][$subid]['tra'] ) ) {
		$t .= 'T' . $rules['cha'][$subid]['tra'];
		if ( isset( $nfw_[$t][$where][$key] ) && $transform ) {
			$val = $nfw_[$t][$where][$key];
		} else {
			$val = nfw_transform_string( $val, $rules['cha'][$subid]['tra'] );
			if ( $transform ) {
				$nfw_[$t][$where][$key] = $val;
			}
		}
	}
	if ( empty( $rules['cha'][$subid]['noc']) ) {
		$t .= 'C';
		if ( isset( $nfw_[$t][$where][$key] ) && $transform ) {
			$val = $nfw_[$t][$where][$key];
		} else {
			$val = nfw_compress_string( $val );
			if ( $transform ) {
				$nfw_[$t][$where][$key] = $val;
			}
		}
	}

	if ( nfw_operator( $val, $rules['cha'][$subid]['wha'], $rules['cha'][$subid]['ope']	) ) {
		if ( isset( $rules['cha'][$subid+1]) ) {
			return 1;
		} else {
			if ( isset( $nfw_['flattened'][$where][$key] ) ) {
				nfw_log($rules['why'], $where .':' . $key . ' = ' . $nfw_['flattened'][$where][$key], $rules['lev'], $id);
			} elseif ( isset( $RAW_POST ) ) {
				nfw_log($rules['why'], $where .':' . $key . ' = ' . $RAW_POST, $rules['lev'], $id);
			} else {
				nfw_log($rules['why'], $where .':' . $key . ' = ' . $GLOBALS['_'.$where][$key], $rules['lev'], $id);
			}
			nfw_block($rules['lev']);
		}
	}
	return 0;
}

// ---------------------------------------------------------------------

function nfw_operator( $val, $what, $op ) {

	if (! $val ) { return false; }

	if ( $op == 2 ) {
		if ( $val != $what ) {
			return true;
		}
	} elseif ( $op == 3 ) {
		if ( strpos($val, $what) !== FALSE ) {
			return true;
		}
	} elseif ( $op == 4 ) {
		if ( stripos($val, $what) !== FALSE ) {
			return true;
		}
	} elseif ( $op == 5 ) {
		if ( preg_match("`$what`", $val ) ) {
			return true;
		}
	} elseif ( $op == 6 ) {
		if (! preg_match("`$what`", $val) ) {
			return true;
		}
	} elseif ( $op == 7 ) {
		return true;

	} elseif ( $op == 8 ) {
		if ( strpos($val, $what) === FALSE ) {
			return true;
		}
	} elseif ( $op == 9 ) {
		if ( stripos($val, $what) === FALSE ) {
			return true;
		}
	} else {
		if ( $val == $what ) {
			return true;
		}
	}
}

// ---------------------------------------------------------------------

function nfw_normalize( $string, $nfw_rules ) {

	if ( empty( $string ) ) {
		return;
	}

	$norm = rawurldecode( $string );
	if ( strpos( $norm, '%' ) !== false ) {
		$norm = rawurldecode( $norm );
	}
	if (! $norm ) {
		return $string;
	}

	if ( preg_match('/&(?:#x(?:00)*[0-9a-f]{2}|#0*[12]?[0-9]{2}|amp|[lg]t|nbsp|quot)(?!;|\d)/i', $norm) ) {
		$norm = preg_replace('/&(#x(?:00)*[0-9a-f]{2}|#0*[12]?[0-9]{2}|amp|[lg]t|nbsp|quot)(?!;|\d)/i', '&\1;', $norm);
		if (! $norm ) {
			return $string;
		}
	}

	if ( preg_match('/\\\(?:0?[4-9][0-9]|1[0-7][0-9])/', $norm) ) {
		$norm = preg_replace_callback('/\\\(0?[4-9][0-9]|1[0-7][0-9])/', 'nfw_oct2ascii', $norm );
		if (! $norm ) {
			return $string;
		}
	}

	if ( preg_match('/\\\x[a-f0-9]{2}/i', $norm) ) {
		$norm = preg_replace_callback('/\\\x([a-f0-9]{2})/i', 'nfw_hex2ascii', $norm);
		if (! $norm ) {
			return $string;
		}
	}

	$norm = nfw_html_decode( $norm );
	if (! $norm ) {
		return $string;
	}

	if ( preg_match('/&#x?[0-9a-f]+;/i', $norm) ) {
		$norm = preg_replace('/(&#x?[0-9a-f]+;)/i', '', $norm);
		if (! $norm ) {
			return $string;
		}
	}

	if ( preg_match( '/(?:%|\\\)u(?:[0-9a-f]{4}|\{0*[0-9a-f]{2}\})/i', $norm ) ) {
		$norm = preg_replace_callback('/(?:%|\\\)u(?:([0-9a-f]{4})|\{0*([0-9a-f]{2})\})/i', 'nfw_udecode', $norm);
		if (! $norm ) {
			return $string;
		}
	}

	if ( empty( $nfw_rules[2]['ena'] ) ) {
		$norm = preg_replace('/\x0|%00/', '', $norm);
		if (! $norm ) {
			return $string;
		}
	}
	return $norm;
}

// --------------------------------------------------------------------- 2023-06-28

function nfw_html_decode( $norm ) {

	global $nfw_;

	$nfw_['entity_in'] = [
		'&Tab;','&NewLine;','&excl;','&quot;','&QUOT;','&num;','&dollar;',
		'&percnt;','&amp;','&AMP;','&apos;','&lpar;','&rpar;','&ast;',
		'&midast;','&plus;','&comma;','&period;','&sol;','&colon;','&semi;',
		'&lt;','&LT;','&equals;','&gt;','&GT;','&quest;','&commat;','&lsqb;',
		'&lbrack;','&bsol;','&rsqb;','&rbrack;','&Hat;','&lowbar;','&grave;',
		'&DiacriticalGrave;','&lcub;','&lbrace;','&verbar;','&vert;','&VerticalLine;',
		'&rcub;','&rbrace;','&nbsp;','&NonBreakingSpace;','&nvlt;','&nvgt;',"\xa0"
	];

	$nfw_['entity_out'] = [
		'','','!','"','"','#','$','%','&','&',"'",'(',')','*','*','+',',','.','/',
		':',';','<','<','=','>','>','?','@','[','[','\\',']',']','^','_','`','`',
		'{','{','|','|','|','}','}',' ',' ','','',' '
	];

	$normout = str_replace( $nfw_['entity_in'], $nfw_['entity_out'], $norm );
	$normout = html_entity_decode( $normout, ENT_QUOTES, 'UTF-8');

	return $normout;
}

// ---------------------------------------------------------------------

function nfw_compress_string( $string, $where = null ) {

	if (! $string ) { return; }

	if ( $where == 1 ) {
		$replace = ' ';
	} else {
		$replace = '';
	}

	$string = str_replace( array( "\x09", "\x0a","\x0b", "\x0c", "\x0d"),
				$replace, $string);
	$string = trim ( preg_replace('/\x20{2,}/', ' ', $string) );
	return $string;
}

// ---------------------------------------------------------------------

function nfw_transform_string( $string, $where ) {

	if (! $string ) { return; }

	if ( $where == 1 ) {
		$norm = trim( preg_replace_callback('((^([^a-z/&|#]*)|([\'"])(?:\\\\.|[^\n\3\\\\])*?\3|(?:[0-9a-z_$]+)|.)'.
			'(?:\s|--[^\n]*+\n|/\*(?:[^*!]|\*(?!/))*+\*/)*'.
			'(?:(?:\#|--(?:[\x00-\x20\x7f]|$)|/\*$)[^\n]*+\n|/\*!(?:\d{5})?|\*/|/\*(?:[^*!]|\*(?!/))*+\*/)*)si',
			'nfw_delcomments1',  $string . "\n") );
		$norm = preg_replace('/[\'"]\x20*\+?\x20*[\'"]/', '', $norm);
		$norm = strtolower( str_replace(	array('+', "'", '"', "(", ')', '`', ',', ';'), ' ', $norm) );

	} elseif ( $where == 2 ) {
		$norm = trim( preg_replace_callback('((^|([\'"])(?:\\\\.|[^\n\2\\\\])*?\2|(?:[0-9a-z_$]+)|.)'.
			'(?://[^\n]*+\n|/\*(?:[^*]|\*(?!/))*+\*/)*)si',
			'nfw_delcomments2',  $string . "\n") );
		$norm = preg_replace(
			array('/[\n\r\t\f\v]/', '`/\*\s*\*/`', '/[\'"`]\x20*[+.]?\x20*[\'"`]/'),
			array('', ' ', ''),
			$norm
		);
	} elseif ( $where == 3 ) {
		$norm = preg_replace(
			array('`([\\\"\'^]|\$\w+)`', '`([,;]|\s+)`'),
			array('', ' '),
			$string
		);
		$norm = preg_replace(
			array('`/(\./)+`','`/{2,}`', '`/(.+?)/\.\./\1\b`', '`\n`', '`\\\`'),
			array('/', '/', '/\1', '', ''),
			$norm
		);
	}
	return $norm;
}

// ---------------------------------------------------------------------

function nfw_delcomments1 ( $match ) {

	if (! empty($match[2]) ) { return ' '; }
	if ( $match[0] != $match[1] ) {
		return $match[1]. ' ';
	}
	return $match[1];
}

function nfw_delcomments2 ( $match ) {

	if ( $match[0] != $match[1] ) {
		return $match[1]. ' ';
	}
	return $match[1];
}

// ---------------------------------------------------------------------

function nfw_udecode( $match ) {

	if ( isset( $match[2] ) ) {
		return @json_decode('"\\u00'.$match[2].'"');
	}
	return @json_decode('"\\u'.$match[1].'"');
}

// ---------------------------------------------------------------------

function nfw_oct2ascii( $match ) {

	return chr( octdec( $match[1] ) );
}

// ---------------------------------------------------------------------

function nfw_hex2ascii( $match ) {

	return chr( hexdec( $match[1] ) );
}

// ---------------------------------------------------------------------

function nfw_flatten( $glue, $pieces ) {

	if ( defined('NFW_STATUS') ) { return; }

	$ret = array();

   foreach ($pieces as $r_pieces) {
      if ( is_array($r_pieces)) {
         $ret[] = nfw_flatten($glue, $r_pieces);
      } else {
			if (! empty($r_pieces) ) {
				$ret[] = $r_pieces;
			}
      }
   }
   return implode($glue, $ret);
}

// ---------------------------------------------------------------------

function nfw_check_b64( $key, $string ) {

	if ( defined('NFW_STATUS') || strlen( $string ) < 4 ) {
		return;
	}

	$whitelist = [
		'g-recaptcha-response'	// reCAPTCHA
	];
	if ( in_array( $key, $whitelist ) ) {
		return;
	}

	$decoded = base64_decode( $string );
	if ( strlen( $decoded ) < 4 ) {
		return;
	}

	if ( preg_match( '`\b(?:\$?_(COOKIE|ENV|FILES|(?:GE|POS|REQUES)T|SE(RVER|SSION))|HTTP_(?:(?:POST|GET)_VARS|RAW_POST_DATA)|GLOBALS)\s*[=\[)]|\b(?i:array_map|assert|base64_(?:de|en)code|chmod|curl_exec|(?:ex|im)plode|error_reporting|eval|file(?:_get_contents)?|f(?:open|write|close)|fsockopen|function_exists|gzinflate|md5|move_uploaded_file|ob_start|passthru|[ep]reg_replace|phpinfo|stripslashes|strrev|(?:shell_)?exec|substr|system|unlink)\s*\(|[\s;]echo\s*[\'"]|<(?i:a[\s/]|applet|div|embed|i?frame(?:set)?|img|link|meta|marquee|object|script|style|textarea)\b|\W\$\{\s*[\'"]\w+[\'"]|<\?(?i:php|=)|(?i:(?:\b|\d)select\b.+?from\b.+?(?:\b|\d)where|(?:\b|\d)insert\b.+?into\b|(?:\b|\d)union\b.+?(?:\b|\d)select\b|(?:\b|\d)update\b.+?(?:\b|\d)set\b)|^.{0,25}[;{}]?\b[OC]:\d+:"[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*":\d+:{.*?}`', $decoded ) ) {

		nfw_log('BASE64-encoded injection', "POST:$key = $string", '3', 0 );
		nfw_block( 3 );
	}
}

// ---------------------------------------------------------------------

function nfw_sanitise( $str, $msg ) {

	if ( defined('NFW_STATUS') ) { return; }

	if ( empty($str) ) { return $str; }

	global $nfw_;

	if (is_string($str) ) {
		if ($msg == 'COOKIE') {
			$str2 = str_replace(	array('\\', "'", "\x00", "\x1a", '`', '<'),
				array('\\\\', "\\'", '-', '-', '\\`', '&lt;'),	$str);
		} elseif (! empty($nfw_dblink) ) {
			$str2 = $nfw_dblink->real_escape_string($str);
			$str2 = str_replace(	array(  '`', '<', '>'), array( '\\`', '&lt;', '&gt;'),	$str2);
		} else {
			$str2 = str_replace(	array('\\', "'", '"', "\x0d", "\x0a", "\x00", "\x1a", '`', '<', '>'),
				array('\\\\', "\\'", '\\"', '-', '-', '-', '-', '\\`', '&lt;', '&gt;'),	$str);
		}
		if ( $msg == 'GET' && strpos( $str2, '/') !== false ) {
			$str2 = str_replace( array( '*', '?' ), array( '\*', '\?' ), $str2 );
		}
		if (! empty($nfw_['nfw_options']['debug']) ) {
			if ($str2 != $str) {
				nfw_log('Sanitising user input', $msg . ': ' . $str, 7, 0);  // '7' for debugging mode only
			}
			return $str;
		}
		if ($str2 != $str) {
			nfw_log('Sanitising user input', $msg . ': ' . $str, 6, 0);
		}
		return $str2;

	} else if (is_array($str) ) {
		foreach($str as $key => $value) {
			if ($msg == 'COOKIE') {
				$key2 = str_replace(	array('\\', "'", "\x00", "\x1a", '`', '<', '>'),
					array('\\\\', "\\'", '-', '-', '\\`', '&lt;', '&gt;'),	$key, $occ);
			} else {
				$key2 = str_replace(	array('\\', "'", '"', "\x0d", "\x0a", "\x00", "\x1a", '`', '<', '>'),
					array('\\\\', "\\'", '\\"', '-', '-', '-', '-', '&#96;', '&lt;', '&gt;'),	$key, $occ);
			}
			if ($occ) {
				unset($str[$key]);
				nfw_log('Sanitising user input', $msg . ': ' . $key, 6, 0);
			}
			$str[$key2] = nfw_sanitise($value, $msg);
		}
		return $str;
	}
}

// ---------------------------------------------------------------------

function nfw_response_headers() {

	if (! defined('NFW_RESHEADERS') ) { return; }
	$NFW_RESHEADERS = NFW_RESHEADERS;
	// NFW_RESHEADERS:
	// 0000000000
	// ||||||||||_SameSite[0-2]
	// |||||||||_ Referrer-Policy [0-8]
	// ||||||||__ Reserved (WP/WP+ Edition CSP)
	// |||||||___ Content-Security-Policy [0-1]
	// ||||||____ Strict-Transport-Security (includeSubDomains=1, preload=2, both=3) [0-3]
	// |||||_____ Strict-Transport-Security [0-4]
	// ||||______ X-XSS-Protection [0-3]
	// |||_______ X-Frame-Options [0-2]
	// ||________ X-Content-Type-Options [0-1]
	// |_________ HttpOnly cookies [0-1]
	$rewrite = array();

	// Force HttpOnly and/or SameSite cookie
	if (! empty( $NFW_RESHEADERS[0] ) || ! empty( $NFW_RESHEADERS[9] ) ) {
		$rewrite = array();
		// Parse all response headers
		foreach (headers_list() as $header) {
			// Ignore it if it is not a cookie
			if ( strpos( $header, 'Set-Cookie:' ) === false ) { continue; }
			$extra = '';
			// HttpOnly
			if (! empty( $NFW_RESHEADERS[0] ) ) {
				// Does it have the HttpOnly flag on
				if ( stripos( $header, '; HttpOnly') === false) {
					$extra .= '; HttpOnly';
				}
			}
			// SameSite
			if (! empty( $NFW_RESHEADERS[9] ) ) {
				// Lax
				if ( $NFW_RESHEADERS[9] == 1 && stripos( $header, '; SameSite=Lax' ) === false ) {
					$extra .= '; SameSite=Lax';
				// Strict
				} elseif ( $NFW_RESHEADERS[9] == 2 && stripos( $header, '; SameSite=Strict' ) === false ) {
					$extra .= '; SameSite=Strict';
				}
			}
			// Save cookie
			$rewrite[] = "{$header}{$extra}";
		}

		// Shall we rewrite cookies
		if (! empty( $rewrite ) ) {
			// Remove all original cookies
			header_remove('Set-Cookie');
			foreach( $rewrite as $cookie ) {
				// Inject ours instead
				header( $cookie, false );
			}
		}
	}

	if (! empty( $NFW_RESHEADERS[1] ) ) {
		header('X-Content-Type-Options: nosniff');
	}

	if (! empty( $NFW_RESHEADERS[2] ) ) {
		if ($NFW_RESHEADERS[2] == 1) {
			header('X-Frame-Options: SAMEORIGIN');
		} else {
			header('X-Frame-Options: DENY');
		}
	}

	if ( empty( $NFW_RESHEADERS[3] ) ) {
		header('X-XSS-Protection: 0');
	} elseif ( $NFW_RESHEADERS[3] == 1 ) {
		header('X-XSS-Protection: 1; mode=block');
	} elseif ( $NFW_RESHEADERS[3] == 2 ) {
		header('X-XSS-Protection: 1');
	}

	if (! empty( $NFW_RESHEADERS[6] ) ) {
		header('Content-Security-Policy: ' . CSP_FRONTEND_DATA);
	}

	if (! empty( $NFW_RESHEADERS[8] ) ) {
		if ( $NFW_RESHEADERS[8] == 1 ) {
			$rf = 'no-referrer';
		} elseif ( $NFW_RESHEADERS[8] == 2 ) {
			$rf = 'no-referrer-when-downgrade';
		} elseif ( $NFW_RESHEADERS[8] == 3 ) {
			$rf = 'origin';
		} elseif ( $NFW_RESHEADERS[8] == 4 ) {
			$rf = 'origin-when-cross-origin';
		} elseif ( $NFW_RESHEADERS[8] == 5 ) {
			$rf = 'strict-origin';
		} elseif ( $NFW_RESHEADERS[8] == 6 ) {
			$rf = 'strict-origin-when-cross-origin';
		} elseif ( $NFW_RESHEADERS[8] == 7 ) {
			$rf = 'same-origin';
		} else {
			$rf = 'unsafe-url';
		}
		header('Referrer-Policy: '. $rf );
	}

	// Stop here is no more headers:
	if ( empty($NFW_RESHEADERS[4] ) ) { return; }

	// We don't send HSTS headers over HTTP:
	if (! defined('NFW_IS_HTTPS') ) {
		nfw_is_https();
	}
	if ( NFW_IS_HTTPS == false ) {
		return;
	}

	if ($NFW_RESHEADERS[4] == 1) {
		// 1 month
		$max_age = 'max-age=2628000';
	} elseif ($NFW_RESHEADERS[4] == 2) {
		// 6 months
		$max_age = 'max-age=15768000';
	} elseif ($NFW_RESHEADERS[4] == 3) {
		// 12 months
		$max_age = 'max-age=31536000';
	} elseif ($NFW_RESHEADERS[4] == 4) {
		// Send an empty max-age to signal the UA to
		// cease regarding the host as a known HSTS Host
		$max_age = 'max-age=0';
	} else {
		// 24 months
		$max_age = 'max-age=63072000';
	}
	if (! empty( $NFW_RESHEADERS[5] ) ) {
		if ( $NFW_RESHEADERS[5] == 1 ) {
			$max_age .= '; includeSubDomains';
		} elseif ( $NFW_RESHEADERS[5] == 2 ) {
				$max_age .= '; preload';
		} else {
			$max_age .= '; includeSubDomains; preload';
		}
	}
	header('Strict-Transport-Security: '. $max_age);
}

// ---------------------------------------------------------------------
// Modified for FM CMS: full-edition access control and protection helpers.

function nfw_fm_prepare_remote_ip() {
	global $nfw_;
	$o = $nfw_['nfw_options'];
	if ( empty( $o['ac_ip_custom'] ) && ( empty( $o['ac_ip'] ) || (int) $o['ac_ip'] !== 2 ) ) {
		return;
	}
	$var = trim( (string) ( $o['ac_ip_var'] ?? '' ) );
	if ( $var === '' || ! preg_match( '/^[A-Z0-9_]+$/', $var ) || empty( $_SERVER[$var] ) ) {
		return;
	}
	$raw = trim( (string) $_SERVER[$var] );
	$candidates = strpos( $raw, ',' ) !== false ? array_map( 'trim', explode( ',', $raw ) ) : [ $raw ];
	foreach ( $candidates as $candidate ) {
		if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
			$_SERVER['REMOTE_ADDR'] = $candidate;
			return;
		}
	}
}

function nfw_fm_admin_login_path() {
	$script = str_replace( '\\', '/', (string) ( $_SERVER['SCRIPT_NAME'] ?? '' ) );
	return (bool) preg_match( '~/(?:admin/login\.php|admin/logout\.php)$~i', $script );
}

function nfw_fm_admin_whitelisted() {
	$ip = defined( 'NFW_REMOTE_ADDR' ) ? NFW_REMOTE_ADDR : '';
	$file = __DIR__ . '/conf/admin-whitelist.php';
	if ( $ip === '' || ! is_file( $file ) ) {
		return false;
	}
	$list = @include $file;
	if (! is_array( $list ) ) {
		return false;
	}
	foreach ( $list as $entry ) {
		if ( is_string( $entry ) && nfw_fm_ip_matches( $ip, $entry ) ) {
			return true;
		}
	}
	return false;
}

function nfw_fm_admin_session_bypass() {
	$script = str_replace( '\\', '/', (string) ( $_SERVER['SCRIPT_NAME'] ?? '' ) );
	if ( strpos( $script, '/admin/' ) === false && strpos( $script, '/firewall/' ) === false ) {
		return false;
	}
	$sid = trim( (string) ( $_COOKIE['fmcms_admin'] ?? '' ) );
	$cookie = trim( (string) ( $_COOKIE['fmcms_fw_bypass'] ?? '' ) );
	if ( $sid === '' || ! preg_match( '/^\d+\|[a-f0-9]{64}$/', $cookie ) ) {
		return false;
	}
	list( $exp, $mac ) = explode( '|', $cookie, 2 );
	if ( (int) $exp < time() ) {
		return false;
	}
	$keyFile = dirname( __DIR__ ) . '/data/firewall-bypass.key';
	if (! is_file( $keyFile ) ) {
		return false;
	}
	$secret = trim( (string) @file_get_contents( $keyFile ) );
	if ( strlen( $secret ) < 32 ) {
		return false;
	}
	$calc = hash_hmac( 'sha256', $sid . '|' . $exp, $secret );
	return hash_equals( $calc, $mac );
}

function nfw_fm_ip_matches( $ip, $entry ) {
	$ip = trim( (string) $ip );
	$entry = trim( (string) $entry );
	if ( $ip === '' || $entry === '' ) {
		return false;
	}
	if ( strpos( $entry, '/' ) !== false ) {
		list( $subnet, $bits ) = explode( '/', $entry, 2 );
		$bits = (int) $bits;
		$ipBin = @inet_pton( $ip );
		$subBin = @inet_pton( trim( $subnet ) );
		if ( $ipBin === false || $subBin === false || strlen( $ipBin ) !== strlen( $subBin ) ) {
			return false;
		}
		$maxBits = strlen( $ipBin ) * 8;
		if ( $bits < 0 || $bits > $maxBits ) {
			return false;
		}
		$bytes = intdiv( $bits, 8 );
		$rem = $bits % 8;
		if ( $bytes > 0 && substr( $ipBin, 0, $bytes ) !== substr( $subBin, 0, $bytes ) ) {
			return false;
		}
		if ( $rem > 0 ) {
			$mask = ( 0xFF << ( 8 - $rem ) ) & 0xFF;
			if ( ( ord( $ipBin[$bytes] ) & $mask ) !== ( ord( $subBin[$bytes] ) & $mask ) ) {
				return false;
			}
		}
		return true;
	}
	$a = @inet_pton( $ip );
	$b = @inet_pton( $entry );
	return $a !== false && $b !== false && $a === $b;
}

function nfw_fm_lines( $value, $splitPipe = false ) {
	$value = (string) $value;
	$parts = $splitPipe ? preg_split( '/[\r\n|]+/', $value ) : preg_split( '/\r\n|\r|\n/', $value );
	$out = [];
	foreach ( (array) $parts as $part ) {
		$part = trim( $part );
		if ( $part === '' || $part[0] === '#' ) {
			continue;
		}
		$out[] = $part;
	}
	return $out;
}

function nfw_fm_ip_in_list( $ip, $list ) {
	foreach ( $list as $entry ) {
		if ( nfw_fm_ip_matches( $ip, $entry ) ) {
			return true;
		}
	}
	return false;
}

function nfw_fm_input_key_present( $spec ) {
	if (! preg_match( '/^(GET|POST|COOKIE):(.+)$/', $spec, $m ) ) {
		return false;
	}
	$arr = $GLOBALS['_' . $m[1]] ?? [];
	return is_array( $arr ) && array_key_exists( $m[2], $arr );
}

function nfw_fm_input_matches( $list ) {
	foreach ( $list as $spec ) {
		if ( nfw_fm_input_key_present( $spec ) ) {
			return $spec;
		}
	}
	return false;
}

function nfw_fm_input_is_unfiltered( $where, $key ) {
	global $fm_fw_options;
	$where = strtoupper( (string) $where );
	if (! in_array( $where, [ 'GET', 'POST', 'COOKIE' ], true ) ) {
		return false;
	}
	$list = nfw_fm_lines( $fm_fw_options['ac_allow_input'] ?? '' );
	return in_array( $where . ':' . $key, $list, true );
}

function nfw_fm_access_control() {
	global $fm_fw_options;
	$o = $fm_fw_options;
	$method = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
	$methods = (string) ( $o['ac_method'] ?? 'GETPOSTHEADPUTDELETEPATCH' );
	if ( $methods !== '' && stripos( $methods, $method ) === false ) {
		return null;
	}
	$ip = defined( 'NFW_REMOTE_ADDR' ) ? NFW_REMOTE_ADDR : (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
	$private = defined( 'NFW_REMOTE_ADDR_PRIVATE' ) ? NFW_REMOTE_ADDR_PRIVATE : ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	if ( $private && empty( $o['ac_scan_loopback'] ) ) {
		return null;
	}

	$allowIps = nfw_fm_lines( $o['ac_allow_ip_list'] ?? '' );
	$blockIps = nfw_fm_lines( $o['ac_block_ip_list'] ?? '' );
	if ( $allowIps && nfw_fm_ip_in_list( $ip, $allowIps ) ) {
		if (! empty( $o['ac_allow_ip_log'] ) ) {
			nfw_log( 'IP Access Control: allowed IP address', $ip, 6, 0 );
		}
		return 'allow';
	}
	if ( $blockIps && nfw_fm_ip_in_list( $ip, $blockIps ) ) {
		if (! empty( $o['ac_block_ip_log'] ) ) {
			nfw_log( 'IP Access Control: blocked IP address', $ip, 2, 0 );
		}
		nfw_block( 2 );
	}

	if (! empty( $o['ac_rl_on'] ) ) {
		nfw_fm_rate_limit( $ip, $o );
	}

	if (! empty( $o['ac_geoip'] ) ) {
		$var = trim( (string) ( $o['ac_geoip_var'] ?? 'HTTP_CF_IPCOUNTRY' ) );
		if ( $var === '' || ! preg_match( '/^[A-Z0-9_]+$/', $var ) ) {
			$var = 'HTTP_CF_IPCOUNTRY';
		}
		$cc = strtoupper( trim( (string) ( $_SERVER[$var] ?? '' ) ) );
		$blockedCountries = array_map( 'strtoupper', nfw_fm_lines( $o['ac_geoip_cn'] ?? '' ) );
		if ( $cc !== '' && in_array( $cc, $blockedCountries, true ) ) {
			if (! empty( $o['ac_geoip_log'] ) ) {
				nfw_log( 'Geolocation Access Control: blocked country', $cc . ' (' . $ip . ')', 2, 0 );
			}
			nfw_block( 2 );
		}
	}

	$uri = (string) ( $_SERVER['REQUEST_URI'] ?? ( $_SERVER['SCRIPT_NAME'] ?? '' ) );
	foreach ( nfw_fm_lines( $o['ac_wl_url_list'] ?? '' ) as $needle ) {
		if ( strpos( $uri, $needle ) !== false ) {
			if (! empty( $o['ac_wl_url_log'] ) ) {
				nfw_log( 'URL Access Control: allowed URL', $uri, 6, 0 );
			}
			return 'allow';
		}
	}
	foreach ( nfw_fm_lines( $o['ac_bl_url_list'] ?? '' ) as $needle ) {
		if ( strpos( $uri, $needle ) !== false ) {
			if (! empty( $o['ac_bl_url_log'] ) ) {
				nfw_log( 'URL Access Control: blocked URL', $uri, 2, 0 );
			}
			nfw_block( 2 );
		}
	}

	$bots = nfw_fm_lines( $o['ac_bl_bot'] ?? '', true );
	$ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' );
	if ( $ua !== '' && $bots ) {
		foreach ( $bots as $bot ) {
			if ( stripos( $ua, $bot ) !== false ) {
				if (! empty( $o['ac_bl_bot_log'] ) ) {
					nfw_log( 'Bot Access Control: blocked user-agent', $ua, 2, 0 );
				}
				nfw_block( 2 );
			}
		}
	}

	$blockedInput = nfw_fm_lines( $o['ac_bl_input'] ?? '' );
	$matchedInput = $blockedInput ? nfw_fm_input_matches( $blockedInput ) : false;
	if ( $matchedInput ) {
		if (! empty( $o['ac_bl_input_log'] ) ) {
			nfw_log( 'User Input Access Control: blocked input', $matchedInput, 2, 0 );
		}
		nfw_block( 2 );
	}

	return null;
}

function nfw_fm_rate_limit( $ip, $o ) {
	$conn = max( 1, (int) ( $o['ac_rl_conn'] ?? 10 ) );
	$intv = max( 1, (int) ( $o['ac_rl_intv'] ?? 5 ) );
	$ban = max( 1, (int) ( $o['ac_rl_time'] ?? 30 ) );
	$dir = __DIR__ . '/nfwlog/cache/';
	$key = sha1( $ip );
	$banFile = $dir . 'rlban_' . $key . '.php';
	$now = time();
	$until = is_file( $banFile ) ? (int) @file_get_contents( $banFile ) : 0;
	if ( $until > $now ) {
		if (! empty( $o['ac_rl_log'] ) ) {
			nfw_log( 'IP Access Control: rate-limit ban', $ip, 1, 0 );
		}
		nfw_block( 1 );
	}
	if ( is_file( $banFile ) ) {
		@unlink( $banFile );
	}
	$file = $dir . 'rl_' . $key . '.php';
	$ts = [];
	if ( is_file( $file ) ) {
		$raw = trim( (string) @file_get_contents( $file ) );
		$raw = preg_replace( '/^<\?php\s*exit;?\s*\?>\s*/', '', $raw );
		$decoded = json_decode( $raw, true );
		if ( is_array( $decoded ) ) {
			$ts = array_map( 'intval', $decoded );
		}
	}
	$ts = array_values( array_filter( $ts, function ( $t ) use ( $now, $intv ) {
		return $t > ( $now - $intv );
	} ) );
	$ts[] = $now;
	@file_put_contents( $file, json_encode( $ts ), LOCK_EX );
	if ( count( $ts ) > $conn ) {
		@file_put_contents( $banFile, (string) ( $now + $ban ), LOCK_EX );
		if (! empty( $o['ac_rl_log'] ) ) {
			nfw_log( 'IP Access Control: rate limit exceeded', $ip, 1, 0 );
		}
		nfw_block( 1 );
	}
}

function nfw_fm_alert( $subject, $body, $key, $intervalSec = 3600 ) {
	global $fm_fw_options;
	$email = trim( (string) ( $fm_fw_options['admin_email'] ?? '' ) );
	if ( $email === '' || ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
		return;
	}
	$dir = __DIR__ . '/nfwlog/cache/';
	$marker = $dir . 'alert_' . sha1( $key ) . '.php';
	if ( $intervalSec > 0 && is_file( $marker ) && ( time() - (int) @filemtime( $marker ) ) < $intervalSec ) {
		return;
	}
	@touch( $marker );
	@mail( $email, '[FM CMS Firewall] ' . $subject, $body );
}

function nfw_fm_fileguard_check() {
	global $fm_fw_options;
	if ( empty( $fm_fw_options['fg_enable'] ) ) {
		return;
	}
	$script = realpath( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) );
	if ( $script === false || ! is_file( $script ) || strpos( $script, __DIR__ ) === 0 ) {
		return;
	}
	if ( strtolower( pathinfo( $script, PATHINFO_EXTENSION ) ) !== 'php' ) {
		return;
	}
	$exclude = nfw_fm_lines( str_replace( ',', "\n", (string) ( $fm_fw_options['fg_exclude'] ?? '' ) ) );
	foreach ( $exclude as $part ) {
		if ( $part !== '' && strpos( $script, $part ) !== false ) {
			return;
		}
	}
	$hours = max( 1, min( 999, (int) ( $fm_fw_options['fg_mtime'] ?? 10 ) ) );
	$mtime = @filemtime( $script );
	if ( $mtime !== false && ( time() - $mtime ) <= ( $hours * 3600 ) ) {
		nfw_log( 'File Guard: recently modified or created PHP script accessed', $script, 6, 0 );
		nfw_fm_alert( 'File Guard alert', "A recently modified PHP script was accessed:\n" . $script . "\nIP: " . ( defined( 'NFW_REMOTE_ADDR' ) ? NFW_REMOTE_ADDR : '' ) . "\n", 'fg:' . $script, 3600 );
	}
}

function nfw_fm_webfilter_start() {
	global $fm_fw_options;
	if ( empty( $fm_fw_options['wf_enable'] ) ) {
		return;
	}
	if (! nfw_fm_lines( $fm_fw_options['wf_keywords'] ?? '' ) ) {
		return;
	}
	ob_start( 'nfw_fm_webfilter_callback' );
}

function nfw_fm_webfilter_callback( $buffer ) {
	global $fm_fw_options;
	if (! is_string( $buffer ) || $buffer === '' ) {
		return $buffer;
	}
	$keywords = nfw_fm_lines( $fm_fw_options['wf_keywords'] ?? '' );
	$caseSensitive = ! empty( $fm_fw_options['wf_case'] );
	$hit = '';
	foreach ( $keywords as $keyword ) {
		if ( strlen( $keyword ) < 4 ) {
			continue;
		}
		$found = $caseSensitive ? strpos( $buffer, $keyword ) : stripos( $buffer, $keyword );
		if ( $found !== false ) {
			$hit = $keyword;
			break;
		}
	}
	if ( $hit === '' ) {
		return $buffer;
	}
	$uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
	nfw_log( 'Web Filter: keyword found in HTML output', $hit . ' @ ' . $uri, 2, 0 );
	$body = "Keyword: " . $hit . "\nURL: " . $uri . "\nIP: " . ( defined( 'NFW_REMOTE_ADDR' ) ? NFW_REMOTE_ADDR : '' ) . "\n";
	if (! empty( $fm_fw_options['wf_attach'] ) ) {
		$body .= "\nPage output (first 5000 bytes):\n" . substr( $buffer, 0, 5000 );
	}
	$minutes = max( 5, (int) ( $fm_fw_options['wf_alert'] ?? 30 ) );
	nfw_fm_alert( 'Web Filter alert: ' . $hit, $body, 'wf:' . $hit . ':' . $uri, $minutes * 60 );
	return $buffer;
}

function nfw_fm_live_log_write() {
	global $fm_fw_options;
	if ( empty( $fm_fw_options['live_enable'] ) || empty( $_SERVER['REQUEST_METHOD'] ) ) {
		return;
	}
	$dir = __DIR__ . '/nfwlog/';
	$file = $dir . 'live.php';
	if (! is_dir( $dir ) || ! is_writable( $dir ) ) {
		return;
	}
	if ( is_file( $file ) && filesize( $file ) > 1048576 ) {
		@file_put_contents( $file, "<?php exit; ?>\n", LOCK_EX );
	}
	if (! is_file( $file ) ) {
		@file_put_contents( $file, "<?php exit; ?>\n", LOCK_EX );
	}
	$clean = function ( $v ) {
		$v = preg_replace( '/[\x00-\x1f\x7f]+/', ' ', (string) $v );
		return substr( $v, 0, 300 );
	};
	$line = '[' . date( 'd/M/Y H:i:s O' ) . '] [' . ( defined( 'NFW_REMOTE_ADDR' ) ? NFW_REMOTE_ADDR : '' ) . '] [' .
		$clean( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) . '] [' . $clean( $_SERVER['REQUEST_URI'] ?? '' ) . '] [UA: ' .
		$clean( $_SERVER['HTTP_USER_AGENT'] ?? '' ) . '] [REF: ' . $clean( $_SERVER['HTTP_REFERER'] ?? '' ) . "]\n";
	@file_put_contents( $file, $line, FILE_APPEND | LOCK_EX );
}

// ---------------------------------------------------------------------
// EOF
