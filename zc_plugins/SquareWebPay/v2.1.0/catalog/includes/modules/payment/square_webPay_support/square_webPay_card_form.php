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
 *  Square WebPay - Web Payments SDK card form for checkout_payment and One Page Checkout (checkout_one).
 *  Included once per page by the plugin's observer (classes/observers/auto.square_webpay.php), with
 *  $square_webPay, $payment_modules and $order in scope.
 *
 *  10/2022  project: square_webPay v1.0.4 file: jscript_square_webPay.php
 *  12/2026  v2.0: Web Payments SDK pattern with SCA in card.tokenize(verificationDetails)
 *           (payments.verifyBuyer() is deprecated). Only the card token is posted to the store;
 *           every value is emitted with json_encode(); no jQuery dependency; nothing is output when
 *           the module is disabled, not configured, or not offered on this page.
 *           One Page Checkout: after tokenising, OPC submits the form (the module removes itself from
 *           OPC's 'paymentsThatSubmit' list; if it can't, it submits the form itself as 1.0.x did).
 *  12/2026  v2.1.0: moved from includes/modules/pages/checkout_payment/jscript_square_webPay.php
 */

if (defined('SQ_WEBPAY_JS_EMITTED')) {
    return;
}
if (!defined('MODULE_PAYMENT_SQ_WEBPAY_STATUS') || MODULE_PAYMENT_SQ_WEBPAY_STATUS !== 'True') {
    return;
}
if (!isset($square_webPay) || !($square_webPay instanceof square_webPay) || $square_webPay->enabled !== true) {
    return;
}
if (isset($payment_modules) && is_object($payment_modules) && method_exists($payment_modules, 'in_special_checkout') && $payment_modules->in_special_checkout()) {
    return;
}
$sqWebPayConfig = $square_webPay->getJsConfig();
if ($sqWebPayConfig === null) {
    return;
}
$sqWebPayJson = json_encode($sqWebPayConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
if ($sqWebPayJson === false) {
    return;
}
define('SQ_WEBPAY_JS_EMITTED', true);
?>
<script src="<?= htmlspecialchars($sqWebPayConfig['jsUrl'], ENT_QUOTES, 'UTF-8') ?>"></script>
<script>
(function () {
    'use strict';
    var sqCfg = <?= $sqWebPayJson ?>;
    var card = null;
    var busy = false;
    var passThrough = false;
    var fieldNames = ['token', 'brand', 'last4', 'exp_month', 'exp_year', 'v_amount', 'v_currency'];

    function byId(id) {
        return document.getElementById(id);
    }
    function paymentForm() {
        return document.querySelector('form[name="checkout_payment"]');
    }
    function showError(message) {
        var box = byId('sq-webpay-errors');
        if (!box) {
            return;
        }
        box.textContent = message || '';
        box.style.display = message ? '' : 'none';
    }
    function setHidden(form, name, value) {
        var input = form.querySelector('input[type="hidden"][name="' + name + '"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            form.appendChild(input);
        }
        input.value = (value === undefined || value === null) ? '' : String(value);
    }
    function clearToken() {
        var form = paymentForm();
        if (!form) {
            return;
        }
        fieldNames.forEach(function (field) {
            var input = form.querySelector('input[type="hidden"][name="' + sqCfg.code + '_' + field + '"]');
            if (input) {
                input.parentNode.removeChild(input);
            }
        });
    }
    // Square selected: its radio is checked, or it is the only payment method (hidden input).
    function squareSelected() {
        var input = byId('pmt-' + sqCfg.code);
        if (!input) {
            return false;
        }
        return input.type === 'hidden' || input.checked === true;
    }
    function selectSquare() {
        var input = byId('pmt-' + sqCfg.code);
        if (input && input.type === 'radio' && !input.checked) {
            input.checked = true;
            input.dispatchEvent(new Event('change', {bubbles: true}));
        }
    }
    // '12.50', '1,234.56' (Zen Cart's format) or a decimal comma typed by the customer ('12,50')
    function toNumber(value) {
        var text = String(value === undefined || value === null ? '' : value).replace(/[^0-9.,]/g, '');
        if (/^\d+,\d{1,2}$/.test(text)) {
            text = text.replace(',', '.');
        }
        return parseFloat(text.replace(/,/g, ''));
    }
    // The gift-certificate amount the customer chose to REDEEM covers the whole order: no card payment needed.
    // (Zen Cart's own 'submitter' flag compares the customer's GV account balance, not the redeemed amount,
    // so it is not used.)  Totals are in the customer's display currency, like the cot_gv field.
    function creditCovers() {
        var gvInput = document.querySelector('input[name="cot_gv"]');
        var gv = gvInput ? toNumber(gvInput.value) : 0;
        if (!(gv > 0)) {
            return false;
        }
        var totalInput = byId('current-order-total'); // One Page Checkout: live order total
        var total = totalInput ? toNumber(totalInput.value) : toNumber(sqCfg.displayTotal);
        return !isNaN(total) && gv >= total;
    }
    // -----
    // One Page Checkout lists payment methods that submit the checkout form themselves in its global
    // 'paymentsThatSubmit' array (setting CHECKOUT_ONE_PAYMENT_METHODS_THAT_SUBMIT, default 'square_webPay'
    // because 1.0.x did that).  This module tokenises the card and then lets OPC submit the form, so it
    // removes itself from that list before OPC first reads it.  That also avoids an OPC quirk where the
    // "method submits by itself" flag stays set after the customer switches to another payment method.
    function opcDefersToSquare() {
        return typeof paymentsThatSubmit !== 'undefined' && Array.isArray(paymentsThatSubmit) && paymentsThatSubmit.indexOf(sqCfg.code) !== -1;
    }
    function optOutOfOpcDeferral() {
        try {
            while (opcDefersToSquare()) {
                paymentsThatSubmit.splice(paymentsThatSubmit.indexOf(sqCfg.code), 1);
            }
        } catch (e) {
            // not writable: opcSubmit() submits the form instead, as 1.0.x did
        }
    }
    optOutOfOpcDeferral();
    // Used only when OPC still defers the submission to this module.
    function opcSubmit(form) {
        var confirmed = byId('confirm-the-order');
        if (confirmed) {
            confirmed.value = '1';
            confirmed.disabled = false;
        }
        form.submit();
    }
    // Same rounding as square_webPay::toMinorUnits(): half-up on the 10-decimal representation.
    function toMinor(value, decimals) {
        var parts = Math.abs(value).toFixed(10).split('.');
        var minor = parseInt(parts[0] + parts[1].substring(0, decimals), 10);
        if (parseInt(parts[1].charAt(decimals), 10) >= 5) {
            minor++;
        }
        return minor;
    }
    function minorToDecimal(minor, decimals) {
        var digits = String(minor);
        if (decimals === 0) {
            return digits;
        }
        while (digits.length < decimals + 1) {
            digits = '0' + digits;
        }
        return digits.slice(0, -decimals) + '.' + digits.slice(-decimals);
    }
    // Amount/currency that will be charged, in major units as a string (e.g. '12.34').
    function chargeAmount() {
        var container = byId('card-container');
        var amount = (container && container.dataset.sqAmount) ? container.dataset.sqAmount : sqCfg.amount;
        var currency = (container && container.dataset.sqCurrency) ? container.dataset.sqCurrency : sqCfg.currencyCode;
        var liveTotal = byId('current-order-total'); // One Page Checkout: live total in the display currency
        if (liveTotal && sqCfg.displayRate > 0) {
            var total = parseFloat(liveTotal.value);
            if (total > 0) {
                amount = minorToDecimal(toMinor(total * sqCfg.displayRate, sqCfg.decimals), sqCfg.decimals);
            }
        }
        return {amount: amount, currency: currency};
    }

    // Tokenize the card (Square runs Strong Customer Authentication / 3-D Secure here when needed),
    // store the token in hidden fields, then let the original submit action continue.
    async function tokenizeThen(resume) {
        if (busy) {
            return;
        }
        if (!card) {
            showError(sqCfg.text.initFailed);
            return;
        }
        busy = true;
        showError('');
        clearToken();
        var form = paymentForm();
        var charge = chargeAmount();
        try {
            var result = await card.tokenize({
                amount: charge.amount,
                currencyCode: charge.currency,
                intent: sqCfg.intent,
                customerInitiated: true,
                sellerKeyedIn: false,
                billingContact: sqCfg.billingContact
            });
            if (!form || !result || result.status !== 'OK' || !result.token) {
                var message = sqCfg.text.tokenizeFailed;
                if (result && result.errors && result.errors.length && result.errors[0].message) {
                    message += ' (' + result.errors[0].message + ')';
                }
                showError(message);
                busy = false;
                return;
            }
            var details = (result.details && result.details.card) ? result.details.card : {};
            setHidden(form, sqCfg.code + '_token', result.token);
            setHidden(form, sqCfg.code + '_brand', details.brand);
            setHidden(form, sqCfg.code + '_last4', details.last4);
            setHidden(form, sqCfg.code + '_exp_month', details.expMonth);
            setHidden(form, sqCfg.code + '_exp_year', details.expYear);
            setHidden(form, sqCfg.code + '_v_amount', charge.amount);
            setHidden(form, sqCfg.code + '_v_currency', charge.currency);
        } catch (e) {
            busy = false;
            showError(sqCfg.text.tokenizeFailed);
            if (window.console) {
                console.error('Square WebPay: tokenize failed', e);
            }
            return;
        }
        busy = false;
        passThrough = true;
        try {
            resume();
        } finally {
            passThrough = false;
        }
    }

    // Submit buttons: checkout_payment (#paymentSubmit) and One Page Checkout (#checkoutOneSubmit, whose
    // jQuery handlers submit the form without a native submit event, so the click itself is intercepted).
    // After tokenising, the click is replayed so that the checkout's own handler submits the form.
    function interceptClicks(container, selector, isOpc) {
        if (!container) {
            return;
        }
        container.addEventListener('click', function (event) {
            if (passThrough || container.classList.contains('opc-disabled') || !squareSelected() || creditCovers()) {
                return;
            }
            var trigger = event.target && event.target.closest ? event.target.closest(selector) : null;
            if (!trigger || !container.contains(trigger)) {
                return;
            }
            event.preventDefault();
            event.stopPropagation();
            tokenizeThen(function () {
                trigger.click();
                if (isOpc && opcDefersToSquare()) {
                    // OPC only logged "Deferring form submittal to the currently-selected payment method"
                    opcSubmit(paymentForm());
                }
            });
        });
    }

    async function start() {
        var container = byId('card-container');
        if (!container) {
            return; // Square is not offered on this page (zone, credit covers the order ...)
        }
        var form = paymentForm();
        if (!form) {
            return;
        }

        optOutOfOpcDeferral(); // again, in case OPC's settings script came after this one
        interceptClicks(byId('paymentSubmit'), 'button, input[type="submit"], input[type="image"], a', false);
        interceptClicks(byId('checkoutOneSubmit'), '#opc-order-confirm, #opc-order-review', true);
        // Any other way of submitting the form (e.g. a template without #paymentSubmit).
        form.addEventListener('submit', function (event) {
            if (passThrough || event.defaultPrevented || !squareSelected() || creditCovers()) {
                return;
            }
            event.preventDefault();
            var submitter = event.submitter || null;
            tokenizeThen(function () {
                if (typeof form.requestSubmit === 'function') {
                    try {
                        if (submitter) {
                            form.requestSubmit(submitter);
                        } else {
                            form.requestSubmit();
                        }
                        return;
                    } catch (e) {
                        // fall through
                    }
                }
                form.submit();
            });
        });

        if (!window.Square || typeof window.Square.payments !== 'function') {
            showError(sqCfg.text.loadFailed);
            return;
        }
        try {
            var payments = window.Square.payments(sqCfg.appId, sqCfg.locationId);
            try {
                await payments.setLocale(sqCfg.locale);
            } catch (e) {
                // unsupported locale: Square uses the browser language
            }
            var instance = await payments.card();
            await instance.attach('#card-container');
            instance.addEventListener('focusClassAdded', function () {
                selectSquare();
                showError('');
            });
            card = instance;
        } catch (e) {
            card = null;
            showError(sqCfg.text.initFailed);
            if (window.console) {
                console.error('Square WebPay: card form could not be initialised', e);
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
</script>
