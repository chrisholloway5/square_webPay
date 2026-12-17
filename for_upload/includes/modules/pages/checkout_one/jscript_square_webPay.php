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
 *  Javascript for Square WebPay module, One Page Checkout (checkout_one page).
 *  The card form script is shared with checkout_payment; it detects OPC's #checkoutOneSubmit
 *  buttons and live order total by itself and outputs nothing when the module is not usable.
 *
 *  04/2022  project: square_webPay v1.0.1 file: jscript_square_webPay.php
 *  12/2026  v2.0
 */

$sqWebPayJscript = DIR_FS_CATALOG . DIR_WS_MODULES . 'pages/checkout_payment/jscript_square_webPay.php';
if (is_file($sqWebPayJscript)) {
    require $sqWebPayJscript;
}
unset($sqWebPayJscript);
