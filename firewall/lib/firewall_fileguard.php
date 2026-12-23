<?php
// +-------------------------------------------------------------------+
// | NinjaFirewall (Pro Edition) derivative - FM CMS Firewall          |
// | (c) NinTechNet - https://nintechnet.com/                          |
// | GPL v3 or later - see license.txt in this folder.                 |
// | Modified for FM CMS: working File Guard configuration.            |
// +-------------------------------------------------------------------+

if (! defined( 'NFW_ENGINE_VERSION' ) ) { die( 'Forbidden' ); }
require_once __DIR__ . '/fm_helpers.php';

$err_msg = '';
$ok_msg = '';
if (! empty( $_POST['post'] ) ) {
    $mtime = (int) ( $_POST['fg_mtime'] ?? 10 );
    if ( $mtime < 1 || $mtime > 999 ) {
        $err_msg = 'Enter a number of hours from 1 to 999.';
    } else {
        $nfw_options['fg_enable'] = empty( $_POST['fg_enable'] ) ? 0 : 1;
        $nfw_options['fg_mtime'] = $mtime;
        $nfw_options['fg_exclude'] = implode( ',', fmfw_lines( $_POST['fg_exclude'] ?? '' ) );
        $res = fmfw_save_options( $nfw_options );
        if ( $res ) {
            $err_msg = $res;
        } else {
            $ok_msg = 'File Guard changes were saved.';
        }
    }
}
html_header();
?>
<div class="col-sm-12 text-left">
    <h3><?php echo _('Monitoring > File Guard'); ?></h3>
    <br />
    <?php if ( $err_msg ) { ?><div class="alert alert-danger text-left"><?php echo htmlspecialchars( $err_msg ); ?></div><?php } ?>
    <?php if ( $ok_msg ) { ?><div class="alert alert-success text-left"><?php echo htmlspecialchars( $ok_msg ); ?></div><?php } ?>
    <form method="post">
        <table width="100%" class="table table-nf">
            <tr>
                <td width="45%" align="left"><?php echo _('Enable File Guard'); ?></td>
                <td width="55%"><input type="checkbox" name="fg_enable" value="1" <?php echo ! empty( $nfw_options['fg_enable'] ) ? 'checked' : ''; ?> /></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Alert when a PHP script was modified or created less than this many hours ago'); ?></td>
                <td class="f-right"><input class="form-control" style="width:100px;" type="number" min="1" max="999" name="fg_mtime" value="<?php echo (int) ( $nfw_options['fg_mtime'] ?? 10 ); ?>" /></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Exclude these files or folders (comma-separated, optional)'); ?></td>
                <td class="f-right">
                    <input class="form-control" type="text" name="fg_exclude" value="<?php echo htmlspecialchars( (string) ( $nfw_options['fg_exclude'] ?? '' ), ENT_QUOTES, 'UTF-8' ); ?>" placeholder="/cache/,/uploads/" />
                    <p><i class="description"><?php echo _('Full or partial case-sensitive strings. The firewall folder is always excluded.'); ?></i></p>
                </td>
            </tr>
        </table>
        <p><i class="description"><?php echo _('File Guard writes an alert to the firewall log and sends an email alert (at most once per hour per script). It does not block the request.'); ?></i></p>
        <input type="hidden" name="post" value="1" />
        <center><input type="submit" class="btn btn-md btn-success btn-25" value="<?php echo _('Save Changes'); ?>" /></center>
    </form>
</div>
<?php
html_footer();
// EOF
