<?php
/**
 *  Square WebPay: texts of the plugin installer (Plugin Manager).
 *
 *  copyright 2026 Progressive Robot
 *  Code is licensed under the MIT license.
 */
$sqWebPayInstallerTexts = [
    'SQ_WEBPAY_INSTALL_ERROR_VERSION' => 'Square WebPay needs Zen Cart 2.2.1 or newer. This store runs %s. Nothing was changed.',
    'SQ_WEBPAY_INSTALL_ERROR_FILES' => 'The Square WebPay plugin folder is incomplete (missing: %s). Upload the folder zc_plugins/SquareWebPay/ again. Nothing was changed.',
    'SQ_WEBPAY_INSTALL_NEXT_FRESH' => 'Square WebPay: next, open <b>Modules &gt; Payment &gt; Square WebPay</b> and click Install.',
    'SQ_WEBPAY_INSTALL_TAKEN_OVER' => 'Square WebPay: the plugin has taken over your existing Square settings, access tokens and payment records. Do not click Remove or Install in Modules &gt; Payment.',
    'SQ_WEBPAY_INSTALL_NEW_ADDRESSES' => 'Square WebPay: two addresses have changed. <b>Cron job:</b> the token refresh is now <code>php %1$s</code> (or the web cron address in README.md). <b>OAuth Redirect URL:</b> before you authorise again, set it in the Square Developer Console to <code>%2$s</code>. The stored access token keeps working until then.',
    'SQ_WEBPAY_INSTALL_FILES_REMOVED' => 'Square WebPay: %d files of the older version were deleted from the store folders.',
    'SQ_WEBPAY_INSTALL_FILES_MODIFIED' => 'Square WebPay: these files of the older version were changed by somebody, so they were left in place. Save your changes elsewhere, then delete the files:',
    'SQ_WEBPAY_INSTALL_FILES_NOT_DELETED' => 'Square WebPay: these files of the older version could not be deleted (file permissions). Delete them yourself, for example over FTP:',
    'SQ_WEBPAY_INSTALL_FILES_UNKNOWN' => 'Square WebPay: these files are in the old module folders but are not part of a release known to the installer, so they were left in place. Delete them if you do not need them:',
    'SQ_WEBPAY_INSTALL_HANDLER_LEFT' => 'Square WebPay, security: the old file <code>squareWebPay_handler.php</code> is still in the main folder of the store. <b>Delete it now.</b> With version 1.0.x, strangers could use this file to connect your store to their own Square account. The plugin refuses that, but only while it is enabled.',
    'SQ_WEBPAY_INSTALL_FILES_TRANSLATED' => 'Square WebPay: Zen Cart no longer uses these translations, because the English texts of the plugin take precedence over them. Move them into the folder of your template (for example includes/languages/french/modules/payment/YOUR_TEMPLATE/lang.square_webPay.php):',
    'SQ_WEBPAY_INSTALL_FILES_MORE' => '... and %d more',
    'SQ_WEBPAY_UNINSTALLED' => 'Square WebPay: the settings and the stored access tokens were deleted. The database table <code>%s</code> was kept, because it links your orders to their Square payments. Remove the token refresh cron job, and disconnect the application in your Square account if you no longer use it.',
];
foreach ($sqWebPayInstallerTexts as $sqWebPayKey => $sqWebPayText) {
    defined($sqWebPayKey) || define($sqWebPayKey, $sqWebPayText);
}
unset($sqWebPayInstallerTexts, $sqWebPayKey, $sqWebPayText);
