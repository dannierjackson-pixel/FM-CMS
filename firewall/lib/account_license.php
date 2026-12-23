<?php
// +-------------------------------------------------------------------+
// | NinjaFirewall (Pro Edition) derivative - FM CMS Firewall          |
// | (c) NinTechNet - https://nintechnet.com/                          |
// | GPL v3 or later - see license.txt in this folder.                 |
// | Modified for FM CMS: GPL license and unlocked-edition page.       |
// +-------------------------------------------------------------------+

if (! defined( 'NFW_ENGINE_VERSION' ) ) { die( 'Forbidden' ); }
$license_file = dirname( __DIR__ ) . '/license.txt';
$license_text = is_file( $license_file ) ? file_get_contents( $license_file ) : 'license.txt is missing.';

html_header();
?>
<div class="col-sm-12 text-left">
    <h3><?php echo _('Account > License'); ?></h3>
    <br />
    <h4><?php echo _('Current License'); ?></h4>
    <table width="100%" class="table table-nf">
        <tr>
            <td class="f-left"><?php echo _('Edition'); ?></td>
            <td class="f-center">&nbsp;</td>
            <td class="f-right"><?php echo htmlspecialchars( NFW_EDITION_LABEL ); ?></td>
        </tr>
        <tr>
            <td class="f-left"><?php echo _('License'); ?></td>
            <td class="f-center">&nbsp;</td>
            <td class="f-right">GNU General Public License, version 3 or later</td>
        </tr>
        <tr>
            <td class="f-left"><?php echo _('Expiration date'); ?></td>
            <td class="f-center">&nbsp;</td>
            <td class="f-right"><?php echo _('None (GPL license)'); ?></td>
        </tr>
        <tr>
            <td class="f-left"><?php echo _('Feature status'); ?></td>
            <td class="f-center">&nbsp;</td>
            <td class="f-right"><?php echo _('All features unlocked. No license key and no remote license check are required.'); ?></td>
        </tr>
    </table>

    <div class="alert alert-info text-left">
        <strong>FM CMS Firewall</strong> is a modified derivative work of NinjaFirewall 4.3.2 (Pro Edition),
        &copy; NinTechNet, licensed under the GNU GPL v3 or later.
        The full license text is kept unchanged in <code>license.txt</code> in this folder.
        See <code>NOTICE.txt</code> for the list of changes made for FM CMS.
    </div>

    <h4><?php echo _('GNU General Public License'); ?></h4>
    <textarea class="form-control" style="height:300px;" readonly><?php echo htmlspecialchars( $license_text, ENT_QUOTES, 'UTF-8' ); ?></textarea>
</div>
<?php
html_footer();
// EOF
