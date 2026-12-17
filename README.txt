Square WebPay 2.1 for Zen Cart
==============================

Credit and debit card payments with Square (Web Payments SDK).
For Zen Cart 2.2.1 or a newer 2.2.x, and PHP 8.2 - 8.5.

The full instructions are in README.md, and as a web page in docs/index.html.

REQUIREMENTS
- Zen Cart 2.2.1 or a newer 2.2.x (tested on 2.2.2). It does not work on 2.2.0
  or older.
- PHP 8.2, 8.3, 8.4 or 8.5 with the extensions curl, json, mbstring and openssl
- A storefront on HTTPS
- A Square account and an application in the Square Developer Console
  (https://developer.squareup.com/apps)
- A daily cron job or web cron for the token refresh

NEW INSTALLATION
1. Back up your files and your database.
2. Upload the folder zc_plugins/SquareWebPay/ into your store's zc_plugins/
   folder.
3. OpenLiteSpeed and Nginx only: add the rule from README.md, "Protecting the
   plugin folder". On Apache, Zen Cart has done that already.
4. Admin > Modules > Plugin Manager > Square WebPay > Install.
5. Admin > Modules > Payment > Square WebPay > Install.
6. Enter the Application ID and the Application Secret from the Square Developer
   Console, and save.
7. On the OAuth page of the Developer Console, set the Redirect URL to
       https://www.example.com/index.php
   with your own domain (and folder, if the store is in one). After step 6 the
   module description shows the exact address (select the module, but do not
   click Edit).
8. Click the authorise link in the module description and allow access in
   Square.
9. Edit the module again and choose the Location. Its currency is the one that
   customers are charged in.
10. Set up the daily token refresh (below) and place a test order.
Version 2.1 was tested with simulated Square answers, not yet with a real
Square account. Make a Sandbox payment and refund it before you go live.

UPGRADING FROM 1.0.x OR 2.0
Your settings, tokens and payment records are kept. Do NOT click Remove or
Install in Modules > Payment.
1. Back up your files and your database.
2. Upload the folder zc_plugins/SquareWebPay/ into your store's zc_plugins/
   folder.
3. OpenLiteSpeed and Nginx only: add the rule from README.md.
4. Choose a quiet moment and set Admin > Configuration > Website Maintenance >
   "Down for Maintenance" to true. A customer who confirms a card payment at
   the moment of the installation could otherwise get an unpaid order.
5. Admin > Modules > Plugin Manager > Square WebPay > Install.
   This takes over the settings and deletes the files of the old version,
   including squareWebPay_handler.php. Files that somebody changed, or that the
   web server may not delete, are named in a message. Delete them yourself.
   SECURITY: if squareWebPay_handler.php is still in the store's main folder,
   delete it straight away. With 1.0.x, strangers could use it to connect your
   store to their own Square account.
   Then set "Down for Maintenance" back to false.
6. Change your cron job to the new address (below). The old one stops working.
7. In the Square Developer Console, change the Redirect URL to
       https://www.example.com/index.php
   Your current token keeps working; the address is used when you authorise.
8. Open Admin > Modules > Payment. "Installed Version" shows 2.1.0.
9. Place a test order.

UPGRADING TO A LATER VERSION OF THE PLUGIN
Upload the new folder over the old one, then Admin > Modules > Plugin Manager >
Square WebPay > Upgrade Available. The cron job and the Redirect URL stay the
same.

TOKEN REFRESH (ONCE A DAY)
Command line (one line):
    15 3 * * * /usr/bin/php
      /full/path/to/your/store/zc_plugins/SquareWebPay/refresh_token.php
  Use the same PHP version as your web server.
  Run the job as the user that owns the website files (for example with
  crontab -u USER -e), not as root. Otherwise the website may not be able to
  write to the log file of that day.
  Exit status 0 = fine, 1 = problem. Run the command once by hand to see the
  result line.
  If it prints nothing and the exit status is 255, add this after "php":
    -d session.upload_progress.enabled=0
Web cron:
    https://www.example.com/index.php?main_page=square_webpay&cron=YOUR_KEY
  YOUR_KEY is the "Token Refresh Key (web cron)" in the module settings.
Not needed if you use a personal access token (see README.md).

DISABLING AND UNINSTALLING
First set "Enable Square WebPay Module" to False, and wait until nobody is in
the middle of a checkout (an hour is normally enough). Once the plugin is
disabled or uninstalled, its code no longer runs, and a customer who is about
to confirm a card payment would get an order that was not paid.
If the installer left files of the old version in the store, delete them before
you disable the plugin. Otherwise Zen Cart may use the old version again.
Then: Admin > Modules > Plugin Manager > Square WebPay > Un-Install. This
deletes the settings and tokens. The table square_payments is kept, because it
links your orders to their Square payments. Then delete
zc_plugins/SquareWebPay/ and the cron job.

IF SOMETHING DOES NOT WORK
- The module title in Admin > Modules > Payment shows most setup problems.
- Log files: logs/SquareWebPay_YYYY-MM-DD.log
- See "Troubleshooting" in README.md.

CHANGES IN 2.1 (2.1.0, 2026-12-17)
- Encapsulated plugin, installed with Zen Cart's Plugin Manager.
- Takes over the settings of 1.0.x and 2.0 and removes their files.
- New OAuth Redirect URL: the store's index.php.
- New addresses for the token refresh. squareWebPay_handler.php is gone.
- An authorisation without a valid one-time state is refused by the module
  itself, even if the old squareWebPay_handler.php is still in the store.
- Payments, refunds and the Square SDK are the same as in 2.0.

CHANGES IN 2.0 (2026-12-17)
- Runs on Zen Cart 2.2.1 and newer 2.2.x with PHP 8.2 - 8.5.
- Square PHP SDK 48.0.0.20261216 replaces SDK 17.2.
- Strong Customer Authentication (3-D Secure) with Square's current method.
- The refund, capture and void panel on the order page is part of the module.
- Safer OAuth connection, token refresh, refunds and logging.
- Works with One Page Checkout without changing its settings.
- The settings of 1.0.x are upgraded automatically.
The full changelog is in README.md.

CREDITS AND LICENCE
Original author: @proseLA, https://mxworks.cc (versions 1.0.0 to 1.0.4).
Versions 2.x are maintained by Progressive Robot.
MIT licence, see license.txt. Bundled libraries: THIRD-PARTY-LICENSES.txt.
Support: the Zen Cart forum.
