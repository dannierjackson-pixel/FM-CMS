<?php
// +-------------------------------------------------------------------+
// | NinjaFirewall (Pro Edition) derivative - FM CMS Firewall          |
// | (c) NinTechNet - https://nintechnet.com/                          |
// | GPL v3 or later - see license.txt in this folder.                 |
// | Modified for FM CMS: working Centralized Logging page and fetch.  |
// +-------------------------------------------------------------------+

if (! defined( 'NFW_ENGINE_VERSION' ) ) { die( 'Forbidden' ); }
require_once __DIR__ . '/fm_helpers.php';

$err_msg = '';
$ok_msg = '';
$fetch_output = '';

if (! empty( $_POST['post'] ) ) {
    $enable = empty( $_POST['clogs_enable'] ) ? 0 : 1;
    $postedSecret = trim( (string) ( $_POST['clogs_seckey'] ?? '' ) );
    $existingSecret = (string) ( $nfw_options['clogs_seckey'] ?? '' );
    // Keep the saved secret when the masked field is left blank.
    $secret = ( $postedSecret === '' && $enable && $existingSecret !== '' ) ? $existingSecret : $postedSecret;
    $serverIp = trim( (string) ( $_POST['clogs_server_ip'] ?? '*' ) );
    $urls = fmfw_lines( $_POST['clogs_remote_urls'] ?? '' );
    $errors = [];

    if ( $enable ) {
        if ( strlen( $secret ) < 30 || strlen( $secret ) > 100 || ! preg_match( '/^[\x20-\x7e]+$/', $secret ) ) {
            $errors[] = 'The secret key must be 30 to 100 printable ASCII characters.';
        }
        if ( $serverIp !== '*' && ! filter_var( $serverIp, FILTER_VALIDATE_IP ) ) {
            $errors[] = 'The server IP address must be a valid IPv4/IPv6 address or an asterisk (*).';
        }
    }
    foreach ( $urls as $url ) {
        if (! preg_match( '~^https?://~i', $url ) || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
            $errors[] = 'Remote URL is invalid: ' . htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
        }
    }
    if ( $errors ) {
        $err_msg = implode( '<br />', $errors );
    } else {
        $nfw_options['clogs_enable'] = $enable;
        $nfw_options['clogs_seckey'] = $secret;
        $nfw_options['clogs_server_ip'] = $serverIp;
        $nfw_options['clogs_remote_urls'] = implode( "\n", $urls );
        $nfw_options['clogs_pubkey'] = ( $enable && $secret !== '' ) ? sha1( $secret ) . ':' . $serverIp : '';
        $res = fmfw_save_options( $nfw_options );
        if ( $res ) {
            $err_msg = $res;
        } else {
            $ok_msg = 'Centralized Logging options were saved.';
        }
    }
}

// Fetch logs from remote installations.
if (! empty( $_POST['fetch_logs'] ) && empty( $err_msg ) && function_exists( 'curl_init' ) ) {
    $secret = (string) ( $nfw_options['clogs_seckey'] ?? '' );
    $urls = fmfw_lines( $nfw_options['clogs_remote_urls'] ?? '' );
    if ( empty( $nfw_options['clogs_enable'] ) || $secret === '' ) {
        $err_msg = 'Enable Centralized Logging and save a secret key first.';
    } elseif ( empty( $urls ) ) {
        $err_msg = 'Add at least one remote website URL first.';
    } else {
        $chunks = [];
        foreach ( $urls as $url ) {
            $ch = curl_init( $url );
            curl_setopt( $ch, CURLOPT_POST, true );
            curl_setopt( $ch, CURLOPT_POSTFIELDS, 'clogs_req=' . urlencode( $secret ) );
            curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
            curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 10 );
            curl_setopt( $ch, CURLOPT_TIMEOUT, 30 );
            curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, 2 );
            curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, true );
            $body = curl_exec( $ch );
            $code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
            $error = curl_error( $ch );
            if ( PHP_VERSION_ID < 80500 ) {
                curl_close( $ch );
            }
            $header = "===== " . $url . " (HTTP " . $code . ") =====\n";
            if ( $body === false ) {
                $chunks[] = $header . 'Connection error: ' . $error;
                continue;
            }
            if ( strpos( $body, '0:~*~:' ) === 0 ) {
                $decoded = json_decode( base64_decode( substr( $body, 7 ) ), true );
                if ( is_array( $decoded ) ) {
                    $lines = [];
                    foreach ( $decoded as $line ) {
                        if ( is_string( $line ) && strpos( $line, '<?php' ) !== 0 ) {
                            $lines[] = $line;
                        }
                    }
                    $chunks[] = $header . ( $lines ? implode( "\n", $lines ) : '(no entries)' );
                } else {
                    $chunks[] = $header . 'Invalid log payload.';
                }
            } elseif ( $body === '1:' ) {
                $chunks[] = $header . 'No log for the current month on the remote site.';
            } elseif ( $body === '2:' ) {
                $chunks[] = $header . 'The remote site could not read its log file.';
            } else {
                $chunks[] = $header . trim( $body );
            }
        }
        $fetch_output = implode( "\n\n", $chunks );
    }
}

