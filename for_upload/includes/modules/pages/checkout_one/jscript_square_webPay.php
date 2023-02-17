<?php

    /**
     *  developed, copyrighted and brought to you by @proseLA (github)
     *  https://mxworks.cc
     *  copyright 2022 proseLA
     *
     *  some portions of code may be copyrighted and licensed by www.zen-cart.com
     *
     *  Code is licensed under the MIT license.
     *
     *  Javascript for Square WebPay module
     *  specifically for One Page Checkout
     *
     *  04/2022  project: square_webPay v1.0.1 file: jscript_square_webPay.php
     */

    if (!file_exists($squareWebPay_jscript = DIR_FS_CATALOG . DIR_WS_MODULES .  'pages/checkout_payment/jscript_square_webPay.php')) {
        return false;
    }

    require $squareWebPay_jscript;
