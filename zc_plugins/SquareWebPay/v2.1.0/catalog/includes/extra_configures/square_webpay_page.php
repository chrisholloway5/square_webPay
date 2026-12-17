<?php
/**
 *  Square WebPay: opens the plugin's page 'square_webpay' (OAuth callback and web cron).
 *
 *  copyright 2026 Progressive Robot
 *  Code is licensed under the MIT license.
 *
 *  Zen Cart loads this file on every storefront request, before it chooses the list of things to initialise.
 *
 *  1. Square sends the store owner back to the registered OAuth Redirect URL, the store's index.php, with
 *     ?code=...&state=... or ?error=...&state=...  The state created by this module starts with 'sqwebpay-', so
 *     that request, and no other, is given the page name 'square_webpay'.  (Square does not document whether a registered
 *     address may contain a query string such as ?main_page=..., and a file in the store's root folder would not
 *     belong to the plugin.)  The page itself checks the state; nothing is trusted here.
 *  2. The page uses Zen Cart's small 'webhook' start-up (includes/auto_loaders/webhook.core.php, 2.2.1 and newer)
 *     instead of the storefront's: no shopping cart, no browsing history, no visitor count, and no redirects for
 *     maintenance mode, customer login or friendly addresses.
 */

if (!defined('IS_ADMIN_FLAG') || IS_ADMIN_FLAG !== false || isset($GLOBALS['loaderPrefix']) || basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) !== 'index.php') {
    return;
}

if (!isset($_GET['main_page']) && (isset($_GET['code']) || isset($_GET['error']))
    && is_string($_GET['state'] ?? null) && str_starts_with($_GET['state'], 'sqwebpay-')) {
    $_GET['main_page'] = 'square_webpay';
}

if (($_GET['main_page'] ?? '') === 'square_webpay') {
    $GLOBALS['loaderPrefix'] = 'webhook';
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
}