$pubkey = (string) ( $nfw_options['clogs_pubkey'] ?? '' );
$remote_fetch = ! empty( $_POST['fetch_logs'] );

html_header();
?>
<div class="col-sm-12 text-left">
    <h3><?php echo _('Logs > Centralized Logging'); ?></h3>
    <br />
    <?php if ( $err_msg ) { ?><div class="alert alert-danger text-left"><?php echo htmlspecialchars( $err_msg ); ?></div><?php } ?>
    <?php if ( $ok_msg ) { ?><div class="alert alert-success text-left"><?php echo htmlspecialchars( $ok_msg ); ?></div><?php } ?>

    <form method="post">
        <table width="100%" class="table table-nf">
            <tr>
                <td width="45%" align="left"><?php echo _('Enable Centralized Logging'); ?></td>
                <td width="55%"><input type="checkbox" name="clogs_enable" value="1" <?php echo ! empty( $nfw_options['clogs_enable'] ) ? 'checked' : ''; ?> /></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Secret key (30 to 100 printable ASCII characters)'); ?></td>
                <td class="f-right">
                    <input class="form-control" type="password" name="clogs_seckey" maxlength="100" autocomplete="new-password" value="" placeholder="<?php echo ! empty( $nfw_options['clogs_seckey'] ) ? 'Saved key is hidden. Leave blank to keep it.' : 'Enter a secret key'; ?>" />
                    <p><i class="description"><?php echo _('This key is shared only with the remote sites through your public key hash. Keep it secret. The saved key is not shown. Leave this field blank to keep the current key, or enter a new key to replace it.'); ?></i></p>
                </td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('This server IP address (or * for no IP limit)'); ?></td>
                <td class="f-right"><input class="form-control" type="text" name="clogs_server_ip" value="<?php echo htmlspecialchars( (string) ( $nfw_options['clogs_server_ip'] ?? '*' ), ENT_QUOTES, 'UTF-8' ); ?>" placeholder="* or 1.2.3.4" /></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Your public key'); ?></td>
                <td class="f-right">
                    <input class="form-control" type="text" readonly value="<?php echo htmlspecialchars( $pubkey, ENT_QUOTES, 'UTF-8' ); ?>" />
                    <p><i class="description"><?php echo _('Add this public key to each remote firewall (Logs > Firewall Log > Centralized Logging) so this server can read its logs.'); ?></i></p>
                </td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Remote websites URL (one per line, including http:// or https://)'); ?></td>
                <td class="f-right">
                    <textarea name="clogs_remote_urls" rows="6" class="form-control" placeholder="https://example.org/firewall/index.php"><?php echo htmlspecialchars( (string) ( $nfw_options['clogs_remote_urls'] ?? '' ), ENT_QUOTES, 'UTF-8' ); ?></textarea>
                    <p><i class="description"><?php echo _('Use each remote site firewall index.php or any PHP page on that site. The remote firewall must allow this server IP and store your public key above.'); ?></i></p>
                </td>
            </tr>
        </table>
        <input type="hidden" name="post" value="1" />
        <center>
            <button type="submit" class="btn btn-md btn-success btn-25" name="save_clogs" value="1"><?php echo _('Save Changes'); ?></button>
            &nbsp;&nbsp;
            <button type="submit" class="btn btn-md btn-info btn-25" name="fetch_logs" value="1"><?php echo _('Fetch Remote Logs'); ?></button>
        </center>
    </form>

    <?php if ( $fetch_output !== '' ) { ?>
        <h4 style="margin-top:24px;"><?php echo _('Remote Logs'); ?></h4>
        <textarea readonly class="form-control" style="width:100%;height:420px;font-family:monospace;font-size:13px;" wrap="off"><?php echo htmlspecialchars( $fetch_output, ENT_QUOTES, 'UTF-8' ); ?></textarea>
    <?php } ?>
</div>
<?php
html_footer();
// EOF
