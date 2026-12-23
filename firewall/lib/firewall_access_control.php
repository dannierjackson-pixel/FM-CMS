<?php
// +-------------------------------------------------------------------+
// | NinjaFirewall (Pro Edition) derivative - FM CMS Firewall          |
// | (c) NinTechNet - https://nintechnet.com/                          |
// | GPL v3 or later - see license.txt in this folder.                 |
// | Modified for FM CMS: full working Access Control page.            |
// +-------------------------------------------------------------------+

if (! defined( 'NFW_ENGINE_VERSION' ) ) { die( 'Forbidden' ); }
require_once __DIR__ . '/fm_helpers.php';

$err_msg = '';
$ok_msg = '';
$messages = [];

if (! empty( $_POST['post'] ) ) {
    // Administrator IP whitelist (saved in its own file and checked before any blocking).
    $whitelist = fmfw_lines( $_POST['admin_whitelist'] ?? '' );
    if (! empty( $_POST['add_current_ip'] ) ) {
        $cur = fmfw_current_ip();
        if ( $cur !== '' && ! in_array( $cur, $whitelist, true ) ) {
            $whitelist[] = $cur;
        }
    }
    foreach ( $whitelist as $entry ) {
        if (! fmfw_ip_valid( $entry ) ) {
            $messages[] = 'Invalid administrator IP or CIDR range: ' . htmlspecialchars( $entry, ENT_QUOTES, 'UTF-8' );
        }
    }

    // HTTP methods.
    $allowedMethods = [ 'GET', 'POST', 'HEAD', 'PUT', 'DELETE', 'PATCH' ];
    $selectedMethods = [];
    foreach ( $allowedMethods as $method ) {
        if (! empty( $_POST['ac_method'][ $method ] ) ) {
            $selectedMethods[] = $method;
        }
    }
    if ( empty( $selectedMethods ) ) {
        $messages[] = 'Select at least one HTTP method.';
    }

    // Source IP.
    $acIp = ( (int) ( $_POST['ac_ip'] ?? 1 ) === 2 ) ? 2 : 1;
    $acIpVar = trim( (string) ( $_POST['ac_ip_var'] ?? '' ) );
    if ( $acIp === 2 && ! preg_match( '/^[A-Z0-9_]+$/', $acIpVar ) ) {
        $messages[] = 'Source IP server variable must use capital letters, digits and underscores only.';
    }

    // IP lists.
    $allowIps = fmfw_lines( $_POST['ac_allow_ip_list'] ?? '' );
    $blockIps = fmfw_lines( $_POST['ac_block_ip_list'] ?? '' );
    foreach ( array_merge( $allowIps, $blockIps ) as $entry ) {
        if (! fmfw_ip_valid( $entry ) ) {
            $messages[] = 'Invalid IP or CIDR range: ' . htmlspecialchars( $entry, ENT_QUOTES, 'UTF-8' );
        }
    }

    // Geolocation.
    $geoVar = trim( (string) ( $_POST['ac_geoip_var'] ?? 'HTTP_CF_IPCOUNTRY' ) );
    if ( $geoVar === '' || ! preg_match( '/^[A-Z0-9_]+$/', $geoVar ) ) {
        $messages[] = 'Geolocation server variable must use capital letters, digits and underscores only.';
    }
    $geoCountries = array_map( 'strtoupper', fmfw_lines( $_POST['ac_geoip_cn'] ?? '' ) );
    foreach ( $geoCountries as $cc ) {
        if (! preg_match( '/^[A-Z]{2}$/', $cc ) ) {
            $messages[] = 'Country codes must be two letters, for example US or CA.';
            break;
        }
    }

    // Rate limiting.
    $rlConn = (int) ( $_POST['ac_rl_conn'] ?? 10 );
    $rlIntv = (int) ( $_POST['ac_rl_intv'] ?? 5 );
    $rlTime = (int) ( $_POST['ac_rl_time'] ?? 30 );
    if ( $rlConn < 1 || $rlConn > 9999 || $rlIntv < 1 || $rlIntv > 86400 || $rlTime < 1 || $rlTime > 9999 ) {
        $messages[] = 'Rate limit values are out of range.';
    }

    // User input lists.
    $allowInput = fmfw_lines( $_POST['ac_allow_input'] ?? '' );
    $blockInput = fmfw_lines( $_POST['ac_bl_input'] ?? '' );
    foreach ( array_merge( $allowInput, $blockInput ) as $spec ) {
        if (! preg_match( '/^(GET|POST|COOKIE):.+$/', $spec ) ) {
            $messages[] = 'Input entries must look like GET:name, POST:name or COOKIE:name.';
            break;
        }
    }

    if ( empty( $messages ) ) {
        $res = fmfw_save_admin_whitelist( $whitelist );
        if ( $res ) {
            $messages[] = $res;
        }
    }
    if ( empty( $messages ) ) {
        $nfw_options['admin_wl'] = empty( $whitelist ) ? 0 : 1;
        $nfw_options['ac_ip'] = $acIp;
        $nfw_options['ac_ip_var'] = $acIpVar;
        $nfw_options['ac_scan_loopback'] = empty( $_POST['ac_scan_loopback'] ) ? 0 : 1;
        $nfw_options['ac_method'] = implode( '', $selectedMethods );
        $nfw_options['ac_geoip'] = empty( $_POST['ac_geoip'] ) ? 0 : 1;
        $nfw_options['ac_geoip_var'] = $geoVar;
        $nfw_options['ac_geoip_cn'] = implode( "\n", $geoCountries );
        $nfw_options['ac_geoip_log'] = empty( $_POST['ac_geoip_log'] ) ? 0 : 1;
        $nfw_options['ac_allow_ip_list'] = implode( "\n", $allowIps );
        $nfw_options['ac_block_ip_list'] = implode( "\n", $blockIps );
        $nfw_options['ac_allow_ip_log'] = empty( $_POST['ac_allow_ip_log'] ) ? 0 : 1;
        $nfw_options['ac_block_ip_log'] = empty( $_POST['ac_block_ip_log'] ) ? 0 : 1;
        $nfw_options['ac_rl_on'] = empty( $_POST['ac_rl_on'] ) ? 0 : 1;
        $nfw_options['ac_rl_conn'] = $rlConn;
        $nfw_options['ac_rl_intv'] = $rlIntv;
        $nfw_options['ac_rl_time'] = $rlTime;
        $nfw_options['ac_rl_log'] = empty( $_POST['ac_rl_log'] ) ? 0 : 1;
        $nfw_options['ac_wl_url_list'] = implode( "\n", fmfw_lines( $_POST['ac_wl_url_list'] ?? '' ) );
        $nfw_options['ac_bl_url_list'] = implode( "\n", fmfw_lines( $_POST['ac_bl_url_list'] ?? '' ) );
        $nfw_options['ac_wl_url_log'] = empty( $_POST['ac_wl_url_log'] ) ? 0 : 1;
        $nfw_options['ac_bl_url_log'] = empty( $_POST['ac_bl_url_log'] ) ? 0 : 1;
        $nfw_options['ac_bl_bot'] = implode( "\n", fmfw_lines( $_POST['ac_bl_bot'] ?? '', true ) );
        $nfw_options['ac_bl_bot_log'] = empty( $_POST['ac_bl_bot_log'] ) ? 0 : 1;
        $nfw_options['ac_allow_input'] = implode( "\n", $allowInput );
        $nfw_options['ac_bl_input'] = implode( "\n", $blockInput );
        $nfw_options['ac_bl_input_log'] = empty( $_POST['ac_bl_input_log'] ) ? 0 : 1;
        $res = fmfw_save_options( $nfw_options );
        if ( $res ) {
            $messages[] = $res;
        } else {
            $ok_msg = 'Access Control changes were saved.';
        }
    }
    if ( $messages ) {
        $err_msg = implode( '<br />', $messages );
    }
}

