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
 *  Square WebPay - language definitions (Zen Cart 2.x array format).
 *
 *  12/2026  project: square_webPay v2.0 file: lang.square_webPay.php
 *           Zen Cart 2.2.1+ / PHP 8.2-8.5 port. Replaces the define() file of 1.0.x.
 *  12/2026  v2.1.0: part of the plugin zc_plugins/SquareWebPay
 */

$define = [
    // ----- titles / description
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_ADMIN_TITLE' => 'Square WebPay',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_CATALOG_TITLE' => 'Credit / Debit Card',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_NOTICES_TO_CUSTOMER' => '',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_DESCRIPTION' => 'Accept credit and debit cards with Square. Card details are entered in a secure form hosted by Square, so the customer never leaves your store and card data never touches your server.<br>Strong Customer Authentication (3-D Secure) is handled by Square when required.<br><br><a href="https://squareup.com/login" rel="noopener noreferrer" target="_blank">Log in to your Square account</a> &nbsp;|&nbsp; <a href="https://developer.squareup.com/apps" rel="noopener noreferrer" target="_blank">Square Developer Dashboard</a>',

    // ----- checkout: confirmation page
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_CREDIT_CARD_TYPE' => 'Card Type:',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_CREDIT_CARD_NUMBER' => 'Card Number:',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_CREDIT_CARD_EXPIRES' => 'Expiry Date:',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_CARD_ENDING_IN' => 'Card ending in %s',

    // ----- checkout: card form / browser messages (plain text; shown with textContent)
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_JS_REQUIRED' => 'JavaScript must be enabled in your browser to pay by card.',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_JS_LOAD_FAILED' => 'The secure card form could not be loaded. Please refresh the page or choose another payment method.',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_JS_INIT_FAILED' => 'The secure card form could not be started. Please refresh the page or choose another payment method.',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_JS_TOKENIZE_FAILED' => 'Your card details could not be verified. Please check them and try again.',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_JS_ENTER_CARD' => 'Please enter your card details.',

    // ----- checkout: errors (shown in the checkout message stack)
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_ERROR' => 'Your transaction failed due to an error: ',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_MISCONFIGURATION' => 'We have a problem on our end, sorry! Please choose another payment method or contact us. (SQ-CONFIG)',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_NO_CC_DATA' => 'Please enter your card details in the card form.',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_COMM_ERROR' => 'Unable to process payment due to a communications error. You may try again or contact us for assistance.',
    'MODULE_PAYMENT_SQ_WEBPAY_ERROR_INVALID_CARD_DATA' => 'We could not start your transaction because of a problem with the card data. Please re-enter your card details. (SQ-TOKEN)',
    'MODULE_PAYMENT_SQ_WEBPAY_ERROR_TOKEN_USED' => 'Your card session has expired or was already submitted. Please re-enter your card details.',
    'MODULE_PAYMENT_SQ_WEBPAY_ERROR_DECLINED' => 'Sorry, your payment could not be authorised. Please try another card or choose another payment method.',
    'MODULE_PAYMENT_SQ_WEBPAY_ERROR_CARD_DECLINED' => 'Your card was declined by the card issuer. Please try another card.',
    'MODULE_PAYMENT_SQ_WEBPAY_ERROR_CVV_FAILURE' => 'The security code (CVV) did not match. Please check it and try again.',
    'MODULE_PAYMENT_SQ_WEBPAY_ERROR_AVS_FAILURE' => 'The billing postcode did not match the card. Please check your billing address and try again.',
    'MODULE_PAYMENT_SQ_WEBPAY_ERROR_INSUFFICIENT_FUNDS' => 'The card has insufficient funds. Please try another card.',
    'MODULE_PAYMENT_SQ_WEBPAY_ERROR_VERIFICATION_REQUIRED' => 'Your card issuer requires additional verification (3-D Secure) that could not be completed. Please try again.',
    'MODULE_PAYMENT_SQ_WEBPAY_ERROR_CARD_EXPIRED' => 'The card has expired or the expiry date is wrong. Please check it and try again.',
    'MODULE_PAYMENT_SQ_WEBPAY_ERROR_INVALID_CARD' => 'The card number is not valid or the card is not supported. Please try another card.',

    // ----- order notes / history (plain text)
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_NOTE_ORDERED' => 'Ordered:',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_NOTE_DELIVER_TO' => 'Deliver to:',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_CONVERTED_FROM' => '(Converted from: %s)',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_HISTORY_PAYMENT' => 'Square card payment. Payment ID: %1$s; Status: %2$s; Amount: %3$s',

    // ----- OAuth callback (page square_webpay, catalog side)
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_SUCCESS' => 'Square authorisation complete. The access token has been saved. You can close this window and return to your store admin.',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_FAILED' => 'Square authorisation failed: the authorisation code could not be exchanged for a token. Check the store logs and try again from the store admin.',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_STATE_INVALID' => 'This authorisation request is invalid or has expired. Please start the authorisation again from Admin &gt; Modules &gt; Payment &gt; Square WebPay.',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_DENIED' => 'Square authorisation was not granted: %s',
    'MODULE_PAYMENT_SQ_WEBPAY_TEXT_IS_DISABLED' => 'Sorry, this module is currently not enabled.',
];

