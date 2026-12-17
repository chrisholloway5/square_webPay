<?php
/**
 *  Square WebPay: puts the card form script on the payment page (checkout_payment) and on the checkout page of
 *  One Page Checkout (checkout_one).
 *
 *  copyright 2026 Progressive Robot
 *  Code is licensed under the MIT license.
 *
 *  An observer is used instead of files in catalog/includes/modules/pages/ because
 *  - templates with a copy of common/html_header.php or html_header_js_loader.php from before Zen Cart 2.2 look for a
 *    plugin's jscript_*.php in the store's own page folder and stop the checkout with a PHP error;
 *  - a folder 'checkout_one' would make that page address exist in stores without One Page Checkout.
 *
 *  Normally the script is output just before </head>, after the scripts of the page itself.  For a template without
 *  that notifier it is output at the end of the page instead.
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}
class zcObserverSquareWebpay extends base
{
    protected const PAGES = ['checkout_payment', 'checkout_one'];

    public function __construct()
    {
        $this->attach($this, ['NOTIFY_HTML_HEAD_END', 'NOTIFY_FOOTER_END']);
    }

    public function update(&$class, $eventID, $current_page = ''): void
    {
        // used by the included script
        global $square_webPay, $payment_modules, $order;

        if (!in_array($current_page, self::PAGES, true) || defined('SQ_WEBPAY_JS_EMITTED')) {
            return;
        }
        require dirname(__DIR__, 2) . '/modules/payment/square_webPay_support/square_webPay_card_form.php';
    }
}
