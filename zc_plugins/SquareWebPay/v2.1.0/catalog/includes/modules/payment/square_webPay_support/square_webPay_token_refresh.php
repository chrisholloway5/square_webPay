<?php
/**
 *  Square WebPay: access-token refresh, shared by the command line (zc_plugins/SquareWebPay/refresh_token.php)
 *  and the plugin's page (catalog/includes/modules/pages/square_webpay/).
 *
 *  version 2.x maintained by Progressive Robot; based on the 1.0.x module by @proseLA (copyright 2022 proseLA).
 *  Code is licensed under the MIT license.
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

/** The payment module, or null when it is not installed in Modules > Payment. */
function sqwebpay_load_module(): ?square_webPay
{
    global $languageLoader;

    if (!defined('MODULE_PAYMENT_SQ_WEBPAY_STATUS')) {
        return null;
    }
    $languageLoader->loadModuleLanguageFile('square_webPay.php', 'payment');
    require_once dirname(__DIR__) . '/square_webPay.php';
    return new square_webPay();
}

/** @return array{0: bool, 1: string} success and the result as one line of text */
function sqwebpay_refresh_token(square_webPay $module): array
{
    if (MODULE_PAYMENT_SQ_WEBPAY_STATUS !== 'True') {
        return [true, 'Square WebPay is disabled; token refresh skipped.'];
    }
    try {
        $result = $module->token_refresh_check();
    } catch (\Throwable $e) {
        error_log('Square WebPay token refresh: ' . get_class($e) . ': ' . $e->getMessage());
        $result = 'failure';
    }
    $ok = in_array($result, ['refreshed', 'not expired', 'not expiring'], true);
    return [$ok, 'Square WebPay token refresh: ' . $result . ($ok ? '' : ' (see the store logs folder)')];
}
