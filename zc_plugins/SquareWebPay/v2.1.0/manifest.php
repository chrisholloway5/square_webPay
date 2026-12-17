<?php
/**
 *  Square WebPay: manifest for Zen Cart's Plugin Manager.
 *
 *  Original module developed, copyrighted and brought to you by @proseLA (github), https://mxworks.cc
 *  copyright 2022 proseLA
 *  version 2.x maintained by Progressive Robot
 *
 *  Code is licensed under the MIT license.
 */
return [
    'pluginVersion' => 'v2.1.0',
    'pluginName' => 'Square WebPay',
    'pluginDescription' => 'Take credit and debit card payments with Square (Web Payments SDK). Card details are entered in a form hosted by Square. Works with the standard checkout and with One Page Checkout, and refunds, captures and voids payments from the order page.<br><br>After installing the plugin, set up the module in <b>Modules &gt; Payment &gt; Square WebPay</b>.<br><br>Needs Zen Cart 2.2.1 or a newer 2.2.x, and PHP 8.2 to 8.5.',
    'pluginAuthor' => '@proseLA (1.0.x), Progressive Robot (2.x)',
    'pluginId' => 0, // ID in the zen-cart.com plugin library; 0 = no online version check
    'zcVersions' => ['v2.2.1', 'v2.2.2'],
    'changelog' => '', // see "Changelog" in README.md
    'github_repo' => 'https://github.com/chrisholloway5/square_webPay',
    'pluginGroups' => [],
    'removesUnencapsulatedVersion' => true, // versions 1.0.x and 2.0 were copied into the store's own folders
];