if (IS_ADMIN_FLAG === true) {
    $define = array_merge($define, [
        // ----- admin: module list / description alerts
        'MODULE_PAYMENT_SQ_WEBPAY_ALERT_NOT_CONFIGURED' => ' (not configured; Application ID and Secret needed)',
        'MODULE_PAYMENT_SQ_WEBPAY_ALERT_TOKEN_NEEDED' => ' (Access Token needed)',
        'MODULE_PAYMENT_SQ_WEBPAY_ALERT_TOKEN_EXPIRED' => ' (Access Token expired)',
        'MODULE_PAYMENT_SQ_WEBPAY_ALERT_SANDBOX' => ' (Sandbox mode)',
        'MODULE_PAYMENT_SQ_WEBPAY_ALERT_SDK_MISSING' => ' (Square SDK files missing or PHP too old)',
        'MODULE_PAYMENT_SQ_WEBPAY_ALERT_ENV_MISMATCH' => ' (Sandbox/Live mode does not match the Application ID)',
        'MODULE_PAYMENT_SQ_WEBPAY_ALERT_OLD_FILES' => ' (files of an older version found)',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_OLD_FILES' => '<span class="text-danger"><strong>Files of an older Square WebPay version are still in the store folders.</strong></span> They belong to the version that was installed without the Plugin Manager. Save any changes you made to them, then delete them:<br><code>%s</code><br>Delete them before you disable the plugin: otherwise Zen Cart may use the old version again. If the card form script of version 1.0.x is among them (checkout_payment/jscript_square_webPay.php), the module stays hidden at checkout until it is deleted.',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_OLD_HANDLER' => '<span class="text-danger"><strong>Security: delete squareWebPay_handler.php now.</strong></span> With version 1.0.x, strangers could use this file to connect your store to their own Square account. The plugin refuses that, but only while it is enabled.',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_SDK_MISSING' => '<span class="text-danger"><strong>The Square PHP SDK could not be loaded.</strong></span> Upload the plugin folder zc_plugins/SquareWebPay/ from the Square WebPay package again (catalog/includes/modules/payment/square_webPay/autoload.php is missing) and make sure the server runs PHP 8.2 or newer. The module stays disabled on the storefront until this is fixed.',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_ENV_MISMATCH' => '<span class="text-danger"><strong>Sandbox/Live mismatch:</strong></span> the Sandbox/Live Mode setting is "Sandbox" but the Application ID is a production ID (production IDs start with sq0idp-, sandbox IDs start with sandbox-sq0idb-). The module is disabled on the storefront until the settings match.',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_NEED_ACCESS_TOKEN' => '<span class="text-danger"><strong>ALERT: Access Token not set.</strong></span><br>1. In the Square Developer Dashboard, set the OAuth Redirect URL of your application to:<br><code>%1$s</code><br>2. Then <a href="%2$s" target="_blank" rel="noopener" id="sqwebpay-authorize" class="btn btn-xs btn-success">click here to log in to Square and authorise your account</a><br><small>After authorising, this page reloads automatically (or reload it yourself).</small>',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_REAUTHORIZE' => 'OAuth Redirect URL: <code>%1$s</code><br><a href="%2$s" target="_blank" rel="noopener" class="btn btn-xs btn-default">Re-authorise / connect a different Square account</a>',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_TOKEN_STATUS' => 'Access token expires: %1$s. Token refresh: run <code>php %2$s</code> daily from cron. If you cannot run commands on the server, let a web-cron service request <code>%3$sYOUR_KEY</code> once a day instead; YOUR_KEY is the Token Refresh Key in the module settings (see README).',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_START_FAILED' => 'Square WebPay: could not start the Square authorisation (invalid or missing security token, or the Application ID is not set). Please reload the Modules page and try again.',

        // ----- admin: order page (admin_notification)
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_TRANSACTION_SUMMARY' => 'Square Transaction Summary',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_TRANSACTION_ACTIONS' => 'Actions',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_PAYMENT_ID' => 'Payment ID:',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_SQUARE_ORDER_ID' => 'Square Order ID:',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_LOCATION_ID' => 'Location ID:',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_PAYMENT_STATUS' => 'Payment Status:',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CARD_STATUS' => 'Card Status:',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_AMOUNT' => 'Amount:',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUNDED' => 'Refunded:',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUNDABLE' => 'Refundable:',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CARD' => 'Card:',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CREATED' => 'Created:',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_RECEIPT' => 'Receipt:',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_IDS' => 'Refund IDs:',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CURRENCY_NOTE' => 'Amounts are in the currency of the Square location (%s).',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_NO_LIVE_DETAILS' => 'Live payment details are not available (no access token, or the Square API could not be reached). Recorded payment ID: %s',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_LOOKUP_FAILED' => 'ERROR: Could not look up the Square payment for this order. The order may not have been paid with Square WebPay, or the Square credentials are wrong. See logs for details.',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_POST_REQUIRED' => 'ERROR: Square actions must be submitted from the form on the order page.',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_UPDATE_FAILED' => 'Sorry, the attempted transaction update failed. See logs for details.',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_WRONG_STATE' => 'ERROR: This action is not possible because the Square payment status is %s.',

        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_TITLE' => 'Refund Transaction',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND' => 'You may refund money to the customer here:',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_REFUND_CONFIRM_CHECK' => 'Check this box to confirm your intent: ',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_AMOUNT_TEXT' => 'Amount to refund',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_TEXT_COMMENTS' => 'Notes (shown in the order history; the customer can read them):',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_DEFAULT_MESSAGE' => 'Refund Issued',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_SUFFIX' => 'Card payments can be refunded up to the original amount, normally within one year. See Square for more <a href="https://squareup.com/help/article/5060" rel="noopener noreferrer" target="_blank">information on Square refunds</a>.',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_BUTTON_TEXT' => 'Do Refund',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_REFUND_CONFIRM_ERROR' => 'Error: You requested a refund but did not check the Confirmation box.',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_INVALID_REFUND_AMOUNT' => 'Error: You requested a refund but entered an invalid amount.',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_REFUND_TOO_LARGE' => 'Error: The refund amount is larger than the refundable amount (%s).',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_REFUND_INITIATED' => 'Refund initiated: ',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_REFUND_DUPLICATE' => 'This refund form was already submitted; Square did not refund again (Refund ID: %s). Reload the order page before making another refund.',

        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CAPTURE_TITLE' => 'Capture Transaction',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CAPTURE' => 'You may capture previously-authorised funds here:',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_CAPTURE_CONFIRM_CHECK' => 'Check this box to confirm your intent: ',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CAPTURE_TEXT_COMMENTS' => 'Notes (shown in the order history; the customer can read them):',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CAPTURE_DEFAULT_MESSAGE' => '',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CAPTURE_SUFFIX' => 'Authorised card payments must be captured within 7 days (Square default), otherwise they are cancelled automatically. A payment can only be captured once, for the full authorised amount.',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_CAPTURE_CONFIRM_ERROR' => 'Error: You requested a capture but did not check the Confirmation box.',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CAPTURE_BUTTON_TEXT' => 'Do Capture',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_CAPT_INITIATED' => 'Funds captured. Payment ID: %s',

        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_VOID_TITLE' => 'Void Transaction',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_VOID' => 'You may void (cancel) an authorisation which has not been captured.',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_VOID_CONFIRM_CHECK' => 'Check this box to confirm your intent: ',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_VOID_TEXT_COMMENTS' => 'Notes (shown in the order history; the customer can read them):',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_VOID_DEFAULT_MESSAGE' => 'Transaction Cancelled',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_VOID_SUFFIX' => '',
        'MODULE_PAYMENT_SQ_WEBPAY_ENTRY_VOID_BUTTON_TEXT' => 'Do Void',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_VOID_CONFIRM_ERROR' => 'Error: You requested a Void but did not check the Confirmation box.',
        'MODULE_PAYMENT_SQ_WEBPAY_TEXT_VOID_INITIATED' => 'Authorisation voided. Payment ID: %s',
    ]);
}

return $define;
