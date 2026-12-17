<?php
/**
 *  Square WebPay 2.0 - admin order page: payment summary and refund / capture / void forms.
 *
 *  Included by square_webPay::admin_notification() with these variables in scope:
 *    $this    square_webPay   the payment module
 *    $oID     int             Zen Cart order ID
 *    $record  array           the order's row in TABLE_SQUARE_PAYMENTS
 *    $payment object|null     live Square\Types\Payment (null when Square could not be reached)
 *    $output  string          HTML to return (built here)
 *
 *  All forms are POSTed with the admin securityToken (added by zen_draw_form); the module refuses
 *  refund/capture/void requests that are not POSTed.
 *
 *  version 2.0 maintained by Progressive Robot; based on the 1.0.x module by @proseLA (copyright 2022 proseLA).
 *  Code is licensed under the MIT license.
 */
if (!defined('IS_ADMIN_FLAG') || IS_ADMIN_FLAG !== true) {
    die('Illegal Access');
}

$sqEsc = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$sqRow = static fn(string $label, string $html): string => '<tr><td class="main"><strong>' . $label . '</strong></td><td class="main">' . $html . '</td></tr>';
$sqFormParams = zen_get_all_get_params(['action']);
// disables the clicked button once the form is being submitted (after the browser has read its value)
$sqOnSubmit = 'onsubmit="var f=this;setTimeout(function(){f.querySelectorAll(\'button[type=submit]\').forEach(function(b){b.disabled=true;});},0);"';

$output = '<div class="sq-webpay-admin" style="margin:0 15px;">';
$output .= '<h4>' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_TRANSACTION_SUMMARY . '</h4>';
$output .= '<table class="table table-condensed" style="width:auto;min-width:50%;">';

if ($payment === null) {
    $output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_PAYMENT_ID, $sqEsc($record['payment_id'] ?? ''));
    $output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_SQUARE_ORDER_ID, $sqEsc($record['sq_order'] ?? ''));
    $output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_LOCATION_ID, $sqEsc($record['location_id'] ?? ''));
    $output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_PAYMENT_STATUS, $sqEsc($record['action'] ?? ''));
    $output .= '</table>';
    $output .= '<p class="alert alert-warning">' . sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_NO_LIVE_DETAILS, $sqEsc(($record['payment_id'] ?? '') !== '' ? $record['payment_id'] : ($record['sq_order'] ?? ''))) . '</p>';
    $output .= '</div>';
    return;
}

[$sqCurrency, $sqPaid, $sqRefunded, $sqRefundable] = self::paymentAmounts($payment);
$sqStatus = (string)($payment->getStatus() ?? '');
$sqCardDetails = $payment->getCardDetails();
$sqCard = $sqCardDetails?->getCard();

$output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_PAYMENT_ID, $sqEsc($payment->getId()));
if ((string)($payment->getOrderId() ?? '') !== '') {
    $output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_SQUARE_ORDER_ID, $sqEsc($payment->getOrderId()));
}
$output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_LOCATION_ID, $sqEsc($payment->getLocationId() ?? ($record['location_id'] ?? '')));
$output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_PAYMENT_STATUS, '<strong>' . $sqEsc($sqStatus) . '</strong>');
if ($sqCardDetails !== null && (string)($sqCardDetails->getStatus() ?? '') !== '') {
    $output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CARD_STATUS, $sqEsc($sqCardDetails->getStatus()));
}
$output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_AMOUNT, $sqEsc(self::formatMinor($sqPaid, $sqCurrency)));
if ($sqRefunded > 0) {
    $output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUNDED, $sqEsc(self::formatMinor($sqRefunded, $sqCurrency)));
}
if ($sqStatus === 'COMPLETED') {
    $output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUNDABLE, $sqEsc(self::formatMinor($sqRefundable, $sqCurrency)));
}
if ($sqCard !== null) {
    $sqCardText = trim(ucwords(strtolower(str_replace('_', ' ', (string)($sqCard->getCardBrand() ?? '')))) . ' ' . (((string)($sqCard->getLast4() ?? '') !== '') ? '****' . (string)$sqCard->getLast4() : ''));
    if ((int)($sqCard->getExpMonth() ?? 0) > 0 && (int)($sqCard->getExpYear() ?? 0) > 0) {
        $sqCardText .= sprintf(' (%02d/%04d)', (int)$sqCard->getExpMonth(), (int)$sqCard->getExpYear());
    }
    $output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CARD, $sqEsc($sqCardText));
}
$output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CREATED, $sqEsc($payment->getCreatedAt() ?? ''));
$sqReceipt = (string)($payment->getReceiptUrl() ?? '');
if ($sqReceipt !== '' && preg_match('#^https://#i', $sqReceipt)) {
    $output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_RECEIPT, '<a href="' . $sqEsc($sqReceipt) . '" target="_blank" rel="noopener noreferrer">' . $sqEsc($sqReceipt) . '</a>');
}
$sqRefundIds = $payment->getRefundIds() ?? [];
if ($sqRefundIds !== []) {
    $output .= $sqRow(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_IDS, $sqEsc(implode(', ', $sqRefundIds)));
}
$output .= '</table>';
if ($sqCurrency !== '' && defined('DEFAULT_CURRENCY') && $sqCurrency !== DEFAULT_CURRENCY) {
    $output .= '<p><small>' . sprintf(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CURRENCY_NOTE, $sqEsc($sqCurrency)) . '</small></p>';
}

