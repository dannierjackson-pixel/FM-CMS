<?php
// +-------------------------------------------------------------------+
// | NinjaFirewall (Pro Edition) derivative - FM CMS Firewall          |
// | (c) NinTechNet - https://nintechnet.com/                          |
// | GPL v3 or later - see license.txt in this folder.                 |
// | Modified for FM CMS: local-only overview page.                    |
// +-------------------------------------------------------------------+

if (! defined( 'NFW_ENGINE_VERSION' ) ) { die( 'Forbidden' ); }
require_once __DIR__ . '/fm_helpers.php';

html_header();

if (! defined( 'NF_DISABLED' ) ) {
    is_nf_enabled();
}
$today = date( 'Y-m' );
$log_file = dirname( __DIR__ ) . '/nfwlog/firewall_' . $today . '.php';
$events = 0;
$last_event = '';
if ( is_file( $log_file ) ) {
    $rows = file( $log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
    if ( is_array( $rows ) ) {
        foreach ( $rows as $row ) {
            if ( strpos( $row, '<?php' ) === 0 || trim( $row ) === '' ) {
                continue;
            }
            $events++;
            $last_event = $row;
        }
    }
}
$whitelist = fmfw_load_admin_whitelist();
$currentIp = fmfw_current_ip();
$whitelisted = false;
foreach ( $whitelist as $entry ) {
    if ( function_exists( 'nfw_fm_ip_matches' ) && nfw_fm_ip_matches( $currentIp, $entry ) ) {
        $whitelisted = true;
        break;
    }
}
?>
<div class="col-sm-12 text-left">
    <h3><?php echo _('Summary > Overview'); ?></h3>
    <br />
    <?php if ( NF_DISABLED ) {
        $msg = ! empty( $GLOBALS['err_fw'][ NF_DISABLED ] ) ? $GLOBALS['err_fw'][ NF_DISABLED ] : 'Unknown error #' . NF_DISABLED;
        ?>
        <div class="alert alert-danger text-left">
            <strong><?php echo _('Firewall is not active for this request.'); ?></strong><br />
            <?php echo htmlspecialchars( strip_tags( $msg ) ); ?><br />
            Use the Firewall page in the FM CMS admin Dashboard to install the .htaccess or .user.ini loader.
        </div>
    <?php } else { ?>
        <div class="alert alert-success text-left"><strong><?php echo _('Firewall is enabled and working.'); ?></strong></div>
    <?php } ?>

    <table width="100%" class="table table-nf">
        <tr>
            <td class="f-left"><?php echo _('Edition'); ?></td>
            <td class="f-right"><?php echo htmlspecialchars( NFW_EDITION_LABEL ); ?> (based on NinjaFirewall <?php echo htmlspecialchars( NFW_ENGINE_VERSION ); ?>)</td>
        </tr>
        <tr>
            <td class="f-left"><?php echo _('Rules version'); ?></td>
            <td class="f-right"><?php echo htmlspecialchars( NFW_RULES_VERSION ); ?></td>
        </tr>
        <tr>
            <td class="f-left"><?php echo _('License'); ?></td>
            <td class="f-right">GNU GPL v3 or later. All features unlocked. <a href="?mid=21&amp;token=<?php echo htmlspecialchars( $_REQUEST['token'], ENT_QUOTES, 'UTF-8' ); ?>">View license</a></td>
        </tr>
        <tr>
            <td class="f-left"><?php echo _('Administrator IP'); ?></td>
            <td class="f-right"><code><?php echo htmlspecialchars( $currentIp, ENT_QUOTES, 'UTF-8' ); ?></code> &mdash; <?php echo $whitelisted ? 'whitelisted' : 'not whitelisted'; ?></td>
        </tr>
        <tr>
            <td class="f-left"><?php echo _('Whitelisted administrator entries'); ?></td>
            <td class="f-right"><?php echo count( $whitelist ); ?></td>
        </tr>
        <tr>
            <td class="f-left"><?php echo _('Firewall log events this month'); ?></td>
            <td class="f-right"><?php echo (int) $events; ?></td>
        </tr>
        <tr>
            <td class="f-left"><?php echo _('Access Control'); ?></td>
            <td class="f-right"><?php echo ! empty( $nfw_options['ac_allow_ip_list'] ) || ! empty( $nfw_options['ac_block_ip_list'] ) || ! empty( $nfw_options['ac_bl_url_list'] ) || ! empty( $nfw_options['ac_bl_bot'] ) ? 'Configured' : 'Defaults'; ?></td>
        </tr>
        <tr>
            <td class="f-left"><?php echo _('File Guard / Web Filter / Live Log'); ?></td>
            <td class="f-right"><?php echo ! empty( $nfw_options['fg_enable'] ) ? 'File Guard on' : 'File Guard off'; ?>, <?php echo ! empty( $nfw_options['wf_enable'] ) ? 'Web Filter on' : 'Web Filter off'; ?>, <?php echo ! empty( $nfw_options['live_enable'] ) ? 'Live Log on' : 'Live Log off'; ?></td>
        </tr>
    </table>

    <div class="actions">
        <a class="btn btn-sm btn-default" href="?mid=32&amp;token=<?php echo htmlspecialchars( $_REQUEST['token'], ENT_QUOTES, 'UTF-8' ); ?>">Access Control</a>
        <a class="btn btn-sm btn-default" href="?mid=33&amp;token=<?php echo htmlspecialchars( $_REQUEST['token'], ENT_QUOTES, 'UTF-8' ); ?>">File Guard</a>
        <a class="btn btn-sm btn-default" href="?mid=34&amp;token=<?php echo htmlspecialchars( $_REQUEST['token'], ENT_QUOTES, 'UTF-8' ); ?>">Web Filter</a>
        <a class="btn btn-sm btn-default" href="?mid=37&amp;token=<?php echo htmlspecialchars( $_REQUEST['token'], ENT_QUOTES, 'UTF-8' ); ?>">Live Log</a>
        <a class="btn btn-sm btn-default" href="?mid=39&amp;token=<?php echo htmlspecialchars( $_REQUEST['token'], ENT_QUOTES, 'UTF-8' ); ?>">Centralized Logging</a>
    </div>

    <?php if ( $last_event !== '' ) { ?>
        <h4 style="margin-top:24px;"><?php echo _('Latest firewall log entry'); ?></h4>
        <textarea class="form-control" rows="4" readonly style="font-family:monospace;font-size:12px;"><?php echo htmlspecialchars( $last_event, ENT_QUOTES, 'UTF-8' ); ?></textarea>
    <?php } ?>
</div>
<?php
html_footer();
// EOF
