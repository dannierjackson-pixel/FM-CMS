<?php
// +-------------------------------------------------------------------+
// | NinjaFirewall (Pro Edition) derivative - FM CMS Firewall          |
// | (c) NinTechNet - https://nintechnet.com/                          |
// | GPL v3 or later - see license.txt in this folder.                 |
// | Modified for FM CMS: working Web Filter configuration.            |
// +-------------------------------------------------------------------+

if (! defined( 'NFW_ENGINE_VERSION' ) ) { die( 'Forbidden' ); }
require_once __DIR__ . '/fm_helpers.php';

$err_msg = '';
$ok_msg = '';
if (! empty( $_POST['post'] ) ) {
    $keywords = fmfw_lines( $_POST['wf_keywords'] ?? '' );
    $errors = [];
    foreach ( $keywords as $keyword ) {
        if ( strlen( $keyword ) < 4 || strlen( $keyword ) > 150 || strpos( $keyword, '|' ) !== false ) {
            $errors[] = 'Keywords must be 4 to 150 characters and must not include the | character.';
            break;
        }
    }
    $enable = empty( $_POST['wf_enable'] ) ? 0 : 1;
    if ( $enable && empty( $keywords ) ) {
        $errors[] = 'Enter at least one keyword or disable the Web Filter.';
    }
    if ( $errors ) {
        $err_msg = implode( '<br />', $errors );
    } else {
        $nfw_options['wf_enable'] = $enable;
        $nfw_options['wf_keywords'] = implode( "\n", $keywords );
        $nfw_options['wf_case'] = empty( $_POST['wf_case'] ) ? 0 : 1;
        $nfw_options['wf_alert'] = max( 5, (int) ( $_POST['wf_alert'] ?? 30 ) );
        $nfw_options['wf_attach'] = empty( $_POST['wf_attach'] ) ? 0 : 1;
        $res = fmfw_save_options( $nfw_options );
        if ( $res ) {
            $err_msg = $res;
        } else {
            $ok_msg = 'Web Filter changes were saved.';
        }
    }
}
html_header();
?>
<div class="col-sm-12 text-left">
    <h3><?php echo _('Monitoring > Web Filter'); ?></h3>
    <br />
    <?php if ( $err_msg ) { ?><div class="alert alert-danger text-left"><?php echo $err_msg; ?></div><?php } ?>
    <?php if ( $ok_msg ) { ?><div class="alert alert-success text-left"><?php echo htmlspecialchars( $ok_msg ); ?></div><?php } ?>
    <form method="post">
        <table width="100%" class="table table-nf">
            <tr>
                <td width="45%" align="left"><?php echo _('Enable Web Filter'); ?></td>
                <td width="55%"><input type="checkbox" name="wf_enable" value="1" <?php echo ! empty( $nfw_options['wf_enable'] ) ? 'checked' : ''; ?> /></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Search HTML output for these keywords (one per line)'); ?></td>
                <td class="f-right">
                    <textarea name="wf_keywords" rows="8" class="form-control" placeholder="keyword one&#10;keyword two"><?php echo htmlspecialchars( (string) ( $nfw_options['wf_keywords'] ?? '' ), ENT_QUOTES, 'UTF-8' ); ?></textarea>
                    <p><i class="description"><?php echo _('Each keyword must be 4 to 150 characters. The vertical bar character is not allowed.'); ?></i></p>
                </td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Case-sensitive search'); ?></td>
                <td class="f-right"><input type="checkbox" name="wf_case" value="1" <?php echo ! empty( $nfw_options['wf_case'] ) ? 'checked' : ''; ?> /></td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Email alert interval'); ?></td>
                <td class="f-right">
                    <?php $alert = (int) ( $nfw_options['wf_alert'] ?? 30 ); ?>
                    <select name="wf_alert" class="form-control" style="max-width:220px;">
                        <?php foreach ( [ 5 => '5 minutes', 15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour', 180 => '3 hours', 360 => '6 hours', 720 => '12 hours', 1440 => '24 hours' ] as $mins => $label ) { ?>
                            <option value="<?php echo $mins; ?>" <?php echo $alert === $mins ? 'selected' : ''; ?>><?php echo htmlspecialchars( $label ); ?></option>
                        <?php } ?>
                    </select>
                </td>
            </tr>
            <tr>
                <td class="f-left"><?php echo _('Attach the first 5000 bytes of the page output to the email alert'); ?></td>
                <td class="f-right"><input type="checkbox" name="wf_attach" value="1" <?php echo ! empty( $nfw_options['wf_attach'] ) ? 'checked' : ''; ?> /></td>
            </tr>
        </table>
        <p><i class="description"><?php echo _('Web Filter writes a log entry and sends an email alert. It does not block the page.'); ?></i></p>
        <input type="hidden" name="post" value="1" />
        <center><input type="submit" class="btn btn-md btn-success btn-25" value="<?php echo _('Save Changes'); ?>" /></center>
    </form>
</div>
<?php
html_footer();
// EOF
