<?php
// +-------------------------------------------------------------------+
// | NinjaFirewall (Pro Edition) derivative - FM CMS Firewall          |
// | (c) NinTechNet - https://nintechnet.com/                          |
// | GPL v3 or later - see license.txt in this folder.                 |
// | Modified for FM CMS: working Live Log page and request logger.    |
// +-------------------------------------------------------------------+

if (! defined( 'NFW_ENGINE_VERSION' ) ) { die( 'Forbidden' ); }
require_once __DIR__ . '/fm_helpers.php';

$err_msg = '';
$ok_msg = '';
$live_file = dirname( __DIR__ ) . '/nfwlog/live.php';

if (! empty( $_POST['post'] ) ) {
    $refresh = (int) ( $_POST['live_refresh'] ?? 5 );
    if (! in_array( $refresh, [ 5, 10, 20, 45 ], true ) ) {
        $refresh = 5;
    }
    if (! empty( $_POST['clear_live'] ) ) {
        @file_put_contents( $live_file, "<?php exit; ?>\n", LOCK_EX );
        $ok_msg = 'Live Log was cleared.';
    } else {
        $nfw_options['live_enable'] = empty( $_POST['live_enable'] ) ? 0 : 1;
        $nfw_options['live_refresh'] = $refresh;
        $res = fmfw_save_options( $nfw_options );
        if ( $res ) {
            $err_msg = $res;
        } else {
            $ok_msg = 'Live Log options were saved.';
        }
    }
}

$enabled = ! empty( $nfw_options['live_enable'] );
$refresh = (int) ( $nfw_options['live_refresh'] ?? 5 );
if (! in_array( $refresh, [ 5, 10, 20, 45 ], true ) ) {
    $refresh = 5;
}
$lines = [];
if ( is_file( $live_file ) ) {
    $raw = file( $live_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
    if ( is_array( $raw ) ) {
        foreach ( $raw as $line ) {
            if ( strpos( $line, '<?php' ) === 0 ) {
                continue;
            }
            $lines[] = $line;
        }
    }
}
$lines = array_slice( $lines, -250 );

html_header();
?>
<div class="col-sm-12 text-left">
    <h3><?php echo _('Logs > Live Log'); ?></h3>
    <br />
    <?php if ( $err_msg ) { ?><div class="alert alert-danger text-left"><?php echo htmlspecialchars( $err_msg ); ?></div><?php } ?>
    <?php if ( $ok_msg ) { ?><div class="alert alert-success text-left"><?php echo htmlspecialchars( $ok_msg ); ?></div><?php } ?>
    <p><i class="description"><?php echo _('Live Log shows new requests in real time. Requests from the whitelisted administrator are not shown.'); ?></i></p>

    <textarea readonly class="form-control" style="background-color:#ffffff;width:95%;height:450px;font-family:monospace;font-size:13px;" wrap="off"><?php
        if ( $enabled ) {
            echo $lines ? htmlspecialchars( implode( "\n", $lines ), ENT_QUOTES, 'UTF-8' ) : 'No traffic yet, please wait...';
        } else {
            echo 'Live Log is disabled. Enable it below and save.';
        }
    ?></textarea>

    <form method="post" style="margin-top:20px;">
        <table width="100%" class="table table-nf">
            <tr>
                <td width="45%" align="left"><?php echo _('Enable Live Log'); ?></td>
                <td width="55%"><input type="checkbox" name="live_enable" value="1" <?php echo $enabled ? 'checked' : ''; ?> /></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Refresh rate'); ?></td>
                <td class="f-right">
                    <select name="live_refresh" class="form-control" style="max-width:180px;">
                        <?php foreach ( [ 5, 10, 20, 45 ] as $sec ) { ?>
                            <option value="<?php echo $sec; ?>" <?php echo $refresh === $sec ? 'selected' : ''; ?>><?php echo $sec; ?> seconds</option>
                        <?php } ?>
                    </select>
                </td>
            </tr>
        </table>
        <input type="hidden" name="post" value="1" />
        <center>
            <button type="submit" class="btn btn-md btn-success btn-25" name="save_live" value="1"><?php echo _('Save Options'); ?></button>
            &nbsp;&nbsp;
            <button type="submit" class="btn btn-md btn-default btn-25" name="clear_live" value="1" onclick="return confirm('Clear the Live Log?');"><?php echo _('Clear screen'); ?></button>
        </center>
    </form>
</div>
<?php if ( $enabled ) { ?>
<script>
setTimeout(function () { window.location.reload(); }, <?php echo (int) $refresh * 1000; ?>);
</script>
<?php } ?>
<?php
html_footer();
// EOF
