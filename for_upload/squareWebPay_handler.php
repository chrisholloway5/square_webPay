<?php
/**
 *  developed, copyrighted and brought to you by @proseLA (github)
 *  https://mxworks.cc
 *  copyright 2022 proseLA
 *  version 2.0 maintained by Progressive Robot
 *
 *  some portions of code may be copyrighted and licensed by www.zen-cart.com
 *
 *  Code is licensed under the MIT license.
 *
 *  Callback / cron handler for the Square WebPay payment module
 *
 *  1. OAuth Redirect URL (set it in the Square Developer Console):
 *         https://www.example.com/squareWebPay_handler.php
 *     Square sends the admin back here with ?code=...&state=... (or ?error=...). The state must match
 *     the one created when the admin clicked "authorise" in Admin > Modules > Payment > Square WebPay.
 *
 *  2. Access-token refresh, once a day:
 *         php /full/path/to/store/squareWebPay_handler.php                       (cron, command line)
 *         https://www.example.com/squareWebPay_handler.php?cron=<Token Refresh Key> (web cron)
 *     Exit status (command line): 0 = token OK or refreshed, 1 = refresh needed but failed.
 *
 *  10/2022  project: square_webPay v1.0.4 file: squareWebPay_handler.php
 *  12/2026  v2.0: Zen Cart 2.2.1+ / PHP 8.2-8.5; OAuth state check; refresh over the web only with
 *           the secret key; no CORS header; light-weight 'webhook' bootstrap.
 */

$sqIsCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg');

if ($sqIsCli) {
    // values Zen Cart's bootstrap expects from a web server
    $_SERVER['REQUEST_METHOD'] = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/squareWebPay_handler.php';
    $_SERVER['QUERY_STRING'] = $_SERVER['QUERY_STRING'] ?? '';
    $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] = $_SERVER['HTTP_USER_AGENT'] ?? 'SquareWebPay-cron';
    $_GET = [];
    $_POST = [];
} else {
    header('Cache-Control: no-store, max-age=0');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
}

// Zen Cart's bootstrap uses paths relative to the store's root folder.
chdir(__DIR__);
// Light-weight bootstrap (includes/auto_loaders/webhook.core.php, Zen Cart 2.2.1 and newer): database, configuration, sessions,
// languages and currencies, without the shopping cart, customer or maintenance-mode handling.
$loaderPrefix = 'webhook';
require 'includes/application_top.php';

/**
 * Finish the request: plain text on the command line, a small HTML page (or status code) on the web.
 */
function sqwebpay_handler_finish(bool $is_cli, int $http_status, string $message, bool $success, bool $notify_admin_tab = false): never
{
    if ($is_cli) {
        echo trim(html_entity_decode(strip_tags($message), ENT_QUOTES, 'UTF-8')), PHP_EOL;
        exit($success ? 0 : 1);
    }
    http_response_code($http_status);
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
    exit(0);
}

$sqInstalled = defined('MODULE_PAYMENT_SQ_WEBPAY_STATUS')
    && defined('MODULE_PAYMENT_INSTALLED')
    && in_array('square_webPay.php', explode(';', (string)MODULE_PAYMENT_INSTALLED), true);
$sqModuleFile = DIR_FS_CATALOG . DIR_WS_MODULES . 'payment/square_webPay.php';

if (!$sqInstalled || !is_file($sqModuleFile)) {
    sqwebpay_handler_finish($sqIsCli, 404, 'Square WebPay is not installed.', false);
}

$languageLoader->loadModuleLanguageFile('square_webPay.php', 'payment');
require_once $sqModuleFile;
if (!class_exists('square_webPay', false)) {
    sqwebpay_handler_finish($sqIsCli, 500, 'Square WebPay could not be loaded.', false);
}
$squareWebPay = new square_webPay();

// -----
// 1. OAuth callback (web only).
//
if (!$sqIsCli && (isset($_GET['code']) || isset($_GET['error']) || isset($_GET['state']))) {
    $sqState = is_string($_GET['state'] ?? null) ? (string)$_GET['state'] : '';
    if (isset($_GET['error'])) {
        // The admin declined, or Square refused the request; the state is left for a retry within its lifetime.
        // Anyone can craft this link, so only a plain error code is shown, never the error_description text.
        $sqError = (is_string($_GET['error']) && preg_match('/\A[a-z_]{1,40}\z/i', $_GET['error'])) ? $_GET['error'] : 'unknown error';
        sqwebpay_handler_finish(false, 400, sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_DENIED, $sqError), false);
    }
    if (!is_string($_GET['code'] ?? null) || $sqState === '' || !$squareWebPay->consumeOAuthState($sqState)) {
        sqwebpay_handler_finish(false, 400, MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_STATE_INVALID, false);
    }
    if ($squareWebPay->exchangeForToken((string)$_GET['code'])) {
        sqwebpay_handler_finish(false, 200, MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_SUCCESS, true, true);
    }
    sqwebpay_handler_finish(false, 502, MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_FAILED, false);
}

// -----
// 2. Access-token refresh: command line, or web with the secret Token Refresh Key.
//
if (!$sqIsCli) {
    $sqCronKey = defined('MODULE_PAYMENT_SQ_WEBPAY_CRON_KEY') ? (string)MODULE_PAYMENT_SQ_WEBPAY_CRON_KEY : '';
    $sqGivenKey = is_string($_GET['cron'] ?? null) ? $_GET['cron'] : '';
    if ($sqGivenKey === '') {
        sqwebpay_handler_finish(false, 400, 'Bad request.', false);
    }
    if (strlen($sqCronKey) < 16 || !hash_equals($sqCronKey, $sqGivenKey)) {
        sqwebpay_handler_finish(false, 403, 'Forbidden.', false);
    }
}

if (MODULE_PAYMENT_SQ_WEBPAY_STATUS !== 'True') {
    sqwebpay_handler_finish($sqIsCli, 200, 'Square WebPay is disabled; token refresh skipped.', true);
}

try {
    $sqResult = $squareWebPay->token_refresh_check();
} catch (\Throwable $e) {
    error_log('Square WebPay token refresh: ' . get_class($e) . ': ' . $e->getMessage());
    $sqResult = 'failure';
}
$sqOk = in_array($sqResult, ['refreshed', 'not expired', 'not expiring'], true);
sqwebpay_handler_finish($sqIsCli, $sqOk ? 200 : 500, 'Square WebPay token refresh: ' . $sqResult . ($sqOk ? '' : ' (see the store logs folder)'), $sqOk);
