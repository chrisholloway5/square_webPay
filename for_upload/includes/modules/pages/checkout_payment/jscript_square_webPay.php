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
     *  10/2022  project: square_webPay v1.0.4 file: jscript_square_webPay.php
     */

    if (!defined('MODULE_PAYMENT_SQ_WEBPAY_STATUS') || MODULE_PAYMENT_SQ_WEBPAY_STATUS != 'True' || !defined('MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_ID') ) {
        return false;
    }
    if ($payment_modules->in_special_checkout() || empty($square_webPay) || !$square_webPay->enabled) {
        return false;
    }

    $jsurl = 'https://web.squarecdn.com/v1/square.js';
    if (MODULE_PAYMENT_SQ_WEBPAY_TESTING_MODE === 'Sandbox') {
        $jsurl = 'https://sandbox.web.squarecdn.com/v1/square.js';
    }
    $locale = 'en';
    if (defined('MODULE_PAYMENT_SQ_WEBPAY_LOCALE')) {
        $locale = strtolower(substr((MODULE_PAYMENT_SQ_WEBPAY_LOCALE), 0, 2));
    }

?>
    <script type="text/javascript" src="<?= $jsurl; ?>" title="square js"></script>

    <script type="text/javascript" title="square">
        const appId = '<?= MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_ID; ?>';
        const locationId = '<?= $square_webPay->getLocationDetails()->getId(); ?>';



        async function initializeCard(payments) {

            const card = await payments.card();
            await card.attach('#card-container');
            return card;
        }

        // Call this function to send a payment token, buyer name, and other details
        // to the project server code so that a payment can be created with
        // Payments API
        async function createPayment(token) {
            const body = JSON.stringify({
                locationId,
                sourceId: token,
            });
            const paymentResponse = await fetch('<?= DIR_WS_HTTPS_CATALOG; ?>squareWebPay_handler.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body,
            });
            if (paymentResponse.ok) {
                return paymentResponse.json();
            }
            const errorBody = await paymentResponse.text();
            throw new Error(errorBody);
        }

        // This function tokenizes a payment method.
        // The ‘error’ thrown from this async function denotes a failed tokenization,
        // which is due to buyer error (such as an expired card). It is up to the
        // developer to handle the error and provide the buyer the chance to fix
        // their mistakes.
        async function tokenize(paymentMethod) {
            const tokenResult = await paymentMethod.tokenize();
            $.ajax({
                url: "<?= DIR_WS_HTTPS_CATALOG; ?>squareWebPay_handler.php",
                method: "POST",
                data: {"token result": tokenResult}
            })
            if (tokenResult.status === 'OK') {
                return tokenResult;
            } else {
                let errorMessage = `Tokenization failed-status: ${tokenResult.status}`;
                if (tokenResult.errors) {
                    errorMessage += ` and errors: ${JSON.stringify(
                        tokenResult.errors
                    )}`;
                }
                throw new Error(errorMessage);
            }
        }

        async function verifyBuyer(payments, token) {
            const verificationDetails = {
                amount: '<?= zen_round($order->info['total'], 2); ?>',
                billingContact: {
                    addressLines: ['<?= addslashes($order->billing['street_address']); ?>', '<?= addslashes($order->billing['suburb']); ?>'],
                    familyName: '<?= addslashes($order->billing['lastname']); ?>',
                    givenName: '<?= addslashes($order->billing['firstname']); ?>',
                    email: '<?= $order->customer['email_address']; ?>',
                    country: '<?= $order->billing['country']['iso_code_2']; ?>',
                    phone: '<?= $order->customer['telephone']; ?>',
                    state: '<?= addslashes($order->billing['state']); ?>',
                    city: '<?= addslashes($order->billing['city']); ?>',
                },
                currencyCode: '<?= $order->info['currency']; ?>',
                intent: 'CHARGE',
            };

            const verificationResults = await payments.verifyBuyer(
                token,
                verificationDetails
            );
            return verificationResults;
        }


        document.addEventListener('DOMContentLoaded', async function () {
            if (!window.Square) {
                throw new Error('Square.js failed to load properly');
            }

            const payments = window.Square.payments(appId, locationId);
            payments.setLocale('<?= $locale; ?>');
            let card;
            try {
                card = await initializeCard(payments);
                document.querySelector("#card-button").style.visibility = 'hidden';
            } catch (e) {
                console.error('Initializing Card failed', e);
                return;
            }
            card.addEventListener("cardBrandChanged", async (cardInputEvent) => {
                document.querySelector("#pmt-square_webPay").checked = true;
            });

            // Checkpoint 2.
            async function handlePaymentMethodSubmission(event, paymentMethod) {
                event.preventDefault();

                try {
                    // disable the submit button as we await tokenization and make a
                    // payment request.
                    cardButton.disabled = true;
                    const token = await tokenize(paymentMethod);

                    var tokenResult = document.createElement("input");
                    tokenResult.setAttribute("type", "hidden");
                    tokenResult.setAttribute("name", "tokenResult");
                    tokenResult.setAttribute("value", JSON.stringify(token));
                    document.querySelector('[name="checkout_payment"]').appendChild(tokenResult);

                    let verificationToken;
                    verificationToken = await verifyBuyer(payments, token.token);

                    var verifyBuyerResult = document.createElement("input");
                    verifyBuyerResult.setAttribute("type", "hidden");
                    verifyBuyerResult.setAttribute("name", "verifyBuyerResult");
                    verifyBuyerResult.setAttribute("value", JSON.stringify(verificationToken));
                    document.querySelector('[name="checkout_payment"]').appendChild(verifyBuyerResult);
                    cardButton.disabled = false;

                    document.forms["checkout_payment"].submit();
                } catch (e) {
                    cardButton.disabled = false;
                    console.error(e.message);
                }
            }

            const cardButton = document.getElementById('card-button');
            if (document.querySelector("#checkoutOneSubmit")) {
                formButton = document.querySelector("#checkoutOneSubmit");
                zcLog2Console('found checkoutOneSubmit button!');
            } else {
                console.log('using standard paymentSubmit button');
                formButton = document.querySelector("#paymentSubmit");
            }

            cardButton.addEventListener('click', async function (event) {
                await handlePaymentMethodSubmission(event, card);
            });
            try {
                formButton.addEventListener('click', function (event) {
                    if ((document.querySelector('#pmt-square_webPay').checked) || (document.querySelector('#pmt-square_webPay').getAttribute('type') == 'hidden')) {
                        event.preventDefault();
                        jQuery("#card-button").click();
                    }
                });
            } catch(e){
                console.log('square is not going to work!');
                console.log('form button not found! removing square');
                document.querySelector('#card-container').remove();
                document.querySelector('#pmt-square_webPay').parentElement.remove();
            }
        });
    </script>
<?php
