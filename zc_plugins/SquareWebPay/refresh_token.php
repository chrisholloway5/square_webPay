<?php
/**
 *  developed, copyrighted and brought to you by @proseLA (github)
 *  https://mxworks.cc
 *  copyright 2022 proseLA
 *  version 2.x maintained by Progressive Robot
 *
 *  Code is licensed under the MIT license.
 *
 *  Square WebPay: access-token refresh from the command line (cron), once a day:
 *         php /full/path/to/store/zc_plugins/SquareWebPay/refresh_token.php
 *  Exit status: 0 = token OK or refreshed, 1 = refresh needed but failed.
 *
 *  This file is outside the version folder so that the cron command stays the same when the plugin is upgraded.  It
 *  runs the code of the version that is enabled in the Plugin Manager.
 *
 *  12/2026  v2.1.0: command-line part of squareWebPay_handler.php
 */
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit();
}

// Zen Cart's bootstrap uses paths relative to the store's root folder ...
if (!is_file(dirname(__DIR__, 2) . '/includes/application_top.php') || !chdir(dirname(__DIR__, 2))) {
    echo 'Square WebPay: this file must be in zc_plugins/SquareWebPay/ of a Zen Cart store.', PHP_EOL;
    exit(1);
}
// ... and expects some values from a web server
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['QUERY_STRING'] = '';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'SquareWebPay-cron';
$_GET = [];
$_POST = [];

// small start-up (includes/auto_loaders/webhook.core.php, Zen Cart 2.2.1 and newer)
$loaderPrefix = 'webhook';
require 'includes/application_top.php';

$sqVersion = (string)($installedPlugins['SquareWebPay']['version'] ?? '');
$sqRefreshFile = __DIR__ . '/' . $sqVersion . '/catalog/includes/modules/payment/square_webPay_support/square_webPay_token_refresh.php';
if ($sqVersion === '' || !is_file($sqRefreshFile)) {
    [$sqOk, $sqMessage] = [false, 'Square WebPay is not installed or not enabled in the Plugin Manager.'];
} else {
    require_once $sqRefreshFile;
    $sqModule = sqwebpay_load_module();
    [$sqOk, $sqMessage] = ($sqModule === null) ? [false, 'Square WebPay is not installed.'] : sqwebpay_refresh_token($sqModule);
}
// nobody comes back to the session that the start-up created
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}
echo $sqMessage, PHP_EOL;
exit($sqOk ? 0 : 1);
