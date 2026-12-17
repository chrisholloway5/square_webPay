<?php
/**
 *  developed, copyrighted and brought to you by @proseLA (github)
 *  https://mxworks.cc
 *  copyright 2022 proseLA
 *  version 2.x maintained by Progressive Robot
 *
 *  some portions of code may be copyrighted and licensed by www.zen-cart.com
 *
 *  Code is licensed under the MIT license.
 *
 *  Page 'square_webpay' of the Square WebPay plugin: OAuth callback and web cron.  It always ends here, without
 *  the store's template.
 *
 *  1. OAuth callback.  The Redirect URL in the Square Developer Console is the store's index.php:
 *         https://www.example.com/index.php
 *     Square sends the admin back there with ?code=...&state=... (or ?error=...&state=...), and
 *     extra_configures/square_webpay_page.php opens this page for it.  The state must match the one created when the
 *     admin clicked "authorise" in Admin > Modules > Payment > Square WebPay.
 *
 *  2. Access-token refresh by a web cron, once a day:
 *         https://www.example.com/index.php?main_page=square_webpay&cron=<Token Refresh Key>
 *     From the command line use zc_plugins/SquareWebPay/refresh_token.php instead.
 *
 *  10/2022  project: square_webPay v1.0.4 file: squareWebPay_handler.php
 *  12/2026  v2.0: Zen Cart 2.2.1+ / PHP 8.2-8.5; OAuth state check; refresh over the web only with
 *           the secret key; no CORS header; light-weight 'webhook' bootstrap.
 *  12/2026  v2.1.0: page of the plugin instead of a file in the store's root folder.
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

/** Finish the request with a small HTML page. */
function sqwebpay_page_finish(int $http_status, string $message, bool $notify_admin_tab = false): never
{
    // a visitor without a session (Square's redirect opens in the admin's browser, a web cron has no cookies) does not
    // get one: drop the session that Zen Cart's start-up created for this request
    if (session_status() === PHP_SESSION_ACTIVE && !isset($_COOKIE[session_name()])) {
        session_destroy();
        header_remove('Set-Cookie');
    }
    http_response_code($http_status);
    header('Cache-Control: no-store, max-age=0');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: text/html; charset=utf-8');
    $title = 'Square WebPay';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $title . '</title></head>'
        . '<body style="font-family:sans-serif;max-width:40em;margin:3em auto;padding:0 1em;">'
        . '<h1 style="font-size:1.3em;">' . $title . '</h1><p>' . $message . '</p>';
    if ($notify_admin_tab) {
        // lets the store-admin tab (same origin) reload itself, see square_webPay::buildAdminTitleAndDescription()
        echo '<script>try{localStorage.setItem("sqwebpay-oauth",String(Date.now()));}catch(e){}</script>';
    }
    echo '</body></html>';
    exit();
}

require_once dirname(__DIR__, 2) . '/payment/square_webPay_support/square_webPay_token_refresh.php';

$squareWebPay = sqwebpay_load_module();
if ($squareWebPay === null) {
    sqwebpay_page_finish(404, 'Square WebPay is not installed.');
}

// -----
// 1. OAuth callback.
//
if (isset($_GET['code']) || isset($_GET['error']) || isset($_GET['state'])) {
    $sqState = is_string($_GET['state'] ?? null) ? $_GET['state'] : '';
    if (isset($_GET['error'])) {
        // The admin declined, or Square refused the request; the state is left for a retry within its lifetime.
        // Anyone can craft this link, so only a plain error code is shown, never the error_description text.
        $sqError = (is_string($_GET['error']) && preg_match('/\A[a-z_]{1,40}\z/i', $_GET['error'])) ? $_GET['error'] : 'unknown error';
        sqwebpay_page_finish(400, sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_DENIED, $sqError));
    }
    if (!is_string($_GET['code'] ?? null) || $sqState === '' || !$squareWebPay->consumeOAuthState($sqState)) {
        sqwebpay_page_finish(400, MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_STATE_INVALID);
    }
    if ($squareWebPay->exchangeForToken($_GET['code'])) {
        sqwebpay_page_finish(200, MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_SUCCESS, true);
    }
    sqwebpay_page_finish(502, MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_FAILED);
}

// -----
// 2. Access-token refresh with the secret Token Refresh Key.
//
$sqCronKey = defined('MODULE_PAYMENT_SQ_WEBPAY_CRON_KEY') ? (string)MODULE_PAYMENT_SQ_WEBPAY_CRON_KEY : '';
$sqGivenKey = is_string($_GET['cron'] ?? null) ? $_GET['cron'] : '';
if ($sqGivenKey === '') {
    sqwebpay_page_finish(400, 'Bad request.');
}
if (strlen($sqCronKey) < 16 || !hash_equals($sqCronKey, $sqGivenKey)) {
    sqwebpay_page_finish(403, 'Forbidden.');
}
[$sqOk, $sqMessage] = sqwebpay_refresh_token($squareWebPay);
sqwebpay_page_finish($sqOk ? 200 : 500, $sqMessage);