// -----
// Actions
//
$sqActions = '';
if ($sqStatus === 'COMPLETED' && $sqRefundable > 0) {
    $sqDecimals = self::currencyDecimals($sqCurrency);
    $sqActions .= '<div class="col-sm-12 col-md-6" style="border:1px solid #ccc;padding:10px;margin-bottom:10px;">';
    $sqActions .= zen_draw_form('sqwebpay_refund', FILENAME_ORDERS, $sqFormParams . 'action=doRefund', 'post', $sqOnSubmit, true);
    // one Square idempotency key per rendered form: re-posting this form can't refund twice
    $sqActions .= '<input type="hidden" name="refidem" value="' . bin2hex(random_bytes(16)) . '">';
    $sqActions .= '<h5><strong>' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_TITLE . '</strong></h5>';
    $sqActions .= '<p>' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND . '</p>';
    $sqActions .= '<p><label for="sqwebpay-refamt">' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_AMOUNT_TEXT . '</label> '
        . '<input type="text" id="sqwebpay-refamt" name="refamt" inputmode="decimal" autocomplete="off" size="10" value="' . $sqEsc(self::minorToDecimal($sqRefundable, $sqDecimals)) . '"> ' . $sqEsc($sqCurrency) . '</p>';
    $sqActions .= '<p><label><input type="checkbox" name="refconfirm" value="on"> ' . MODULE_PAYMENT_SQ_WEBPAY_TEXT_REFUND_CONFIRM_CHECK . '</label></p>';
    $sqActions .= '<p><label for="sqwebpay-refnote">' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_TEXT_COMMENTS . '</label><br>'
        . '<textarea id="sqwebpay-refnote" name="refnote" rows="3" cols="50" maxlength="192" class="form-control">' . $sqEsc(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_DEFAULT_MESSAGE) . '</textarea></p>';
    $sqActions .= '<p><button type="submit" name="buttonrefund" value="1" class="btn btn-danger">' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_BUTTON_TEXT . '</button></p>';
    $sqActions .= '<p><small>' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_SUFFIX . '</small></p>';
    $sqActions .= '</form></div>';
}

if ($sqStatus === 'APPROVED') {
    $sqActions .= '<div class="col-sm-12 col-md-6" style="border:1px solid #ccc;padding:10px;margin-bottom:10px;">';
    $sqActions .= zen_draw_form('sqwebpay_capture', FILENAME_ORDERS, $sqFormParams . 'action=doCapture', 'post', $sqOnSubmit, true);
    $sqActions .= '<h5><strong>' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CAPTURE_TITLE . '</strong></h5>';
    $sqActions .= '<p>' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CAPTURE . ' <strong>' . $sqEsc(self::formatMinor($sqPaid, $sqCurrency)) . '</strong></p>';
    $sqActions .= '<p><label><input type="checkbox" name="captconfirm" value="on"> ' . MODULE_PAYMENT_SQ_WEBPAY_TEXT_CAPTURE_CONFIRM_CHECK . '</label></p>';
    $sqActions .= '<p><label for="sqwebpay-captnote">' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CAPTURE_TEXT_COMMENTS . '</label><br>'
        . '<textarea id="sqwebpay-captnote" name="captnote" rows="3" cols="50" class="form-control">' . $sqEsc(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CAPTURE_DEFAULT_MESSAGE) . '</textarea></p>';
    $sqActions .= '<p><button type="submit" name="btndocapture" value="1" class="btn btn-primary">' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CAPTURE_BUTTON_TEXT . '</button></p>';
    $sqActions .= '<p><small>' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_CAPTURE_SUFFIX . '</small></p>';
    $sqActions .= '</form></div>';

    $sqActions .= '<div class="col-sm-12 col-md-6" style="border:1px solid #ccc;padding:10px;margin-bottom:10px;">';
    $sqActions .= zen_draw_form('sqwebpay_void', FILENAME_ORDERS, $sqFormParams . 'action=doVoid', 'post', $sqOnSubmit, true);
    $sqActions .= '<h5><strong>' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_VOID_TITLE . '</strong></h5>';
    $sqActions .= '<p>' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_VOID . '</p>';
    $sqActions .= '<p><label><input type="checkbox" name="voidconfirm" value="on"> ' . MODULE_PAYMENT_SQ_WEBPAY_TEXT_VOID_CONFIRM_CHECK . '</label></p>';
    $sqActions .= '<p><label for="sqwebpay-voidnote">' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_VOID_TEXT_COMMENTS . '</label><br>'
        . '<textarea id="sqwebpay-voidnote" name="voidnote" rows="3" cols="50" class="form-control">' . $sqEsc(MODULE_PAYMENT_SQ_WEBPAY_ENTRY_VOID_DEFAULT_MESSAGE) . '</textarea></p>';
    $sqActions .= '<p><button type="submit" name="ordervoid" value="1" class="btn btn-warning">' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_VOID_BUTTON_TEXT . '</button></p>';
    $sqActions .= '<p><small>' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_VOID_SUFFIX . '</small></p>';
    $sqActions .= '</form></div>';
}

if ($sqActions !== '') {
    $output .= '<h4>' . MODULE_PAYMENT_SQ_WEBPAY_ENTRY_TRANSACTION_ACTIONS . '</h4><div class="row">' . $sqActions . '</div>';
}
$output .= '</div>';
