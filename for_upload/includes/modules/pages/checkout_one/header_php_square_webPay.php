<?php
/**
 *  copyright 2026 Progressive Robot
 *
 *  Code is licensed under the MIT license.
 *
 *  Square WebPay: guard for stores without One Page Checkout.
 *
 *  Zen Cart treats every folder in includes/modules/pages/ as a page. Without One Page Checkout, this
 *  folder only holds the module's own files, and index.php?main_page=checkout_one would stop with a
 *  PHP error because there is no template for it. In that case the visitor is sent to the same page as for
 *  any other unknown address. With One Page Checkout (its header_php.php is here or in an enabled
 *  zc_plugins plugin) this file does nothing.
 *
 *  12/2026  project: square_webPay v2.0 file: header_php_square_webPay.php
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

$sqWebPayHasPage = false;
foreach (\Zencart\PageLoader\PageLoader::getInstance()->listModulePagesFiles('header_php', '.php') as $sqWebPayHeaderFile) {
    if (basename($sqWebPayHeaderFile) === 'header_php.php') {
        $sqWebPayHasPage = true;
        break;
    }
}
if (!$sqWebPayHasPage) {
    zen_redirect(zen_href_link(in_array(MISSING_PAGE_CHECK, ['On', 'true'], true) ? FILENAME_DEFAULT : FILENAME_PAGE_NOT_FOUND));
}
unset($sqWebPayHasPage, $sqWebPayHeaderFile);