$whitelist = fmfw_load_admin_whitelist();
$currentIp = fmfw_current_ip();
$currentWhitelisted = false;
foreach ( $whitelist as $entry ) {
    if ( function_exists( 'nfw_fm_ip_matches' ) && nfw_fm_ip_matches( $currentIp, $entry ) ) {
        $currentWhitelisted = true;
        break;
    }
}
$v = function ( $key, $default = '' ) use ( $nfw_options ) {
    return htmlspecialchars( (string) ( $nfw_options[ $key ] ?? $default ), ENT_QUOTES, 'UTF-8' );
};
$methodsOn = str_split( (string) ( $nfw_options['ac_method'] ?? 'GETPOSTHEADPUTDELETEPATCH' ) );

html_header();
?>
<div class="col-sm-12 text-left">
    <h3><?php echo _('Firewall > Access Control'); ?></h3>
    <br />
    <?php if ( $err_msg ) { ?>
        <div class="alert alert-danger text-left"><?php echo $err_msg; ?></div>
    <?php } elseif ( $ok_msg ) { ?>
        <div class="alert alert-success text-left"><?php echo htmlspecialchars( $ok_msg ); ?></div>
    <?php } ?>

    <form method="post">
        <h4><?php echo _('Administrator IP whitelist'); ?></h4>
        <table width="100%" class="table table-nf">
            <tr>
                <td class="f-left"><?php echo _('Whitelisted administrator IPs'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right">
                    <textarea name="admin_whitelist" rows="5" class="form-control" autocomplete="off" spellcheck="false"><?php echo htmlspecialchars( implode( "\n", $whitelist ), ENT_QUOTES, 'UTF-8' ); ?></textarea>
                    <p><i class="description"><?php echo _('One IP address or CIDR range per line (IPv4 or IPv6). These addresses bypass every firewall check, including the FM CMS dashboard.'); ?></i></p>
                    <p>
                        <button class="btn btn-sm btn-default" type="submit" name="add_current_ip" value="1"><?php echo _('Add my current IP'); ?></button>
                        <code><?php echo htmlspecialchars( $currentIp, ENT_QUOTES, 'UTF-8' ); ?></code>
                        &nbsp;<?php echo $currentWhitelisted ? '<span class="text-success">Whitelisted</span>' : '<span class="text-danger">Not whitelisted</span>'; ?>
                    </p>
                </td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Administrator session bypass'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><i class="description"><?php echo _('An active FM CMS administrator login also receives a signed bypass cookie for /admin/ and /firewall/. It lets the dashboard load if the administrator IP changes after login.'); ?></i></td>
            </tr>
        </table>

        <h4><?php echo _('General'); ?></h4>
        <table width="100%" class="table table-nf">
            <tr>
                <td class="f-left"><?php echo _('Retrieve visitor IP address from'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right">
                    <label><input type="radio" name="ac_ip" value="1" <?php echo ( (int) ( $nfw_options['ac_ip'] ?? 1 ) === 1 ) ? 'checked' : ''; ?> /> REMOTE_ADDR</label><br />
                    <label><input type="radio" name="ac_ip" value="2" <?php echo ( (int) ( $nfw_options['ac_ip'] ?? 1 ) === 2 ) ? 'checked' : ''; ?> /> Server variable</label>
                    <input class="form-control" type="text" name="ac_ip_var" value="<?php echo $v( 'ac_ip_var', 'HTTP_CF_CONNECTING_IP' ); ?>" placeholder="HTTP_CF_CONNECTING_IP" style="display:inline;max-width:260px;" />
                </td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Scan traffic from localhost and private IP address spaces'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><input type="checkbox" name="ac_scan_loopback" value="1" <?php echo ! empty( $nfw_options['ac_scan_loopback'] ) ? 'checked' : ''; ?> /></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Apply access control to these HTTP methods'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right">
                    <?php foreach ( [ 'GET', 'POST', 'HEAD', 'PUT', 'DELETE', 'PATCH' ] as $method ) { ?>
                        <label style="display:inline-block;margin-right:12px;"><input type="checkbox" name="ac_method[<?php echo $method; ?>]" value="1" <?php echo in_array( $method, $methodsOn, true ) ? 'checked' : ''; ?> /> <?php echo $method; ?></label>
                    <?php } ?>
                </td>
            </tr>
        </table>

        <h4><?php echo _('IP Access Control'); ?></h4>
        <table width="100%" class="table table-nf">
            <tr>
                <td class="f-left"><?php echo _('Always allow these IPs (one per line)'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><textarea name="ac_allow_ip_list" rows="4" class="form-control" placeholder="127.0.0.1&#10;192.168.1.0/24"><?php echo $v( 'ac_allow_ip_list' ); ?></textarea></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Write allowed IP events to the log'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><input type="checkbox" name="ac_allow_ip_log" value="1" <?php echo ! empty( $nfw_options['ac_allow_ip_log'] ) ? 'checked' : ''; ?> /></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Always block these IPs (one per line)'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><textarea name="ac_block_ip_list" rows="4" class="form-control" placeholder="203.0.113.5&#10;2001:db8::/32"><?php echo $v( 'ac_block_ip_list' ); ?></textarea></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Write blocked IP events to the log'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><input type="checkbox" name="ac_block_ip_log" value="1" <?php echo ! empty( $nfw_options['ac_block_ip_log'] ) ? 'checked' : ''; ?> /></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Enable rate limiting'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><input type="checkbox" name="ac_rl_on" value="1" <?php echo ! empty( $nfw_options['ac_rl_on'] ) ? 'checked' : ''; ?> /></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Rate limit: maximum requests, time window in seconds, block time in seconds'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right">
                    <input type="number" name="ac_rl_conn" min="1" max="9999" value="<?php echo (int) ( $nfw_options['ac_rl_conn'] ?? 10 ); ?>" style="width:90px;display:inline;" />
                    <input type="number" name="ac_rl_intv" min="1" max="86400" value="<?php echo (int) ( $nfw_options['ac_rl_intv'] ?? 5 ); ?>" style="width:90px;display:inline;" />
                    <input type="number" name="ac_rl_time" min="1" max="9999" value="<?php echo (int) ( $nfw_options['ac_rl_time'] ?? 30 ); ?>" style="width:90px;display:inline;" />
                </td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Write rate limit events to the log'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><input type="checkbox" name="ac_rl_log" value="1" <?php echo ! empty( $nfw_options['ac_rl_log'] ) ? 'checked' : ''; ?> /></td>
            </tr>
        </table>

        <h4><?php echo _('Geolocation Access Control'); ?></h4>
        <table width="100%" class="table table-nf">
            <tr>
                <td class="f-left"><?php echo _('Enable Geolocation'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><input type="checkbox" name="ac_geoip" value="1" <?php echo ! empty( $nfw_options['ac_geoip'] ) ? 'checked' : ''; ?> /></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Country code server variable'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right">
                    <input class="form-control" type="text" name="ac_geoip_var" value="<?php echo $v( 'ac_geoip_var', 'HTTP_CF_IPCOUNTRY' ); ?>" />
                    <p><i class="description"><?php echo _('Default is HTTP_CF_IPCOUNTRY from Cloudflare. You can also set another trusted server variable, for example GEOIP_COUNTRY_CODE.'); ?></i></p>
                </td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Block these country codes (one two-letter code per line)'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><textarea name="ac_geoip_cn" rows="4" class="form-control" placeholder="RU&#10;CN"><?php echo $v( 'ac_geoip_cn' ); ?></textarea></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Write blocked country events to the log'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><input type="checkbox" name="ac_geoip_log" value="1" <?php echo ! empty( $nfw_options['ac_geoip_log'] ) ? 'checked' : ''; ?> /></td>
            </tr>
        </table>

        <h4><?php echo _('URL Access Control'); ?></h4>
        <table width="100%" class="table table-nf">
            <tr>
                <td class="f-left"><?php echo _('Allow access to URLs containing (one per line)'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><textarea name="ac_wl_url_list" rows="4" class="form-control" placeholder="/contact.php"><?php echo $v( 'ac_wl_url_list' ); ?></textarea></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Write allowed URL events to the log'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><input type="checkbox" name="ac_wl_url_log" value="1" <?php echo ! empty( $nfw_options['ac_wl_url_log'] ) ? 'checked' : ''; ?> /></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Block access to URLs containing (one per line)'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><textarea name="ac_bl_url_list" rows="4" class="form-control" placeholder="/private/"><?php echo $v( 'ac_bl_url_list' ); ?></textarea></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Write blocked URL events to the log'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><input type="checkbox" name="ac_bl_url_log" value="1" <?php echo ! empty( $nfw_options['ac_bl_url_log'] ) ? 'checked' : ''; ?> /></td>
            </tr>
        </table>

        <h4><?php echo _('Bot Access Control'); ?></h4>
        <table width="100%" class="table table-nf">
            <tr>
                <td class="f-left"><?php echo _('Reject user-agents containing (one per line, case-insensitive)'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><textarea name="ac_bl_bot" rows="8" class="form-control"><?php echo $v( 'ac_bl_bot', NFW_BOT_LIST ); ?></textarea></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Write blocked bot events to the log'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><input type="checkbox" name="ac_bl_bot_log" value="1" <?php echo ! empty( $nfw_options['ac_bl_bot_log'] ) ? 'checked' : ''; ?> /></td>
            </tr>
        </table>

        <h4><?php echo _('User Input Access Control'); ?></h4>
        <table width="100%" class="table table-nf">
            <tr>
                <td class="f-left"><?php echo _('Do not filter these inputs (GET:name, POST:name or COOKIE:name)'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><textarea name="ac_allow_input" rows="4" class="form-control" placeholder="POST:content"><?php echo $v( 'ac_allow_input' ); ?></textarea></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Block the request when these inputs are present'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><textarea name="ac_bl_input" rows="4" class="form-control" placeholder="GET:cmd"><?php echo $v( 'ac_bl_input' ); ?></textarea></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Write blocked input events to the log'); ?></td>
                <td class="f-center">&nbsp;</td>
                <td class="f-right"><input type="checkbox" name="ac_bl_input_log" value="1" <?php echo ! empty( $nfw_options['ac_bl_input_log'] ) ? 'checked' : ''; ?> /></td>
            </tr>
        </table>

        <input type="hidden" name="post" value="1" />
        <center><input type="submit" class="btn btn-md btn-success btn-25" value="<?php echo _('Save Changes'); ?>" /></center>
    </form>
</div>
<?php
html_footer();
// EOF
