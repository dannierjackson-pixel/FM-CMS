<?php
// +-------------------------------------------------------------------+
// | NinjaFirewall (Pro Edition) derivative - FM CMS Firewall          |
// | (c) NinTechNet - https://nintechnet.com/                          |
// | GPL v3 or later - see license.txt in this folder.                 |
// | Modified for FM CMS: automatic vendor license/update calls off.   |
// +-------------------------------------------------------------------+

if (! defined( 'NFW_ENGINE_VERSION' ) ) { die( 'Forbidden' ); }

html_header();
?>
<div class="col-sm-12 text-left">
    <h3><?php echo _('Account > Updates'); ?></h3>
    <br />
    <div class="alert alert-info text-left">
        This is the FM CMS Firewall full GPL build based on NinjaFirewall <?php echo htmlspecialchars( NFW_ENGINE_VERSION ); ?>.
        Automatic vendor update and license checks are disabled in this derivative, so this page does not contact any external server.
    </div>
    <table width="100%" class="table table-nf">
        <tr>
            <td class="f-left"><?php echo _('Firewall engine'); ?></td>
            <td class="f-right"><?php echo htmlspecialchars( NFW_ENGINE_VERSION ); ?></td>
        </tr>
        <tr>
            <td class="f-left"><?php echo _('Security rules'); ?></td>
            <td class="f-right"><?php echo htmlspecialchars( NFW_RULES_VERSION ); ?></td>
        </tr>
        <tr>
            <td class="f-left"><?php echo _('Edition'); ?></td>
            <td class="f-right"><?php echo htmlspecialchars( NFW_EDITION_LABEL ); ?></td>
        </tr>
        <tr>
            <td class="f-left"><?php echo _('Update method'); ?></td>
            <td class="f-right"><?php echo _('Replace the firewall folder while keeping conf/options.php, conf/admin-whitelist.php and license.txt.'); ?></td>
        </tr>
    </table>
    <p><i class="description"><?php echo _('The original copyright and GPL v3 notices remain in license.txt and NOTICE.txt in the firewall folder.'); ?></i></p>
</div>
<?php
html_footer();
// EOF
