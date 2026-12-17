# Square WebPay 2.1 for Zen Cart

Take credit and debit card payments with Square in a Zen Cart store. The card form is hosted by
Square (Web Payments SDK), so the customer stays on your checkout page and card numbers never reach
your server.

Version 2.1 (2.1.0 in the Plugin Manager) is an encapsulated plugin for **Zen Cart 2.2.1 or a newer 2.2.x** and
**PHP 8.2 to 8.5**. All its files are in one folder, and you install it with Zen Cart's Plugin Manager. It continues the
1.0.x module by [@proseLA](https://mxworks.cc) and is maintained by Progressive Robot. MIT licence.

A formatted copy of this document is in `docs/index.html`.

## Contents

* [What it does](#what-it-does)
* [Requirements](#requirements)
* [What is in the package](#what-is-in-the-package)
* [New installation](#new-installation)
* [Upgrading from 1.0.x or 2.0](#upgrading-from-10x-or-20)
* [Upgrading to a later version of the plugin](#upgrading-to-a-later-version-of-the-plugin)
* [Setting up the Square application](#setting-up-the-square-application)
* [Module settings](#module-settings)
* [Token refresh (cron)](#token-refresh-cron)
* [Protecting the plugin folder](#protecting-the-plugin-folder)
* [Working with orders](#working-with-orders)
* [One Page Checkout](#one-page-checkout)
* [Strong Customer Authentication (UK and EU)](#strong-customer-authentication-uk-and-eu)
* [Content Security Policy](#content-security-policy)
* [Troubleshooting](#troubleshooting)
* [Log files and alert e-mails](#log-files-and-alert-e-mails)
* [Disabling and uninstalling](#disabling-and-uninstalling)
* [Known limitations](#known-limitations)
* [Data sent to Square](#data-sent-to-square)
* [For developers](#for-developers)
* [Changelog](#changelog)
* [Credits and licence](#credits-and-licence)

## What it does

* Card payments on Zen Cart's standard 3-page checkout and on the One Page Checkout plugin.
* Either *purchase* (the card is charged straight away) or *authorize* (the amount is reserved, and
  you capture or void it later from the order page).
* Full and partial refunds, captures and voids from the admin order page, with the live payment
  status, refundable balance, card, receipt link and refund IDs.
* Strong Customer Authentication (3-D Secure) when Square or the card issuer asks for it. There is
  nothing to switch on.
* Connects to your Square account with OAuth, and renews the access token for you. A personal access
  token can be used instead.
* Charges in the currency of your Square location, converting the order total with your store's
  exchange rate when the currencies differ.
* Changes no Zen Cart core files and adds none of its own outside `zc_plugins/SquareWebPay/`.

## Requirements

| Item | Needed |
|---|---|
| Zen Cart | 2.2.1 or a newer 2.2.x (tested on 2.2.2) |
| PHP | 8.2, 8.3, 8.4 or 8.5 |
| PHP extensions | `curl`, `json`, `mbstring`, `openssl` |
| Storefront | Served over HTTPS. Square's card form does not load on plain `http` pages |
| Outbound HTTPS | From your server to `connect.squareup.com` (Live) or `connect.squareupsandbox.com` (Sandbox) |
| Square | A Square account, and an application in the [Square Developer Console](https://developer.squareup.com/apps) |
| Scheduled task | A daily cron job or web cron for the token refresh. Not needed with a personal access token |

The Square PHP SDK 48.0.0.20261216 (Square API version 2026-12-16) and Guzzle 7.19.1 are included, so
you do not need Composer.

It does not work on Zen Cart 2.2.0 or older: the OAuth connection and the token refresh need a Zen Cart core file that
was added in 2.2.1. The installer checks this and stops without changing anything.

## What is in the package

```
README.md                   this document
README.txt                  short plain-text version
license.txt                 MIT licence
THIRD-PARTY-LICENSES.txt    the bundled libraries and their licences
docs/index.html             this document as a web page
zc_plugins/SquareWebPay/    the plugin, the only folder you upload:
  refresh_token.php                               token refresh for cron (command line only)
  v2.1.0/
    manifest.php                                  name and version for the Plugin Manager
    license.txt, THIRD-PARTY-LICENSES.txt         copies of the licence files
    Installer/                                    install, upgrade and uninstall steps
    catalog/includes/
      classes/observers/                          puts the card form on the checkout pages
      extra_configures/                           recognises Square's answer to the OAuth request
      languages/english/modules/payment/          texts
      modules/pages/square_webpay/                page for the OAuth answer and the web cron
      modules/payment/square_webPay.php           the payment module
      modules/payment/square_webPay/              Square PHP SDK and its libraries
      modules/payment/square_webPay_support/      card form, order page panel, token refresh
```

## New installation

If an older version of this module is in your store, read
[Upgrading from 1.0.x or 2.0](#upgrading-from-10x-or-20) instead.

1. Back up your files and your database.
2. Upload the folder `zc_plugins/SquareWebPay/` from the package into your store's `zc_plugins/` folder.
3. On OpenLiteSpeed and Nginx, block web access to the plugin folder. See
   [Protecting the plugin folder](#protecting-the-plugin-folder). On Apache, Zen Cart has done that already.
4. In **Admin > Modules > Plugin Manager**, select **Square WebPay** and click **Install**, then confirm.
5. In **Admin > Modules > Payment**, select **Square WebPay** and click **Install**.
6. Enter the Application ID and Application Secret, set the redirect URL in Square, and authorise your
   account. The steps are in [Setting up the Square application](#setting-up-the-square-application).
7. Edit the module again and choose the **Location**. Customers are charged in that location's currency.
   If that is not your store's default currency, the currency must also exist in
   **Admin > Localization > Currencies** with a correct exchange rate.
8. Check the transaction type, the order statuses and the log mode
   (see [Module settings](#module-settings)).
9. Schedule the daily [token refresh](#token-refresh-cron).
10. Place a test order, then refund it from the order page.

Until the module has an Application ID and a token, it stays hidden on the storefront, even when *Enable*
is set to `True`.

## Upgrading from 1.0.x or 2.0

Versions 1.0.x and 2.0 were copied into the store's own folders. The Plugin Manager takes over from them: your settings,
your tokens and the link between existing orders and their Square payments are kept.
**Do not click Remove or Install in Modules > Payment.** *Remove* would delete your settings and tokens.

1. Back up your files and your database.
2. Upload the folder `zc_plugins/SquareWebPay/` into your store's `zc_plugins/` folder. The old version keeps working until
   step 5.
3. On OpenLiteSpeed and Nginx, add the rule from
   [Protecting the plugin folder](#protecting-the-plugin-folder).
4. Choose a quiet moment and set **Admin > Configuration > Website Maintenance > Down for Maintenance** to `true`. For a
   fraction of a second during the installation, neither version is active. A customer who confirms a card payment at that
   moment could get an order that was not paid.
5. In **Admin > Modules > Plugin Manager**, select **Square WebPay** and click **Install**, then confirm. The installer
   * brings the settings and the `square_payments` table up to date, without changing your values;
   * deletes the files of version 1.0.4 or 2.0 from the store's folders, including `squareWebPay_handler.php`;
   * tells you about every file it left in place (see below). **If `squareWebPay_handler.php` is one of them, delete it at
     once.**

   Then set *Down for Maintenance* back to `false`.
6. **Change your cron job.** The token refresh has a new address, for the command line and for a web cron. See
   [Token refresh](#token-refresh-cron). The old cron job stops working in step 5.
7. **Change the Redirect URL** on the OAuth page of the Square Developer Console. It is now your store's `index.php`, for
   example `https://www.example.com/index.php`. The module description shows the exact address. Square only uses it when you
   authorise: the token you have now keeps working and keeps being renewed.
8. Open **Admin > Modules > Payment > Square WebPay**. *Installed Version* shows `2.1.0`. Review the settings.
9. Remove web server rules that you made for the folders of version 2.0.
10. Place a test order, and open an older Square order in the admin to check that its payment is shown.

### Files the installer leaves in place

The installer only deletes files that are identical to the ones in release 1.0.4 or 2.0. It never stops because of a file;
it names the file in a message, and Zen Cart uses the plugin's copy of the module in any case.

| Message | What to do |
|---|---|
| Changed by somebody | Save your changes, then delete the file |
| Could not be deleted | The web server may not write there. Delete the file yourself, for example over FTP |
| Not part of a release known to the installer | Delete the file if you do not need it. All files of 1.0.0 to 1.0.3 that differ from 1.0.4 are in this group or the first one |
| Translations that are no longer used | Move them to the folder of your template. See [Known limitations](#known-limitations) |

The message appears once, after the installation, and is also in the admin activity log. Delete the files soon:

* **`squareWebPay_handler.php` in the store's main folder is a security risk. Delete it straight away.** In 1.0.x it accepts
  any authorisation, so a stranger could use it to connect your store to their own Square account. The plugin refuses that,
  but only while it is enabled.
* **The old module, `includes/modules/payment/square_webPay.php`,** may become active again when you disable the plugin, with the
  same settings and tokens. Delete it before you do that.
* **The card form script of 1.0.x,** `includes/modules/pages/checkout_payment/jscript_square_webPay.php`, keeps Square hidden
  at checkout until you delete it, because Zen Cart would still run it.

As long as one of the main files remains (the module, its English texts, the checkout scripts or
`squareWebPay_handler.php`), the module title in *Modules > Payment* says *(files of an older version found)*. The title does
not report other files, such as those in the old `square_webPay/` and `square_webPay_support/` folders or translations.

### Only for 1.0.x

* The new settings are *Installed Version*, *Set Authorised (not captured) Order Status* and *Token Refresh Key*. If you use
  `authorize`, check the second one.
* Sample values that 1.0.x filled in (`sq0idp-`, `sq0csp-` and a fake sandbox token) are cleared.
* Captures and voids no longer overwrite the payment date in the `square_payments` table.
* A web cron now needs the secret key. Versions 1.0.x did not ask for one.
* Recommended: after step 7, click **Re-authorise** in the module description. This version asks Square for fewer
  permissions.
* Version 1.0.x does not run cleanly on PHP 8.2 and newer. If you are moving the store to Zen Cart 2.2.x at the same time,
  install the plugin as part of that upgrade.

Orders taken with 1.0.x and 2.0 can still be viewed, refunded, captured and voided.

## Upgrading to a later version of the plugin

1. Back up your files and your database.
2. Upload the new `zc_plugins/SquareWebPay/` folder over the existing one. The new version gets its own folder next to the
   old one, so nothing changes yet.
3. In **Admin > Modules > Plugin Manager**, select **Square WebPay**, click **Upgrade Available** and choose the new version.
   Settings, tokens and payment records are kept. The cron job and the Redirect URL do not change.
4. Place a test order. After that you can delete the old version with **Clean Up** in the Plugin Manager.

## Setting up the Square application

You need an application in the Square Developer Console. For this module it is only a set of credentials;
you do not have to publish it.

### Live payments with OAuth (recommended)

1. Log in to the [Square Developer Console](https://developer.squareup.com/apps) with the Square account
   that will receive the money, and open or create an application.
2. Switch the console to **Production**.
3. On the **Credentials** page, copy the **Application ID** (it starts with `sq0idp-`) into the module's
   *Application ID* setting.
4. On the **OAuth** page, copy the **Application Secret** (it starts with `sq0csp-`) into *Application Secret
   (OAuth)*. Click **Update** to save.
5. On the same OAuth page, set the **Redirect URL** to the `index.php` of your store:

   ```
   https://www.example.com/index.php
   ```

   Use your own domain, and add the folder if the store is in one, for example
   `https://www.example.com/shop/index.php`. Once the Application ID is saved, the module
   description (shown when the module is selected, not on the Edit page) shows the exact address to copy. It must
   match to the letter, including `https` and `www.`. Save the page in Square.

   This is not a mistake: Square's answer carries a one-time code that only this module creates, and the plugin
   recognises it. All other requests to `index.php` are left alone.
6. In **Admin > Modules > Payment > Square WebPay**, click
   **click here to log in to Square and authorise your account**.
7. Log in to Square and allow access. A page in your store confirms that the token was saved. Go back to the
   admin, and reload it if it does not reload by itself.

Each attempt is valid for 15 minutes and can be used once. If you see *This authorisation request is invalid
or has expired*, start again from the admin.

The module asks for these permissions: `MERCHANT_PROFILE_READ`, `PAYMENTS_READ`, `PAYMENTS_WRITE` and
`ORDERS_READ`.

### Sandbox (testing without money)

The sandbox settings are hidden from everyday use. To see them, open the module for editing and add
`&sandbox=1` to the end of the address in your browser.

1. In the Developer Console, switch to **Sandbox** and copy the sandbox Application ID (it starts with
   `sandbox-sq0idb-`) into *Application ID*.
2. Copy the sandbox access token into *Sandbox Merchant Token*.
3. Set *Sandbox/Live Mode* to `Sandbox` and save.
4. If *Square Token Expiry* shows a date, tick **Clear it** and save again. The sandbox token from the console
   does not expire.
5. Choose a sandbox *Location*.
6. Pay with one of [Square's test cards](https://developer.squareup.com/docs/devtools/sandbox/payments), for
   example Visa `4111 1111 1111 1111` with any future expiry date and CVV `111`.

If you use a sandbox Application ID, the module always runs in sandbox mode, whatever *Sandbox/Live Mode* says.
If the mode is `Sandbox` but the Application ID is a live one, the module switches itself off on the storefront.

You can also test the OAuth steps in the sandbox. Enter the sandbox Application Secret and set the same
redirect URL for the sandbox. Then open the Sandbox Dashboard of a Square test account in the same browser
before you click the authorise link.

Going live again: enter the live Application ID and Secret, set the mode to `Live`, click **Re-authorise** and
choose the live *Location*. Live and sandbox share the token expiry, so always re-authorise after switching.

### Personal access token instead of OAuth

A personal access token from the Developer Console does not expire, so no cron job is needed. It gives full
access to your Square account, though, while an OAuth token is limited to the four permissions above.

1. Enter the live *Application ID* as described above. The card form needs it. The Application Secret and the
   redirect URL are not needed.
2. Open the module for editing and add `&sandbox=1` to the end of the address in your browser.
3. Paste the production access token from the **Credentials** page into *Live Merchant Token*.
4. If *Square Token Expiry* shows a date, tick **Clear it** in the same save. It shows a date in any store that
   has used OAuth. If you leave it, the module hides itself when that date passes.
5. Save, then choose the *Location*.

Never clear the expiry while you use an OAuth token. It would no longer be renewed and would stop working after
30 days.

## Module settings

You find them in **Admin > Modules > Payment > Square WebPay > Edit**.

| Setting | Default | What it does |
|---|---|---|
| Enable Square WebPay Module | `True` | `False` hides Square at checkout. Existing Square orders can still be refunded, captured or voided. The cron job does not renew the token while the module is disabled |
| Installed Version | `2.1.0` | Read only. Shows which version the database settings belong to |
| Application ID | empty | From the Credentials page of your Square application. Live IDs start with `sq0idp-`, sandbox IDs with `sandbox-sq0idb-` |
| Application Secret (OAuth) | empty | From the OAuth page of your Square application. Needed to authorise and to renew the token |
| Transaction Type | `purchase` | `purchase` charges the card straight away. `authorize` only reserves the amount; capture it from the order page within 7 days or Square cancels it |
| Location ID | empty | The Square location that sales are booked to. Its currency is the currency customers are charged in. Empty means the first active location that can process cards. The list is filled once the module has a token |
| Sort order of display | `0` | Position among the payment methods. The lowest number comes first |
| Payment Zone | none | If you choose a zone, Square is only offered for billing addresses in that zone |
| Set Order Status | `2` (normally *Processing*) | Status of paid orders, and of authorised orders once they are captured |
| Set Authorised (not captured) Order Status | the store's default status | Status of new orders when the transaction type is `authorize` |
| Set Refunded/Voided Order Status | `1` (normally *Pending*) | Status after a full refund or a void. Partial refunds do not change the status |
| Log Mode | `Log on Failures` | What is logged and e-mailed. See [Log files and alert e-mails](#log-files-and-alert-e-mails) |
| Card Form Language/Locale | `en` (`en-GB` for UK stores) | Language of Square's card form: a language code such as `fr`, or with a region such as `fr-CA`. If Square does not support it, the browser's language is used |
| Token Refresh Key (web cron) | random | Read only. The secret key for the web cron address. Not needed for a command-line cron job |

These settings are only shown in sandbox mode, or when you add `&sandbox=1` to the address of the edit page:

| Setting | Default | What it does |
|---|---|---|
| Live Merchant Token | empty | The access token for live payments. OAuth fills it in. You can paste a personal access token instead |
| Square Token Expiry | empty | When the token expires. OAuth fills it in. Empty means the token does not expire and is not refreshed |
| Square Refresh Token | empty | Read only. OAuth fills it in |
| Sandbox/Live Mode | `Live` | `Sandbox` uses Square's test system and needs a sandbox Application ID |
| Sandbox Merchant Token | empty | The access token for sandbox payments |

## Token refresh (cron)

Square's OAuth access tokens expire after 30 days. The module renews the token when it has less than 23 days
left, which is about once a week. **Run the check once a day.** It does nothing when no renewal is due.

You do not need this with a personal access token.

### Command line (recommended)

```
15 3 * * * /usr/bin/php /full/path/to/your/store/zc_plugins/SquareWebPay/refresh_token.php
```

Use the same PHP version as your web server. Servers often have several; the path may look like
`/opt/cpanel/ea-php84/root/usr/bin/php` on cPanel or `/usr/local/lsws/lsphp84/bin/php` on LiteSpeed. The module
description in the admin shows the full path of the file in your store, and the full address for a web cron, once a token with
an expiry date is saved. The path has no version number in it, so the cron job
stays the same when you upgrade the plugin. The file only works from the command line.

Run the job as the user that owns the website files (for example with `crontab -u USER -e`), not as root. Otherwise
the website may not be able to write to the log file of that day.

Run the command once by hand, as the same user. The script prints one line with the result. If your crontab has a
`MAILTO` address, cron sends you that line every day.

If it prints nothing and the exit status is 255, the command-line PHP probably has `session.upload_progress.enabled`
switched on. Zen Cart itself stops with an error then, and the token is not renewed. Switch the setting off in the
`php.ini` of the command-line PHP, or add it to the command:

```
15 3 * * * /usr/bin/php -d session.upload_progress.enabled=0 /full/path/to/your/store/zc_plugins/SquareWebPay/refresh_token.php
```

### Web cron

If you cannot run PHP from the command line, let a web-cron service request this address once a day:

```
https://www.example.com/index.php?main_page=square_webpay&cron=YOUR_KEY
```

`YOUR_KEY` is the *Token Refresh Key (web cron)* from the module settings. Keep it secret. From another server's
crontab it looks like this:

```
15 3 * * * curl -fsS "https://www.example.com/index.php?main_page=square_webpay&cron=YOUR_KEY"
```

### What the token refresh answers

| Answer | Exit status / HTTP | Meaning |
|---|---|---|
| `not expired` | 0 / 200 | The token is fine. Nothing to do |
| `refreshed` | 0 / 200 | A new token was saved |
| `not expiring` | 0 / 200 | No expiry date is stored (personal access token) |
| `Square WebPay is disabled` | 0 / 200 | *Enable* is `False`, so the refresh was skipped |
| `not refreshed` | 1 / 500 | The renewal failed, but the current token still works. It is tried again on the next run |
| `failure` | 1 / 500 | The token has expired and could not be renewed. Re-authorise in the admin |
| `no token`, `not configured` | 1 / 500 | The module is not set up yet |
| `Square WebPay is not installed` | 1 / 404 | Install the module in *Modules > Payment* |
| `not installed or not enabled in the Plugin Manager` | command line only, 1 | Install or enable the plugin. The web address then leads to *page not found* or to the home page |
| `Bad request`, `Forbidden` | web only, 400 / 403 | The key is missing or wrong |

The admin also checks the token, at most once a day per login, when you open *Modules > Payment* or a Square
order. Treat that as a safety net, not as a replacement for the cron job.

If a token expires and cannot be renewed, Square disappears from the checkout and the store owner gets an
e-mail. Your settings are kept. Click **Re-authorise** in the module description to fix it.

## Protecting the plugin folder

The files in `zc_plugins/SquareWebPay/` are only meant to be included by Zen Cart. Opening one of them in a browser does
nothing useful, but there is no reason to leave them reachable. Nothing in this folder has to be reachable from the web, and
the rules below only affect this plugin.

**Apache and LiteSpeed Enterprise.** Zen Cart's own `zc_plugins/.htaccess` refuses requests for PHP files in all plugins, and
the two folders with the SDK and the support files refuse every request. Your host must allow `.htaccess` files
(`AllowOverride`).

**OpenLiteSpeed.** It does not apply the access rules of `.htaccess` files. Add a context to the virtual host,
in WebAdmin under *Virtual Hosts > your host > Context* (type *Static*, *Accessible: No*), or in `vhconf.conf`:

```
context /zc_plugins/SquareWebPay/ {
  location                $DOC_ROOT/zc_plugins/SquareWebPay/
  allowBrowse             0
}
```

Then do a graceful restart.

**Nginx.** It does not read `.htaccess` files. Add this line to the `server` block and reload Nginx. The `^~`
makes it win over the usual `location ~ \.php$` block:

```
location ^~ /zc_plugins/SquareWebPay/ { deny all; }
```

If your store is in a sub-folder, put that folder in front of the path.

**Check it:** `https://www.example.com/zc_plugins/SquareWebPay/v2.1.0/manifest.php` must answer *403
Forbidden* or *404 Not Found*.

## Working with orders

Open an order in **Admin > Customers > Orders** to see the *Square Transaction Summary* with the live payment.
Each action has a confirmation box that you must tick.

* **Refund:** enter all or part of the refundable amount, in the currency that was charged. The note goes to
  Square and into the order history. A full refund also changes the order status. Submitting the same form twice
  does not refund twice. Square normally accepts refunds for up to one year.
* **Capture:** collects an authorised payment, always for the full amount. Do this within 7 days.
* **Void:** cancels an authorised payment that has not been captured.

The customer can read the notes for refunds, captures and voids in the order history of their account, so do not write
internal remarks there.

If you refund or capture in the Square Dashboard instead, the panel shows the new state, but the order status and
history in Zen Cart do not change.

## One Page Checkout

The module works with the One Page Checkout plugin (OPC) by lat9. There is nothing to configure. It does not matter whether
OPC is installed in the store's own folders or as a plugin.

OPC has a setting called *Payment Methods Handling Form Submittal*, which contains `square_webPay` by default.
Version 1.0.x needed that entry; versions 2.x do not, and work whether it is there or not. The module verifies the
card and then lets OPC submit the order like any other payment method.

If a customisation of your checkout reloads the payment block with AJAX, the card form has to be attached again. The
module does not do that by itself.

## Strong Customer Authentication (UK and EU)

Banks in the UK and the European Economic Area must check many online card payments with the customer (3-D Secure).
The module sends Square the amount, the currency and the billing contact when the card is verified. Square then
decides whether a check is needed and shows the bank's window on top of your checkout page. You do not have to
switch anything on.

* A customer who cannot complete the check sees a message and can try again or choose another payment method.
* Let the checkout ask for a full billing address and a telephone number. The more Square knows about the customer,
  the fewer payments are declined.
* You can ask for 3-D Secure on more payments with rules in Square's Risk Manager.

To see it working, use these cards in the [sandbox](#sandbox-testing-without-money), with any future expiry date:

| Test card | CVV | What happens |
|---|---|---|
| Visa 4800 0000 0000 0004 | 111 | Verified without a window |
| Visa EU 4310 0000 0020 1019 | 111 | A window asks for a code. Enter `123456` |
| Mastercard EU 5500 0000 0020 1016 | 111 | A window asks for a code. Enter `123456` |
| Visa 4811 1100 0000 0008 | 111 | The verification fails |

## Content Security Policy

Skip this if your site does not send a `Content-Security-Policy` header. If it does, add Square's hosts to these
directives:

```
script-src   https://web.squarecdn.com
frame-src    https://web.squarecdn.com
connect-src  https://web.squarecdn.com https://pci-connect.squareup.com https://o160250.ingest.sentry.io
style-src    https://web.squarecdn.com 'unsafe-inline'
font-src     https://square-fonts-production-f.squarecdn.com https://d1g145x70srn7h.cloudfront.net
```

For the sandbox, use `https://sandbox.web.squarecdn.com` instead of `https://web.squarecdn.com`, and
`https://pci-connect.squareupsandbox.com` instead of `https://pci-connect.squareup.com`. Square publishes the current
list on its
[Content Security Policy page](https://developer.squareup.com/docs/web-payments/content-security-policy).

The module starts the card form with an inline script, as Zen Cart does for its own checkout pages. Your policy must
allow inline scripts on the checkout pages.

## Troubleshooting

Look at the module's title in **Admin > Modules > Payment** first. It shows most setup problems.

| What you see | Likely cause and fix |
|---|---|
| *(not configured; Application ID and Secret needed)* | Enter the Application ID and Secret |
| *(Access Token needed)* | Click the authorise link in the module description |
| *(Access Token expired)* | Click **Re-authorise**, then check the daily cron job |
| *(Square SDK files missing or PHP too old)* | Upload the folder `zc_plugins/SquareWebPay/` again and check that PHP is 8.2 or newer |
| *(files of an older version found)* | Main files of 1.0.x or 2.0 are still in the store. The module description lists them. Delete them, `squareWebPay_handler.php` first. See [Files the installer leaves in place](#files-the-installer-leaves-in-place) |
| Square WebPay is not in the list in *Modules > Payment* | The plugin is not installed or is disabled in **Admin > Modules > Plugin Manager** |
| Square is missing at checkout after the plugin was disabled and enabled again | Open **Admin > Modules > Payment** once. Zen Cart then adds it to its list of payment modules again |
| *(Sandbox/Live mode does not match the Application ID)* | Use a sandbox Application ID in sandbox mode, or switch to `Live` |
| Square is not offered at checkout | One of the problems above; or the billing address is outside the *Payment Zone*; or the store has no exchange rate for the currency of the Square location; or the server cannot reach Square |
| The payment method is there, but the card form is empty | The page is not on HTTPS, a Content Security Policy or a browser extension blocks `web.squarecdn.com`, or the Application ID and *Location* belong to different Square accounts. The browser console (F12) shows which |
| *module not loaded due to missing language file* in the admin, or a PHP error about an undefined constant `MODULE_PAYMENT_SQ_WEBPAY_...` | The plugin's language file is missing. Upload the folder `zc_plugins/SquareWebPay/` again |
| The payment method is there, but the card form is missing on the page | Your template has neither of the notifiers `NOTIFY_HTML_HEAD_END` and `NOTIFY_FOOTER_END`. Compare its `common/html_header.php` with the one in `template_default` |
| *This authorisation request is invalid or has expired* | The attempt is older than 15 minutes or was used before. Start again from the admin |
| Square shows an error about the redirect URL | The redirect URL in the Developer Console differs from the one in the module description. Version 2.1 changed it from `squareWebPay_handler.php` to `index.php` |
| After authorising, the browser shows *page not found* or your home page instead of a confirmation | The Developer Console still has the address of `squareWebPay_handler.php`, or the plugin is disabled |
| *Square authorisation failed: the authorisation code could not be exchanged* | The Application Secret is wrong or belongs to the other environment (sandbox or live) |
| Customer message ending in *(SQ-CONFIG)* | Square refused the request, or the module became unusable during checkout. The log file has the reason |
| Customer message ending in *(SQ-TOKEN)* | The order was submitted twice, or the confirmation page was left open for more than an hour. The customer enters the card again |
| *Live payment details are not available* on an order | There is no valid token, or Square cannot be reached. Also shown for an order that was paid through another Square account |
| No *Location* list, only a text field | The module has no valid token yet, or Square cannot be reached |
| The cron command prints nothing and its exit status is 255 | `session.upload_progress.enabled` is on in the command-line PHP. See [Token refresh](#token-refresh-cron) |
| The cron job reports *Could not open input file* or 404 | It still calls `squareWebPay_handler.php`. See [Token refresh](#token-refresh-cron) for the new address |
| The web cron answers 403 | The key is wrong. Copy it again from *Token Refresh Key (web cron)* |

## Log files and alert e-mails

The module writes to `SquareWebPay_YYYY-MM-DD.log` in Zen Cart's `logs` folder. Tokens, secrets, e-mail addresses,
telephone numbers and postal addresses are replaced with `***`. PHP errors are written to Zen Cart's own
`myDEBUG-*.log` files in the same folder.

*Log Mode* decides what is written:

| Log Mode | Log file | E-mail to the store owner |
|---|---|---|
| `Off` | nothing | nothing |
| `Log on Failures` | failures | nothing |
| `Log Always` | everything | nothing |
| `Log on Failures and Email on Failures` | failures | failures |
| `Log Always and Email on Failures` | everything | failures |
| `Email on Failures` | nothing | failures |
| `Email Always` | nothing | everything |

Two e-mails are sent in every mode, because you have to act on them:

* **The access token has expired** and could not be renewed.
* **The outcome of a payment is unknown.** Square did not answer, for example because the connection was lost. The
  module asks Square to cancel the payment, creates no order and lets the customer try again. The e-mail has the
  amount, the customer and the time, so that you can check it in the Square Dashboard.

## Disabling and uninstalling

| What you do | Card payments | Settings and tokens | Refunds from the order page |
|---|---|---|---|
| Set *Enable* to `False` in the module settings | off | kept | still possible |
| **Disable** the plugin in the Plugin Manager | off, unless an old module file is left (see below) | kept | not possible |
| **Uninstall** the plugin in the Plugin Manager | off | deleted | not possible |

**Before you disable or uninstall the plugin, set *Enable* to `False` and wait until nobody is in the middle of a
checkout.** An hour is normally enough. With *Enable* set to `False`, the module itself stops a customer who is about to confirm
a card payment. Once the plugin is disabled or uninstalled, its code no longer runs, and Zen Cart would accept such an order
without a payment. If it has happened, the order shows another payment method or a gift certificate, and no
*Square Transaction Summary*.

**Delete old module files first.** If the installer left `includes/modules/payment/square_webPay.php` of version 1.0.x or 2.0 in
the store, disabling the plugin does not switch card payments off: Zen Cart may then use that old version again. See
[Files the installer leaves in place](#files-the-installer-leaves-in-place).

To stop taking payments for a while, set *Enable* to `False`. The access token is not renewed while the module or the plugin
is off; if it has expired, click **Re-authorise** when you switch it on again. After enabling a disabled plugin, open
**Admin > Modules > Payment** once, so that Zen Cart adds the module to its list again.

To remove the module:

1. Capture or void any authorised payments, and make the refunds you still owe. After the removal you can only do
   that in the Square Dashboard.
2. Set *Enable* to `False` and wait until running checkouts are finished, as described above.
3. In **Admin > Modules > Plugin Manager**, select Square WebPay and click **Un-Install**. This deletes the settings and tokens
   from the database and takes the module out of Zen Cart's list of payment modules.
4. Delete the folder `zc_plugins/SquareWebPay/` from the server.
5. Remove the cron job and the web server rules.
6. Disconnect the application in your Square account, or delete it in the Developer Console.

**What is kept:** the database table `square_payments` (with your table prefix), because it links orders to their
Square payments. If you reinstall the module later, those orders can be refunded again. Drop the table yourself only
if you are sure you do not need it. The log files in `logs/` also stay.

## Known limitations

* Version 2.1 was tested with simulated Square answers, not yet with a real Square account. Make a Sandbox payment and refund
  it before you go live.
* Cards only. Apple Pay, Google Pay, Cash App Pay, Afterpay/Clearpay, gift cards and bank transfers are not included.
* Cards are not saved for later orders.
* A capture is always for the full authorised amount.
* On the 3-page checkout, a coupon or gift certificate entered on the payment page changes the total after the card was
  verified. The customer is charged the correct new total. If the bank asks for another verification, the customer sees
  a message and pays again.
* If a coupon entered on the payment page covers the whole order, the card form still asks for a card. A gift
  certificate that covers the whole order is recognised.
* Live and sandbox share the settings for the token expiry and the refresh token. Re-authorise after switching.
* Only English texts are included. To translate or change them, copy the plugin's `lang.square_webPay.php` to the folder of
  your language **and your template** in the store, for example
  `includes/languages/french/modules/payment/YOUR_TEMPLATE/lang.square_webPay.php`. Without the template folder, the plugin's
  English texts take precedence. Files there survive plugin upgrades.

## Data sent to Square

For your privacy notice: with each payment Square receives the amount and currency, the billing and delivery
addresses, the customer's name, e-mail address and telephone number, the customer ID, and a note with the products
ordered. Card details go from the customer's browser straight to Square.

Your store keeps the Square payment ID, order ID, location and status. With the order it also stores the card brand,
the last four digits and the expiry date, as reported by Square.

## For developers

* **Plugin layout:** the module code is still `square_webPay`, so its settings, past orders and One Page Checkout's setting
  keep working. There is no `admin/` folder, because the plugin has no admin page of its own.
* **Card form script:** an observer (`auto.square_webpay.php`) outputs it at `NOTIFY_HTML_HEAD_END`, or at `NOTIFY_FOOTER_END`
  in templates without that notifier, on `checkout_payment` and `checkout_one`. Page files (`jscript_*.php`) in the plugin
  would stop the checkout in stores whose template has an older copy of `html_header_js_loader.php`.
* **OAuth answer and web cron:** `extra_configures/square_webpay_page.php` gives requests to `index.php` whose `state` starts
  with `sqwebpay-` the page name `square_webpay`, and starts that page with Zen Cart's small `webhook` loader. Square does
  not document whether a Redirect URL may have a query string, so none is used. The page checks the one-time state, sends
  `no-store`, `no-referrer` and `noindex`, and removes a session that was only created for that request.
  `exchangeForToken()` only works once after `consumeOAuthState()` accepted the state on the same object.
* **Checkout:** `selection()` renders `#card-container`; `square_webPay_card_form.php` attaches Square's card form and
  calls `card.tokenize()` with the verification details on submit. `pre_confirmation_check()` keeps the token in the
  session. `before_process()` calls CreatePayment with a new idempotency key. `after_order_create()` writes the
  `square_payments` row and an admin-only history note.
* **Admin:** `admin_notification()` loads the live payment. `_doRefund()`, `_doCapt()` and `_doVoid()` accept POST
  requests only.
* **Amounts** are integers in minor units, with 0, 2 or 3 decimals depending on the currency.
* **Notifier:** `NOTIFY_PAYMENT_SQ_WEBPAY_CONSTRUCTOR`. The 1.0.x name `SQUARE_WEBPAY_CONSTRUCTOR` still fires.
* **Version check:** `MODULE_PAYMENT_SQ_WEBPAY_VERSION` holds the installed version. When it is not the same as
  `square_webPay::VERSION`, the module upgrades its settings once. The plugin installer triggers that; otherwise it happens
  on the next admin page that loads the module.
* **Old files:** `Installer/released_files.txt` lists the files of 1.0.4 and 2.0 with their checksums.

### Rebuilding the bundled SDK

This is only needed to move to another SDK version.

1. In an empty folder, create this `composer.json`:

   ```json
   {
     "require": { "php": ">=8.2", "square/square": "48.0.0.20261216", "guzzlehttp/guzzle": "^7.9" },
     "replace": { "apimatic/core": "*", "apimatic/core-interfaces": "*",
                  "apimatic/unirest-php": "*", "apimatic/jsonmapper": "*" },
     "config": { "platform": { "php": "8.2.0" }, "platform-check": false, "allow-plugins": false,
                 "optimize-autoloader": true, "classmap-authoritative": true, "sort-packages": true }
   }
   ```

2. Run `composer update --no-scripts --no-plugins --no-dev --prefer-dist --optimize-autoloader`.
3. Delete `vendor/square/square/src/Legacy` and the tests and docs of all packages. Keep every `LICENSE` file.
4. In `vendor/square/square/src/Core/Pagination/PaginationHelper.php`, put the call to `setAccessible(true)` inside
   `if (PHP_VERSION_ID < 80100) { ... }`. PHP 8.5 reports that method as deprecated.
5. Run `composer dump-autoload --no-dev --optimize --classmap-authoritative`.
6. Copy the contents of `vendor/` to `catalog/includes/modules/payment/square_webPay/` in the plugin's version folder, and keep the `.htaccess` and
   `index.html` files that are there.

## Changelog

### 2.1 (2.1.0, 2026-12-17)

* Changed after the release, texts only: the note on testing under *Known limitations*, the warning about old files and the
  copyright line. The addresses for
  the OAuth answer and the web cron were checked with the plugin Ultimate URLs 4.0.2 switched on: it does not redirect them.
* The module is now an encapsulated plugin. It is installed, upgraded, disabled and removed with Zen Cart's Plugin Manager,
  and all its files are in `zc_plugins/SquareWebPay/`.
* Installing the plugin takes over the settings, tokens and payment records of 1.0.x and 2.0, and deletes the old files from
  the store's folders. Files that were changed are left in place and named.
* **The OAuth Redirect URL is now the store's `index.php`.** Change it in the Square Developer Console before you authorise
  again.
* **The token refresh has a new address:** `zc_plugins/SquareWebPay/refresh_token.php` on the command line,
  `index.php?main_page=square_webpay&cron=YOUR_KEY` for a web cron. `squareWebPay_handler.php` is gone.
* Uninstalling the plugin deletes the settings and tokens and keeps the `square_payments` table.
* The page for the OAuth answer and the web cron does not start a visitor session.
* Translations belong in the folder of your template.
* The module itself refuses an authorisation code without a valid one-time state, also when a `squareWebPay_handler.php` of
  1.0.x is still in the store.
* The module description shows the full address for the web cron.
* Payments, refunds and the Square SDK are the same as in 2.0.

### 2.0 (2026-12-17)

**Compatibility**

* Runs on Zen Cart 2.2.1 and newer 2.2.x with PHP 8.2, 8.3, 8.4 and 8.5, without warnings or deprecation notices from
  the module.
* Square PHP SDK 17.2.0.20220216 replaced by 48.0.0.20261216 (Square API version 2026-12-16). All calls to Square are
  rewritten for the new SDK.
* The language file uses the Zen Cart 2.x format and is now called `lang.square_webPay.php`.
* The refund, capture and void panel is part of the module. Version 1.0.x used a file of Zen Cart's former Square
  module, which Zen Cart 2.2 no longer includes.
* The database settings of 1.0.x are upgraded automatically.

**Checkout**

* Strong Customer Authentication uses Square's current method, `card.tokenize()` with verification details. The
  deprecated `verifyBuyer()` is no longer used.
* The checkout script is rewritten: no jQuery, messages next to the card form, and no output when the module cannot be
  used.
* Works with One Page Checkout without changing its settings, also when the customer switches between payment methods.
* In stores without One Page Checkout, the page address `checkout_one` no longer ends in a PHP error.
* A gift certificate only replaces the card payment when the amount redeemed covers the order.
* If the module becomes unusable during a checkout, the customer returns to the payment page. No unpaid order is
  created.
* If Square does not answer a payment request, the module asks Square to cancel the payment and alerts the store owner.
* Clear messages for common declines, such as a wrong security code or an expired card.

**Amounts**

* Amounts are calculated in whole minor units, with the right number of decimals for each currency.
* The verified amount and the charged amount come from the same calculation.

**Admin**

* The order page shows the live payment, the refundable balance, the receipt link and the refund IDs.
* New setting *Set Authorised (not captured) Order Status*.
* Partial refunds are checked against the refundable balance and do not change the order status.
* Submitting a refund form twice does not refund twice.
* The location list only shows active locations and keeps the saved value when Square cannot be reached.

**Security**

* The OAuth connection is protected with a one-time `state` value and the admin's security token.
* The module asks Square only for the permissions it needs.
* Refreshing the token over the web needs a secret key. The handler no longer sends
  `Access-Control-Allow-Origin: *`.
* Refund, capture and void only accept the form on the order page.
* Secrets are masked in the admin, in log files and in e-mails.
* Deny rules for the module folders.

**Token refresh**

* The token is renewed about once a week, well before it expires.
* An expired token no longer stops pages with a fatal error and no longer wipes the stored tokens.

### 1.0.4 (October 2022)

* Square's form validation also runs when Square is the only payment method.
* Changed the message and the log entry for a form submitted without card data.

### 1.0.3

* Fixed the saving of the token when it is refreshed.

### 1.0.2

* Support for stores in a sub-folder.
* New locale setting for the language of the card form.
* Clean-up and fixes reported in the Zen Cart forum.

### 1.0.1 (April 2022)

* File for the One Page Checkout plugin.

### 1.0.0 (2022)

* First release. Moved Zen Cart's Square module from the SqPaymentForm library to the Web Payments SDK.

## Credits and licence

* **Original author:** @proseLA, [mxworks.cc](https://mxworks.cc), known as
  [carlwhat](https://www.zen-cart.com/member.php?17577-carlwhat) in the Zen Cart forum. Versions 1.0.0 to 1.0.4,
  copyright 2022 proseLA. The original author asks users of the module to
  [consider a donation](https://www.dropbox.com/s/jfm0333ub1pyt3j/mxWorks_qpr_venmo.jpg?dl=0).
* **Versions 2.x:** maintained by Progressive Robot.
* Based on the Square module that used to be part of Zen Cart. Some portions of the code may be copyrighted and
  licensed by [Zen Cart](https://www.zen-cart.com/).
* **Licence:** MIT, see `license.txt`. The bundled libraries are also under the MIT licence, see
  `THIRD-PARTY-LICENSES.txt`.
* **Support:** the Zen Cart forum.

Square is a trademark of Block, Inc. This module is not made or endorsed by Square.
