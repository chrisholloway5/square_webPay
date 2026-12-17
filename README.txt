Square WebPay 2.0 for Zen Cart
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
2. Upload the CONTENTS of for_upload/ to the folder your store is installed in.
3. OpenLiteSpeed and Nginx only: add the rules from README.md, "Protecting the
   module folders". Apache uses the bundled .htaccess files.
4. Admin > Modules > Payment > Square WebPay > Install.
5. Enter the Application ID and the Application Secret from the Square Developer
   Console, and save.
6. On the OAuth page of the Developer Console, set the Redirect URL to
       https://www.example.com/squareWebPay_handler.php
   with your own domain. After step 5 the module description shows the
   exact address (select the module, but do not click Edit).
7. Click the authorise link in the module description and allow access in Square.
8. Edit the module again and choose the Location. Its currency is the one that
   customers are charged in.
9. Set up the daily token refresh (below) and place a test order.

UPGRADING FROM 1.0.x
Your settings and tokens are kept. Do NOT click Remove or Install.
1. Back up your files and your database. Choose a quiet moment or switch on
   Down for Maintenance: card payments do not work until step 4 is done.
2. On the server, DELETE the old SDK folder completely:
       includes/modules/payment/square_webPay/
3. DELETE the old language file:
       includes/languages/english/modules/payment/square_webPay.php
   (and copies of it for your template or for other languages).
4. Upload the contents of for_upload/ and overwrite the existing files.
5. OpenLiteSpeed and Nginx only: add the rules from README.md.
6. Open Admin > Modules > Payment once. The module upgrades itself.
   "Installed Version" then shows 2.0.
7. A web cron now needs ?cron=YOUR_KEY (below). A command-line cron job does not
   change.
8. Recommended: click "Re-authorise" in the module description.
9. Place a test order.

TOKEN REFRESH (ONCE A DAY)
Command line:
    15 3 * * * /usr/bin/php /full/path/to/your/store/squareWebPay_handler.php
  Use the same PHP version as your web server.
  Run the job as the user that owns the website files (for example with
  crontab -u USER -e), not as root. Otherwise the website may not be able to
  write to the log file of that day.
  Exit status 0 = fine, 1 = problem. Run the command once by hand to see the
  result line.
  If it prints nothing and the exit status is 255, add this after "php":
    -d session.upload_progress.enabled=0
Web cron:
    https://www.example.com/squareWebPay_handler.php?cron=YOUR_KEY
  YOUR_KEY is the "Token Refresh Key (web cron)" in the module settings.
Not needed if you use a personal access token (see README.md).

IF SOMETHING DOES NOT WORK
- The module title in Admin > Modules > Payment shows most setup problems.
- Log files: logs/SquareWebPay_YYYY-MM-DD.log
- See "Troubleshooting" in README.md.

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
Version 2.0 is maintained by Progressive Robot.
MIT licence, see license.txt. Bundled libraries: THIRD-PARTY-LICENSES.txt.
Support: the Zen Cart forum.
