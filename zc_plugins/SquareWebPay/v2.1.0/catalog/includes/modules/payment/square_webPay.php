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
 *  Square payments module (Square Web Payments SDK + Square PHP SDK)
 *
 *  10/2022  project: square_webPay v1.0.4 file: square_webPay.php
 *  12/2026  v2.0: Zen Cart 2.2.1+ / PHP 8.2 - 8.5 port.
 *           - Square PHP SDK 48.0.0.20261216 (new-generation API, Square-Version 2026-12-16),
 *             vendored in the folder square_webPay/ next to this file and only loaded when needed.
 *           - SCA: verification details are passed to card.tokenize() (verifyBuyer() is deprecated).
 *           - OAuth state verification, secret redaction in logs, POST-only admin actions,
 *             integer minor-unit money handling, module-owned admin notification.
 *  12/2026  v2.1.0: encapsulated plugin (zc_plugins/SquareWebPay).  The OAuth redirect URL is the store's
 *           index.php and the web cron is the plugin's page 'square_webpay' (they were squareWebPay_handler.php).
 *           See README.md (CHANGELOG section) for the full list.
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (!defined('TABLE_SQUARE_PAYMENTS')) {
    define('TABLE_SQUARE_PAYMENTS', DB_PREFIX . 'square_payments');
}

use Square\SquareClient;
use Square\Environments;
use Square\Exceptions\SquareApiException;
use Square\Types\Address;
use Square\Types\Money;
use Square\Payments\Requests\CreatePaymentRequest;
use Square\Payments\Requests\CompletePaymentRequest;
use Square\Payments\Requests\CancelPaymentsRequest;
use Square\Payments\Requests\CancelPaymentByIdempotencyKeyRequest;
use Square\Payments\Requests\GetPaymentsRequest;
use Square\Refunds\Requests\RefundPaymentRequest;
use Square\Orders\Requests\BatchGetOrdersRequest;
use Square\OAuth\Requests\ObtainTokenRequest;

/**
 * Square WebPay payment module class
 */
class square_webPay extends base
{
    /**
     * Version of this module, stored in MODULE_PAYMENT_SQ_WEBPAY_VERSION.  upgrade() runs whenever the stored
     * value is not exactly this string (no stored value = 1.0.x).
     */
    public const VERSION = '2.1.0';
    /** Start of every OAuth state value: lets the plugin recognise Square's answer on index.php (see extra_configures/). */
    public const OAUTH_STATE_PREFIX = 'sqwebpay-';
    /** Folder name of the plugin in zc_plugins/. */
    public const PLUGIN_KEY = 'SquareWebPay';
    /** Version of the vendored Square PHP SDK (informational; avoids loading the SDK just to display it). */
    public const SDK_VERSION = '48.0.0.20261216';
    /** Least-privilege OAuth permissions needed by this module. */
    public const OAUTH_SCOPES = 'MERCHANT_PROFILE_READ PAYMENTS_READ PAYMENTS_WRITE ORDERS_READ';
    /** Placeholder token shipped as a default by 1.0.x; treated as "no token". */
    protected const LEGACY_PLACEHOLDER_TOKEN = 'sandbox-sq0atb-abcdefghijklmnop';
    /** ISO 4217 currencies with 0 or 3 minor-unit digits (all others use 2). */
    protected const ZERO_DECIMAL_CURRENCIES = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
    protected const THREE_DECIMAL_CURRENCIES = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];
    /** unusableReason value for a token that is about to expire (hidden from new checkouts, still usable). */
    protected const REASON_TOKEN_EXPIRING = 'token-expiring';

    /** @var string internal 'code' name used to designate "this" payment module */
    public string $code = 'square_webPay';
    /** @var string plugin version number */
    public string $moduleVersion = self::VERSION;
    /** @var string displayed name for this payment method */
    public string $title = '';
    /** @var string admin-display details for this payment method */
    public string $description = '';
    /** @var bool whether this module shows or not */
    public bool $enabled = false;
    /** @var int|null display-order of this module to customers; null when not installed */
    public ?int $sort_order = null;
    /** @var int order status to be used for orders paid with this module */
    public int $order_status = 0;
    /** @var bool card data is collected by Square's hosted fields, never on this site */
    public bool $collectsCardDataOnsite = false;

    /** transaction details of the completed payment */
    public string $transaction_id = '';
    public string $transaction_messages = '';
    public string $auth_code = '';
    protected string $transaction_date = '';
    protected string $payment_status = '';
    protected string $currency_comment = '';
    protected string $location_id = '';
    protected string $charged_text = '';
    protected bool $orderRecorded = false;

    /** @var int|null result of check() */
    protected ?int $_check = null;
    protected string $token = '';
    protected bool $sandbox = false;
    protected bool $envMismatch = false;
    protected bool $configured = false;
    /** @var string storefront: why the module is not usable ('' = usable), see blockingReason() */
    protected string $unusableReason = '';
    protected string $logDir = '';
    /** @var array|null resolved Square location ['id','name','currency']; [] = lookup failed */
    protected ?array $location = null;
    /** @var bool|null cached result of loadSdk() */
    protected static ?bool $sdkLoaded = null;
    /** @var bool upgrade() already ran in this request (the VERSION constant keeps its old value until the next page load) */
    protected static bool $upgradeDone = false;
    /** @var array<string, object> Square API clients for this request, keyed 'token' / 'oauth' */
    protected array $clients = [];
    /** @var bool consumeOAuthState() accepted a state; good for one exchangeForToken() */
    protected bool $oauthStateVerified = false;

    /** @param bool $setup_only used by the plugin installer: upgrade the stored settings, nothing else */
    public function __construct(bool $setup_only = false)
    {
        global $order;

        $this->code = 'square_webPay';
        $this->title = (IS_ADMIN_FLAG === true) ? MODULE_PAYMENT_SQ_WEBPAY_TEXT_ADMIN_TITLE : MODULE_PAYMENT_SQ_WEBPAY_TEXT_CATALOG_TITLE;
        $this->description = '<strong>Square WebPay ' . $this->moduleVersion . '</strong>';
        $this->logDir = defined('DIR_FS_LOGS') ? rtrim(DIR_FS_LOGS, '/') : '';
        $this->sort_order = defined('MODULE_PAYMENT_SQ_WEBPAY_SORT_ORDER') ? (int)MODULE_PAYMENT_SQ_WEBPAY_SORT_ORDER : null;
        if (defined('SQ_WEBPAY_UNINSTALLING')) {
            $this->sort_order = null; // the plugin was uninstalled in this request; its constants still exist
        }

        // -----
        // Not installed: nothing else to do (no SDK load, no database access).
        //
        if ($this->sort_order === null) {
            $this->enabled = false;
            if (IS_ADMIN_FLAG === true) {
                $this->description .= '<br><br>' . MODULE_PAYMENT_SQ_WEBPAY_TEXT_DESCRIPTION;
                if (!self::sdkAvailable()) {
                    $this->title .= '<span class="alert">' . MODULE_PAYMENT_SQ_WEBPAY_ALERT_SDK_MISSING . '</span>';
                    $this->description .= '<br><br>' . MODULE_PAYMENT_SQ_WEBPAY_TEXT_SDK_MISSING;
                }
            }
            return;
        }

        if ($setup_only) {
            $this->upgrade();
            return;
        }

        $this->enabled = (self::cfg('MODULE_PAYMENT_SQ_WEBPAY_STATUS') === 'True');

        $app_id = self::cfg('MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_ID');
        $app_is_sandbox = str_starts_with($app_id, 'sandbox-');
        $mode_is_sandbox = (self::cfg('MODULE_PAYMENT_SQ_WEBPAY_TESTING_MODE', 'Live') === 'Sandbox');
        $this->configured = !in_array($app_id, ['', 'sq0idp-'], true);
        $this->sandbox = ($app_is_sandbox || $mode_is_sandbox);
        $this->envMismatch = ($this->configured && $mode_is_sandbox && !$app_is_sandbox);

        $this->token = $this->sandbox ? self::cfg('MODULE_PAYMENT_SQ_WEBPAY_SANDBOX_TOKEN') : self::cfg('MODULE_PAYMENT_SQ_WEBPAY_ACCESS_TOKEN');
        if ($this->token === self::LEGACY_PLACEHOLDER_TOKEN) {
            $this->token = '';
        }

        // -----
        // Order-status for this payment's orders: 'authorize' leaves the order pending until captured.
        //
        $this->order_status = $this->statusFor(self::cfg('MODULE_PAYMENT_SQ_WEBPAY_TRANSACTION_TYPE') === 'authorize' ? 'APPROVED' : 'COMPLETED');

        if (IS_ADMIN_FLAG === true) {
            $this->upgrade();
            if (($_GET['sqwebpay_oauth'] ?? '') === '1' && ($_GET['module'] ?? '') === $this->code && self::currentAdminPage() === FILENAME_MODULES) {
                $this->startOAuthAuthorization();
            }
            $this->buildAdminTitleAndDescription();

            // -----
            // On the admin Orders page keep the module "enabled" so that existing Square orders can still be
            // viewed, refunded, captured or voided even when the module is switched off for new checkouts.
            //
            if (self::currentAdminPage() === FILENAME_ORDERS) {
                $this->enabled = true;
            }
            if ($this->enabled && $this->configured && $this->token !== '') {
                $this->adminTokenRefreshCheck();
            }
        } else {
            // -----
            // Storefront: the module can't work without the SDK, a valid token and a matching environment.
            // A token that expires within 5 minutes hides the module from new checkouts only.
            //
            $reason = match (true) {
                !$this->enabled => 'the module is disabled',
                !$this->configured => 'no Application ID is set',
                $this->token === '' => 'no access token is stored',
                $this->envMismatch => 'Sandbox mode is set with a production Application ID',
                !self::sdkAvailable() => 'the Square SDK is missing or PHP is too old',
                self::hasLegacyCardForm() => 'the card form script of version 1.0.x is still in includes/modules/pages/checkout_payment/',
                $this->isTokenExpired('now') => 'the access token has expired',
                $this->isTokenExpired() => self::REASON_TOKEN_EXPIRING,
                default => '',
            };
            if ($reason !== '') {
                $this->enabled = false;
                $this->unusableReason = $reason;
            }
        }

        $this->notify('NOTIFY_PAYMENT_SQ_WEBPAY_CONSTRUCTOR');
        $this->notify('SQUARE_WEBPAY_CONSTRUCTOR'); // pre-2.0 notifier name, kept for existing observers

        if ($this->enabled && IS_ADMIN_FLAG !== true && isset($order) && is_object($order)) {
            $this->update_status();
        }

        // -----
        // Once the customer has chosen this module, it must stay registered on the confirmation and
        // checkout_process pages: Zen Cart skips the payment of a selected module that is not enabled there and
        // still creates the order (recorded as a gift-certificate payment).  pre_confirmation_check() and
        // before_process() refuse to continue instead, unless the only problem is a token that is about to expire.
        //
        if (IS_ADMIN_FLAG !== true && $this->enabled === false && $this->isCheckoutInProgress()) {
            $this->enabled = true;
        }
    }

    /** The customer selected this module and is on a page that confirms or processes the payment. */
    protected function isCheckoutInProgress(): bool
    {
        $page = (string)($GLOBALS['current_page_base'] ?? ($_GET['main_page'] ?? ''));
        return ($_SESSION['payment'] ?? '') === $this->code
            && in_array($page, ['checkout_confirmation', 'checkout_one_confirmation', 'checkout_process'], true);
    }

    /** Why a payment can't be taken now ('' = it can). */
    protected function blockingReason(): string
    {
        return ($this->unusableReason === self::REASON_TOKEN_EXPIRING) ? '' : $this->unusableReason;
    }

    /** Fail the checkout when the module became unusable after the customer selected it. */
    protected function failIfBlocked(string $context): void
    {
        $reason = $this->blockingReason();
        if ($reason === '') {
            return;
        }
        $this->logTransactionData($context, null, null, true, 'Checkout stopped: ' . $reason . '.');
        $this->failCheckout(MODULE_PAYMENT_SQ_WEBPAY_TEXT_MISCONFIGURATION);
    }

    // =========================================================================
    // Generic helpers
    // =========================================================================

    /** Read a configuration/constant value as a string, with a default when it's not defined. */
    protected static function cfg(string $key, string $default = ''): string
    {
        return defined($key) ? (string)constant($key) : $default;
    }

    /** Order status for a Square payment status: APPROVED (authorised) or COMPLETED (paid). */
    protected function statusFor(string $payment_status): int
    {
        $key = ($payment_status === 'APPROVED') ? 'MODULE_PAYMENT_SQ_WEBPAY_PENDING_STATUS_ID' : 'MODULE_PAYMENT_SQ_WEBPAY_ORDER_STATUS_ID';
        $status = (int)self::cfg($key, '0');
        return ($status > 0) ? $status : (int)self::cfg('DEFAULT_ORDERS_STATUS_ID', '1');
    }

    /** The current admin page name without extension (e.g. 'modules', 'orders'). */
    protected static function currentAdminPage(): string
    {
        $page = (string)($GLOBALS['PHP_SELF'] ?? ($_SERVER['SCRIPT_NAME'] ?? ''));
        return pathinfo(basename($page), PATHINFO_FILENAME);
    }

    /** Is the vendored SDK present and usable (checked without loading it)? */
    public static function sdkAvailable(): bool
    {
        return PHP_VERSION_ID >= 80200 && is_file(__DIR__ . '/square_webPay/autoload.php');
    }

    /** Load the vendored Square SDK (once). */
    public static function loadSdk(): bool
    {
        if (self::$sdkLoaded !== null) {
            return self::$sdkLoaded;
        }
        self::$sdkLoaded = false;
        if (!self::sdkAvailable()) {
            return false;
        }
        require_once __DIR__ . '/square_webPay/autoload.php';
        self::$sdkLoaded = class_exists(SquareClient::class);
        return self::$sdkLoaded;
    }

    /**
     * Square API client. $with_token = false gives an unauthenticated client (OAuth ObtainToken).
     * A pre-configured Guzzle client is injected because the SDK's own 'timeout' option is not
     * applied to Guzzle (and raises a warning) in SDK 45-48.
     */
    protected function getClient(bool $with_token = true): ?SquareClient
    {
        if (!self::loadSdk()) {
            return null;
        }
        if ($with_token && $this->token === '') {
            return null;
        }
        $key = $with_token ? 'token' : 'oauth';
        if (isset($this->clients[$key])) {
            return $this->clients[$key];
        }
        $http = new \GuzzleHttp\Client(['timeout' => 30, 'connect_timeout' => 10]);
        return $this->clients[$key] = new SquareClient(
            token: $with_token ? $this->token : '',
            options: [
                'baseUrl' => $this->sandbox ? Environments::Sandbox->value : Environments::Production->value,
                'client' => $http,
                'maxRetries' => 2,
            ]
        );
    }

    /**
     * Main files of the older, non-plugin releases that are still in the store's own folders although this is the
     * plugin (the installer leaves changed files in place).  Files of the old SDK and support folders are not checked.  Paths below the store's root folder.
     *
     * @return list<string>
     */
    public static function oldFilesLeft(): array
    {
        return array_values(array_filter([
            'squareWebPay_handler.php',
            'includes/languages/english/modules/payment/lang.square_webPay.php',
            'includes/languages/english/modules/payment/square_webPay.php',
            'includes/modules/pages/checkout_one/header_php_square_webPay.php',
            'includes/modules/pages/checkout_one/jscript_square_webPay.php',
            'includes/modules/pages/checkout_payment/jscript_square_webPay.php',
            'includes/modules/payment/square_webPay.php',
        ], static fn(string $file): bool => is_file(self::cfg('DIR_FS_CATALOG') . $file)));
    }

    /**
     * Is the card form script of 1.0.x still in the store?  Zen Cart would run it on the payment page, where it stops
     * the page with a PHP error as soon as this module is enabled.  (The 2.0 script is harmless: only one is output.)
     */
    protected static function hasLegacyCardForm(): bool
    {
        $file = self::cfg('DIR_FS_CATALOG') . 'includes/modules/pages/checkout_payment/jscript_square_webPay.php';
        return is_file($file) && !str_contains((string)@file_get_contents($file), 'SQ_WEBPAY_JS_EMITTED');
    }

    /** Full path of the command-line token refresh.  It has no version number in it, so cron jobs survive plugin upgrades. */
    public static function refreshScript(): string
    {
        return self::cfg('DIR_FS_CATALOG') . 'zc_plugins/' . self::PLUGIN_KEY . '/refresh_token.php';
    }

    /** Address of the web cron (the plugin's own page), without the key. */
    public static function webCronUrl(): string
    {
        return self::redirectUrl() . '?main_page=square_webpay&cron=';
    }

    /**
     * The OAuth Redirect URL: the store's index.php, without a query string, because Square does not document whether a
     * registered address may have one.  The plugin recognises Square's answer by its 'state' and shows the
     * page 'square_webpay' (extra_configures/square_webpay_page.php).
     */
    public static function redirectUrl(): string
    {
        if (IS_ADMIN_FLAG === true) {
            $server = self::cfg('HTTPS_CATALOG_SERVER') !== '' ? self::cfg('HTTPS_CATALOG_SERVER') : self::cfg('HTTP_CATALOG_SERVER');
        } else {
            $server = self::cfg('HTTPS_SERVER') !== '' ? self::cfg('HTTPS_SERVER') : self::cfg('HTTP_SERVER');
        }
        $dir = trim(self::cfg('DIR_WS_HTTPS_CATALOG', self::cfg('DIR_WS_CATALOG', '/')), '/');
        return rtrim($server, '/') . '/' . ($dir === '' ? '' : $dir . '/') . 'index.php';
    }

    /** HTML-escape for output. */
    protected static function e(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    // =========================================================================
    // Money helpers (integer minor units; ISO 4217 exponent as used by Square)
    // =========================================================================

    public static function currencyDecimals(string $currency_code): int
    {
        $currency_code = strtoupper($currency_code);
        if (in_array($currency_code, self::ZERO_DECIMAL_CURRENCIES, true)) {
            return 0;
        }
        if (in_array($currency_code, self::THREE_DECIMAL_CURRENCIES, true)) {
            return 3;
        }
        return 2;
    }

    /**
     * Convert a major-unit amount to integer minor units, rounding half away from zero on the
     * decimal representation (identical results on PHP 8.2-8.5; PHP 8.4 changed round()'s pre-rounding).
     */
    public static function toMinorUnits(float|int|string $amount, int $decimals): int
    {
        if (is_string($amount)) {
            $text = trim($amount);
            if (!preg_match('/^-?\d+(\.\d+)?$/', $text)) {
                throw new \InvalidArgumentException('Invalid monetary amount');
            }
        } else {
            if (!is_finite((float)$amount)) {
                throw new \InvalidArgumentException('Invalid monetary amount');
            }
            $text = sprintf('%.10F', (float)$amount);
        }
        $negative = str_starts_with($text, '-');
        [$int, $frac] = array_pad(explode('.', ltrim($text, '-'), 2), 2, '');
        $frac = str_pad($frac, $decimals + 1, '0');
        $minor = (int)(ltrim($int, '0') . substr($frac, 0, $decimals));
        if ((int)$frac[$decimals] >= 5) {
            $minor++;
        }
        return ($negative && $minor !== 0) ? -$minor : $minor;
    }

    /** Integer minor units to a plain decimal string (1234, 2 => '12.34'). */
    public static function minorToDecimal(int $minor, int $decimals): string
    {
        $digits = str_pad((string)abs($minor), $decimals + 1, '0', STR_PAD_LEFT);
        $text = ($decimals === 0) ? $digits : substr($digits, 0, -$decimals) . '.' . substr($digits, -$decimals);
        return ($minor < 0 ? '-' : '') . $text;
    }

    /** Human readable money, independent of the store's currency table: '1,234.56 GBP'. */
    public static function formatMinor(int $minor, string $currency_code): string
    {
        $decimals = self::currencyDecimals($currency_code);
        $text = self::minorToDecimal($minor, $decimals);
        [$int, $frac] = array_pad(explode('.', ltrim($text, '-'), 2), 2, '');
        $int = number_format((int)$int, 0, '.', ',');
        return ($minor < 0 ? '-' : '') . $int . ($frac !== '' ? '.' . $frac : '') . ' ' . strtoupper($currency_code);
    }

    /**
     * Parse an admin-entered amount to minor units.  Accepted: digits with an optional fraction of at most the
     * currency's decimals, written '1234.56', '1,234.56', '12,50' or '1.234,56', optionally with a currency symbol
     * or ISO code before or after it.  Anything else (signs, letters, misplaced separators) returns null.
     */
    public static function parseAdminAmount(string $raw, int $decimals): ?int
    {
        $text = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8')); // the admin sanitizer may have encoded it
        $text = (string)preg_replace(['/^(?:\p{Sc}|[A-Za-z]{3})\s*/u', '/\s*(?:\p{Sc}|[A-Za-z]{3})$/u'], '', $text, 1);
        if ($text === '' || strlen($text) > 20) {
            return null;
        }
        $fraction = ($decimals > 0) ? '(?:\.(\d{1,' . $decimals . '}))?' : '';
        if (preg_match('/^(\d+|\d{1,3}(?:,\d{3})+)' . $fraction . '$/', $text, $m)) {
            // 1234 | 1234.56 | 1,234.56
            $int = str_replace(',', '', $m[1]);
            $frac = $m[2] ?? '';
        } elseif ($decimals > 0 && preg_match('/^(\d+|\d{1,3}(?:\.\d{3})+),(\d{1,' . $decimals . '})$/', $text, $m)) {
            // decimal comma: 12,50 | 1.234,56
            $int = str_replace('.', '', $m[1]);
            $frac = $m[2];
        } else {
            return null;
        }
        return self::toMinorUnits($int . ($frac !== '' ? '.' . $frac : ''), $decimals);
    }

    /**
     * Amount and currency that will be charged for the current $order: the order total (which Zen Cart
     * keeps in the store's default currency) converted to the currency of the Square location using the
     * store's exchange rate.  Used for BOTH the browser (SCA verification details) and before_process().
     *
     * @return array{currency: string, decimals: int, minor: int, amount: string}|null
     */
    public function getChargeAmountAndCurrency(?array $location = null): ?array
    {
        global $order, $currencies;

        if (!isset($order) || !is_object($order) || !isset($order->info['total']) || !is_numeric($order->info['total'])) {
            return null;
        }
        $location = $location ?? $this->getLocationDetails();
        if (empty($location['currency'])) {
            return null;
        }
        $currency_code = strtoupper($location['currency']);
        $total = (float)$order->info['total'];

        if ($currency_code === self::cfg('DEFAULT_CURRENCY')) {
            $amount = $total;
        } elseif (isset($currencies) && is_object($currencies) && $currencies->is_set($currency_code)) {
            $amount = $total * (float)$currencies->get_value($currency_code);
        } else {
            // the store has no exchange rate for the Square location's currency
            return null;
        }
        $decimals = self::currencyDecimals($currency_code);
        $minor = self::toMinorUnits($amount, $decimals);
        if ($minor <= 0) {
            return null;
        }
        return [
            'currency' => $currency_code,
            'decimals' => $decimals,
            'minor' => $minor,
            'amount' => self::minorToDecimal($minor, $decimals),
        ];
    }

    // =========================================================================
    // Storefront
    // =========================================================================

    /** Zone restriction plus a check that the Square location/currency can be resolved. */
    public function update_status(): void
    {
        global $order, $db;

        if ($this->enabled === false || !isset($order) || !is_object($order)) {
            return;
        }

        $zone = (int)self::cfg('MODULE_PAYMENT_SQ_WEBPAY_ZONE', '0');
        if ($zone > 0 && isset($order->billing['country']['id'])) {
            $check_flag = false;
            $checks = $db->Execute(
                "SELECT zone_id FROM " . TABLE_ZONES_TO_GEO_ZONES . "
                  WHERE geo_zone_id = " . $zone . "
                    AND zone_country_id = " . (int)$order->billing['country']['id'] . "
                  ORDER BY zone_id"
            );
            foreach ($checks as $check) {
                if ((int)$check['zone_id'] < 1 || (int)$check['zone_id'] === (int)($order->billing['zone_id'] ?? 0)) {
                    $check_flag = true;
                    break;
                }
            }
            if ($check_flag === false) {
                $this->enabled = false;
                $this->unusableReason = 'the billing address is outside the payment zone';
                return;
            }
        }

        // a location that can't be resolved, or whose currency has no store exchange rate, would fail at payment time
        if (isset($order->info['total']) && (float)$order->info['total'] > 0 && $this->getChargeAmountAndCurrency() === null) {
            $this->enabled = false;
            $this->unusableReason = 'the Square location (or a store exchange rate for its currency) is not available';
        }
    }

    public function javascript_validation(): string
    {
        return '';
    }

    public function selection(): array
    {
        // a fresh payment page always needs a fresh card token
        unset($_SESSION['square_webPay']);

        $charge = $this->getChargeAmountAndCurrency();
        $data = '';
        if ($charge !== null) {
            $data = ' data-sq-amount="' . self::e($charge['amount']) . '" data-sq-currency="' . self::e($charge['currency']) . '"';
        }
        $field = '';
        if (MODULE_PAYMENT_SQ_WEBPAY_TEXT_NOTICES_TO_CUSTOMER !== '') {
            $field .= '<p class="sq-webpay-notice">' . MODULE_PAYMENT_SQ_WEBPAY_TEXT_NOTICES_TO_CUSTOMER . '</p>';
        }
        $field .= '<div id="card-container" class="sq-webpay-card"' . $data . '></div>'
            . '<div id="sq-webpay-errors" class="sq-webpay-errors messageStackError" role="alert" aria-live="assertive" style="display:none"></div>'
            . '<noscript><p class="sq-webpay-noscript">' . self::e(MODULE_PAYMENT_SQ_WEBPAY_TEXT_JS_REQUIRED) . '</p></noscript>';

        return [
            'id' => $this->code,
            'module' => $this->title,
            'fields' => [
                ['title' => '', 'field' => $field],
            ],
        ];
    }

    /**
     * Configuration for the checkout JavaScript (square_webPay_support/square_webPay_card_form.php). The values are emitted with
     * json_encode(JSON_HEX_*), never concatenated into JavaScript source.
     */
    public function getJsConfig(): ?array
    {
        global $order;

        if ($this->enabled !== true || !isset($order) || !is_object($order)) {
            return null;
        }
        $location = $this->getLocationDetails();
        if ($location === null) {
            return null;
        }
        $charge = $this->getChargeAmountAndCurrency($location);
        if ($charge === null) {
            return null;
        }
        return [
            'code' => $this->code,
            'appId' => self::cfg('MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_ID'),
            'locationId' => $location['id'],
            'jsUrl' => $this->sandbox ? 'https://sandbox.web.squarecdn.com/v1/square.js' : 'https://web.squarecdn.com/v1/square.js',
            'locale' => $this->getLocale(),
            'amount' => $charge['amount'],
            'currencyCode' => $charge['currency'],
            'decimals' => $charge['decimals'],
            'displayRate' => $this->getDisplayToChargeRate($charge['currency']),
            'displayTotal' => $this->getDisplayTotal(),
            'intent' => 'CHARGE',
            'billingContact' => $this->getBillingContact(),
            'text' => [
                'loadFailed' => MODULE_PAYMENT_SQ_WEBPAY_TEXT_JS_LOAD_FAILED,
                'initFailed' => MODULE_PAYMENT_SQ_WEBPAY_TEXT_JS_INIT_FAILED,
                'tokenizeFailed' => MODULE_PAYMENT_SQ_WEBPAY_TEXT_JS_TOKENIZE_FAILED,
                'enterCard' => MODULE_PAYMENT_SQ_WEBPAY_TEXT_JS_ENTER_CARD,
            ],
        ];
    }

    /**
     * Factor from the customer's display currency to the charge currency. One Page Checkout keeps the
     * live order total (in the display currency) in #current-order-total; the browser multiplies it by
     * this factor to keep the SCA verification amount equal to the amount that will be charged.
     * 0 = unknown (the browser then uses the amount computed when the page was built).
     */
    protected function getDisplayToChargeRate(string $charge_currency): float
    {
        global $currencies;

        $default = self::cfg('DEFAULT_CURRENCY');
        $display = (string)($_SESSION['currency'] ?? $default);
        if ($display === $charge_currency) {
            return 1.0;
        }
        if (!isset($currencies) || !is_object($currencies) || !$currencies->is_set($display) || ($charge_currency !== $default && !$currencies->is_set($charge_currency))) {
            return 0.0;
        }
        $display_value = ($display === $default) ? 1.0 : (float)$currencies->get_value($display);
        $charge_value = ($charge_currency === $default) ? 1.0 : (float)$currencies->get_value($charge_currency);
        return ($display_value > 0) ? $charge_value / $display_value : 0.0;
    }

    /**
     * Order total in the customer's display currency (the currency of the gift-certificate redeem field),
     * as a plain decimal string; '' when unknown.  Used by the 3-page checkout to see whether the amount
     * the customer redeems covers the order.
     */
    protected function getDisplayTotal(): string
    {
        global $order, $currencies;

        if (!isset($order->info['total']) || !is_numeric($order->info['total'])) {
            return '';
        }
        $default = self::cfg('DEFAULT_CURRENCY');
        $display = (string)($_SESSION['currency'] ?? $default);
        $rate = 1.0;
        if ($display !== $default) {
            if (!isset($currencies) || !is_object($currencies) || !$currencies->is_set($display)) {
                return '';
            }
            $rate = (float)$currencies->get_value($display);
        }
        $decimals = self::currencyDecimals($display);
        return self::minorToDecimal(self::toMinorUnits((float)$order->info['total'] * $rate, $decimals), $decimals);
    }

    /** BCP-47 locale for the card form ('en', 'en-GB', 'fr-FR' ...). */
    public function getLocale(): string
    {
        $raw = trim(self::cfg('MODULE_PAYMENT_SQ_WEBPAY_LOCALE', 'en'));
        $locale = 'en';
        if (preg_match('/^([a-zA-Z]{2})(?:[-_]([a-zA-Z]{2}))?$/', $raw, $m)) {
            $locale = strtolower($m[1]) . (isset($m[2]) ? '-' . strtoupper($m[2]) : '');
        }
        if ($locale === 'en' && (int)self::cfg('STORE_COUNTRY', '0') === 222) {
            $locale = 'en-GB';
        }
        return $locale;
    }

    /** Billing contact for Square's buyer verification (SCA / 3-D Secure). Empty entries are left out. */
    protected function getBillingContact(): array
    {
        global $order;

        $b = (isset($order->billing) && is_array($order->billing)) ? $order->billing : [];
        $c = (isset($order->customer) && is_array($order->customer)) ? $order->customer : [];
        $str = static fn($v): string => is_scalar($v) ? trim((string)$v) : '';

        $email = $str($c['email_address'] ?? '');
        $state = $str($b['state_code'] ?? '');
        if ($state === '') {
            $state = $str($b['state'] ?? '');
        }
        $contact = [
            'givenName' => $str($b['firstname'] ?? ''),
            'familyName' => $str($b['lastname'] ?? ''),
            'email' => (filter_var($email, FILTER_VALIDATE_EMAIL) !== false) ? $email : '',
            'phone' => $str($c['telephone'] ?? ''),
            'addressLines' => array_values(array_filter([$str($b['street_address'] ?? ''), $str($b['suburb'] ?? '')], static fn($v) => $v !== '')),
            'city' => $str($b['city'] ?? ''),
            'state' => $state,
            'postalCode' => $str($b['postcode'] ?? ''),
            'countryCode' => (isset($b['country']) && is_array($b['country'])) ? strtoupper($str($b['country']['iso_code_2'] ?? '')) : '',
        ];
        return array_filter($contact, static fn($v) => $v !== '' && $v !== []);
    }

    /** Validate the card token posted by the card form and keep it in the session for checkout_process. */
    public function pre_confirmation_check(): void
    {
        $this->failIfBlocked('token');
        $token = trim((string)($_POST[$this->code . '_token'] ?? ''));
        if ($token === '') {
            // a reload of checkout_confirmation keeps the (unused) token of this checkout
            if (!empty($_SESSION['square_webPay']['token']) && (time() - (int)($_SESSION['square_webPay']['time'] ?? 0)) < 1800) {
                return;
            }
            $this->failCheckout(MODULE_PAYMENT_SQ_WEBPAY_TEXT_NO_CC_DATA);
        }
        if (!preg_match('/^[A-Za-z0-9:_\-]{8,512}$/', $token)) {
            $this->logTransactionData('token', null, null, true, 'Malformed card token received from the browser.');
            $this->failCheckout(MODULE_PAYMENT_SQ_WEBPAY_ERROR_INVALID_CARD_DATA);
        }

        $v_amount = trim((string)($_POST[$this->code . '_v_amount'] ?? ''));
        $v_currency = strtoupper(trim((string)($_POST[$this->code . '_v_currency'] ?? '')));
        $_SESSION['square_webPay'] = [
            'token' => $token,
            // display-only values (the card data stored with the order comes from Square's response)
            'brand' => substr((string)preg_replace('/[^A-Za-z_ ]/', '', (string)($_POST[$this->code . '_brand'] ?? '')), 0, 32),
            'last4' => substr((string)preg_replace('/\D/', '', (string)($_POST[$this->code . '_last4'] ?? '')), -4),
            'exp_month' => max(0, min(12, (int)($_POST[$this->code . '_exp_month'] ?? 0))),
            'exp_year' => max(0, min(9999, (int)($_POST[$this->code . '_exp_year'] ?? 0))),
            'v_amount' => preg_match('/^\d+(\.\d{1,3})?$/', $v_amount) ? $v_amount : '',
            'v_currency' => preg_match('/^[A-Z]{3}$/', $v_currency) ? $v_currency : '',
            'time' => time(),
        ];
    }

    public function confirmation(): array
    {
        $s = $_SESSION['square_webPay'] ?? [];
        $fields = [];
        if (!empty($s['brand'])) {
            $fields[] = [
                'title' => MODULE_PAYMENT_SQ_WEBPAY_TEXT_CREDIT_CARD_TYPE,
                'field' => self::e(ucwords(strtolower(str_replace('_', ' ', (string)$s['brand'])))),
            ];
        }
        if (!empty($s['last4'])) {
            $fields[] = [
                'title' => MODULE_PAYMENT_SQ_WEBPAY_TEXT_CREDIT_CARD_NUMBER,
                'field' => self::e(sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_CARD_ENDING_IN, $s['last4'])),
            ];
        }
        if (!empty($s['exp_month']) && !empty($s['exp_year'])) {
            $fields[] = [
                'title' => MODULE_PAYMENT_SQ_WEBPAY_TEXT_CREDIT_CARD_EXPIRES,
                'field' => self::e(sprintf('%02d/%04d', (int)$s['exp_month'], (int)$s['exp_year'])),
            ];
        }
        return ['title' => '', 'fields' => $fields];
    }

    /** The card token is kept server-side in the session; nothing has to travel in the confirmation form. */
    public function process_button(): string
    {
        return '';
    }

    public function process_button_ajax(): array
    {
        return ['ccFields' => []];
    }

    /** Charge the card. On any failure the customer is sent back to the payment page. */
    public function before_process(): void
    {
        global $order;

        $session = $_SESSION['square_webPay'] ?? [];
        $token = (string)($session['token'] ?? '');
        // single use: a resubmission must never reuse this token
        unset($_SESSION['square_webPay']['token']);

        $this->failIfBlocked('payment');
        if ($token === '' || (time() - (int)($session['time'] ?? 0)) > 3600) {
            $this->failCheckout(MODULE_PAYMENT_SQ_WEBPAY_ERROR_INVALID_CARD_DATA);
        }

        $client = $this->getClient();
        $location = $this->getLocationDetails();
        $charge = ($location !== null) ? $this->getChargeAmountAndCurrency($location) : null;
        if ($client === null || $location === null || $charge === null) {
            $reason = ($client === null) ? 'SDK or access token unavailable' : (($location === null) ? 'Square location could not be resolved' : 'no store exchange rate for the location currency');
            $this->logTransactionData('payment', null, null, true, 'Cannot charge: ' . $reason);
            $this->sendOwnerAlert('configuration', 'The Square WebPay module could not take a payment: ' . $reason . '. See the store logs.');
            $this->failCheckout(MODULE_PAYMENT_SQ_WEBPAY_TEXT_MISCONFIGURATION);
        }

        if (($session['v_amount'] ?? '') !== '' && ($session['v_amount'] !== $charge['amount'] || ($session['v_currency'] ?? '') !== $charge['currency'])) {
            // e.g. a coupon entered on the payment page changed the total after the card was verified
            $this->logTransactionData('payment', null, null, true, 'Notice: buyer verification amount ' . $session['v_amount'] . ' ' . ($session['v_currency'] ?? '') . ' differs from the charged amount ' . $charge['amount'] . ' ' . $charge['currency'] . '.');
        }

        $this->currency_comment = '';
        $order_currency = strtoupper((string)($order->info['currency'] ?? ''));
        if ($order_currency !== '' && $order_currency !== $charge['currency']) {
            $display_minor = self::toMinorUnits((float)$order->info['total'] * (float)($order->info['currency_value'] ?? 1), self::currencyDecimals($order_currency));
            $this->currency_comment = sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_CONVERTED_FROM, self::formatMinor($display_minor, $order_currency));
        }

        $idempotency_key = bin2hex(random_bytes(16));
        $request_data = [
            'sourceId' => $token,
            'idempotencyKey' => $idempotency_key,
            'amountMoney' => new Money(['amount' => $charge['minor'], 'currency' => $charge['currency']]),
            'locationId' => $location['id'],
            'autocomplete' => (self::cfg('MODULE_PAYMENT_SQ_WEBPAY_TRANSACTION_TYPE') !== 'authorize'),
            'note' => $this->buildPaymentNote(),
        ];
        if (!empty($_SESSION['customer_id'])) {
            $request_data['referenceId'] = 'zc-customer-' . (int)$_SESSION['customer_id'];
        }
        $email = trim((string)($order->customer['email_address'] ?? ''));
        if ($email !== '' && strlen($email) <= 255 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            $request_data['buyerEmailAddress'] = $email;
        }
        $billing = $this->buildAddress(is_array($order->billing ?? null) ? $order->billing : []);
        if ($billing !== null) {
            $request_data['billingAddress'] = $billing;
        }
        if (!empty($order->delivery) && is_array($order->delivery) && !empty($order->delivery['street_address'])) {
            $shipping = $this->buildAddress($order->delivery);
            if ($shipping !== null) {
                $request_data['shippingAddress'] = $shipping;
            }
        }
        $request = new CreatePaymentRequest($request_data);

        try {
            // the SDK retries transport errors, 408, 429 and 5xx with this same request (same idempotency key)
            $payment = $client->payments->create($request)->getPayment();
        } catch (SquareApiException $e) {
            if ($e->getStatusCode() >= 500 || $e->getStatusCode() === 408) {
                $this->handleUnknownPaymentOutcome($client, $idempotency_key, $charge, $request, $e);
            }
            $this->handleCheckoutApiError($e, $request);
        } catch (\Throwable $e) {
            $this->handleUnknownPaymentOutcome($client, $idempotency_key, $charge, $request, $e);
        }

        $status = (string)($payment?->getStatus() ?? '');
        if ($payment === null || (string)$payment->getId() === '' || !in_array($status, ['COMPLETED', 'APPROVED'], true)) {
            $this->logTransactionData('payment', ($payment !== null) ? $this->paymentSummary($payment) : null, $request, true, 'Unexpected payment status: ' . $status);
            $this->failCheckout(MODULE_PAYMENT_SQ_WEBPAY_ERROR_DECLINED);
        }

        $this->transaction_id = (string)$payment->getId();
        $this->auth_code = (string)($payment->getOrderId() ?? '');
        $this->transaction_date = (string)($payment->getCreatedAt() ?? '');
        $this->payment_status = $status;
        $this->location_id = (string)($payment->getLocationId() ?? $location['id']);
        $money = $payment->getTotalMoney() ?? $payment->getAmountMoney();
        $this->charged_text = self::formatMinor((int)($money?->getAmount() ?? $charge['minor']), (string)($money?->getCurrency() ?? $charge['currency']));
        $this->order_status = $this->statusFor($status);

        // card details as reported by Square (not by the browser)
        $card = $payment->getCardDetails()?->getCard();
        if ($card !== null) {
            $last4 = (string)($card->getLast4() ?? '');
            $order->info['cc_type'] = ucwords(strtolower(str_replace('_', ' ', (string)($card->getCardBrand() ?? ''))));
            $order->info['cc_number'] = ($last4 !== '') ? str_pad($last4, 8, 'X', STR_PAD_LEFT) : '';
            $exp_month = (int)($card->getExpMonth() ?? 0);
            $exp_year = (int)($card->getExpYear() ?? 0);
            $order->info['cc_expires'] = ($exp_month > 0 && $exp_year > 0) ? sprintf('%02d%02d', $exp_month, $exp_year % 100) : '';
        }

        $this->logTransactionData('payment', $this->paymentSummary($payment), $request, false, 'Payment ' . $status);
    }

    /**
     * CreatePayment got no usable answer (timeout, connection error, Square 5xx): Square may or may not have
     * taken the payment.  Ask Square to cancel any payment made with this idempotency key (Square's documented
     * remedy; it does nothing when no payment exists), always alert the store owner, and send the customer
     * back to the payment page.  A retry by the customer uses a new card token and idempotency key.
     */
    protected function handleUnknownPaymentOutcome(SquareClient $client, string $idempotency_key, array $charge, object $request, \Throwable $e): never
    {
        global $order;

        $this->logException('payment', $e, $request);
        $cancel_result = 'cancel request accepted by Square (any payment made with this key is voided; none may have existed)';
        try {
            $response = $client->payments->cancelByIdempotencyKey(
                new CancelPaymentByIdempotencyKeyRequest(['idempotencyKey' => $idempotency_key]),
                ['maxRetries' => 1]
            );
            $errors = $response->getErrors() ?? [];
            if ($errors !== []) {
                $cancel_result = 'cancel request returned errors: ' . implode('; ', array_map(static fn($err): string => (string)$err->getCode() . ': ' . (string)($err->getDetail() ?? ''), $errors));
            }
        } catch (\Throwable $cancel_error) {
            $this->logException('payment-cancel', $cancel_error, null);
            $detail = get_class($cancel_error);
            if ($cancel_error instanceof SquareApiException) {
                $detail = 'HTTP ' . $cancel_error->getStatusCode() . ' ' . self::errorsToText(self::errorsFromException($cancel_error));
            }
            $cancel_result = 'cancel request FAILED (' . trim($detail) . ')';
        }
        $this->logTransactionData('payment-cancel', null, null, true, 'Payment outcome unknown; idempotency key ' . $idempotency_key . ': ' . $cancel_result);

        $customer = trim((string)($order->billing['firstname'] ?? '') . ' ' . (string)($order->billing['lastname'] ?? '')) . ' <' . (string)($order->customer['email_address'] ?? '') . '>';
        $this->sendOwnerAlert(
            'payment outcome unknown',
            "A Square card payment was sent but no answer was received (" . get_class($e) . ($e instanceof SquareApiException ? ', HTTP ' . $e->getStatusCode() : '') . ").\n"
                . "No order was created and the customer was asked to try again.\n\n"
                . 'Time: ' . date('Y-m-d H:i:s') . "\n"
                . 'Amount: ' . self::formatMinor($charge['minor'], $charge['currency']) . "\n"
                . 'Customer: ' . $customer . "\n"
                . 'Idempotency key: ' . $idempotency_key . "\n"
                . 'Result: ' . $cancel_result . "\n\n"
                . 'Please check the Square Dashboard (Transactions) for a payment of this amount at this time. If one exists and is not cancelled, refund it, or create the order for the customer manually.',
            true
        );
        $this->failCheckout(MODULE_PAYMENT_SQ_WEBPAY_TEXT_COMM_ERROR);
    }

    /** Map a CreatePayment API error to a customer message and redirect. */
    protected function handleCheckoutApiError(SquareApiException $e, object $request): never
    {
        $errors = self::errorsFromException($e);
        $first = $errors[0] ?? ['category' => '', 'code' => '', 'detail' => '', 'field' => ''];
        $codes = array_column($errors, 'code');

        if (array_intersect($codes, ['CARD_TOKEN_USED', 'CARD_TOKEN_EXPIRED']) !== []) {
            $this->logTransactionData('payment', $errors, $request, true, 'Card token rejected (HTTP ' . $e->getStatusCode() . ')');
            $this->failCheckout(MODULE_PAYMENT_SQ_WEBPAY_ERROR_TOKEN_USED);
        }
        if ($first['category'] === 'PAYMENT_METHOD_ERROR') {
            // declines, CVV/AVS failures and failed verification: show a specific, friendly message
            $this->logTransactionData('payment', $errors, $request, true, 'Payment declined (HTTP ' . $e->getStatusCode() . ')');
            $this->failCheckout(self::declineMessage((string)$first['code']));
        }
        // merchant-side problem (authentication, configuration, rate limit, Square outage): generic message + owner alert
        $this->logTransactionData('payment', $errors, $request, true, 'Square API error (HTTP ' . $e->getStatusCode() . ')');
        $this->sendOwnerAlert('payment', 'A Square payment failed with a non-card error (HTTP ' . $e->getStatusCode() . '): ' . self::errorsToText($errors));
        $this->failCheckout(in_array($first['category'], ['AUTHENTICATION_ERROR', 'INVALID_REQUEST_ERROR'], true) ? MODULE_PAYMENT_SQ_WEBPAY_TEXT_MISCONFIGURATION : MODULE_PAYMENT_SQ_WEBPAY_TEXT_COMM_ERROR);
    }

    protected static function declineMessage(string $code): string
    {
        return match ($code) {
            'CVV_FAILURE', 'INVALID_CVV' => MODULE_PAYMENT_SQ_WEBPAY_ERROR_CVV_FAILURE,
            'ADDRESS_VERIFICATION_FAILURE', 'INVALID_POSTAL_CODE' => MODULE_PAYMENT_SQ_WEBPAY_ERROR_AVS_FAILURE,
            'INSUFFICIENT_FUNDS' => MODULE_PAYMENT_SQ_WEBPAY_ERROR_INSUFFICIENT_FUNDS,
            'CARD_DECLINED_VERIFICATION_REQUIRED' => MODULE_PAYMENT_SQ_WEBPAY_ERROR_VERIFICATION_REQUIRED,
            'CARD_EXPIRED', 'INVALID_EXPIRATION', 'INVALID_EXPIRATION_DATE', 'INVALID_EXPIRATION_YEAR', 'EXPIRATION_FAILURE', 'BAD_EXPIRATION' => MODULE_PAYMENT_SQ_WEBPAY_ERROR_CARD_EXPIRED,
            'INVALID_CARD', 'INVALID_CARD_DATA', 'PAN_FAILURE', 'CARD_NOT_SUPPORTED', 'INVALID_ACCOUNT' => MODULE_PAYMENT_SQ_WEBPAY_ERROR_INVALID_CARD,
            'CARD_DECLINED', 'GENERIC_DECLINE', 'CARD_DECLINED_CALL_ISSUER', 'TRANSACTION_LIMIT', 'PAYMENT_LIMIT_EXCEEDED', 'ACCOUNT_UNUSABLE', 'BUYER_REFUSED_PAYMENT' => MODULE_PAYMENT_SQ_WEBPAY_ERROR_CARD_DECLINED,
            default => MODULE_PAYMENT_SQ_WEBPAY_ERROR_DECLINED,
        };
    }

    /** Plain-text note for the Square Dashboard (max 500 characters, no HTML entities, no phone number). */
    protected function buildPaymentNote(): string
    {
        global $order;

        $parts = [trim((string)($order->billing['firstname'] ?? '') . ' ' . (string)($order->billing['lastname'] ?? ''))];
        $items = [];
        $products = (isset($order->products) && is_array($order->products)) ? $order->products : [];
        foreach (array_slice($products, 0, 100) as $product) {
            $items[] = '(' . (string)($product['qty'] ?? '') . ') ' . (string)($product['name'] ?? '');
        }
        if ($items !== []) {
            $parts[] = MODULE_PAYMENT_SQ_WEBPAY_TEXT_NOTE_ORDERED . ' ' . implode(', ', $items);
        }
        if (!empty($order->delivery) && is_array($order->delivery) && !empty($order->delivery['street_address'])) {
            $parts[] = MODULE_PAYMENT_SQ_WEBPAY_TEXT_NOTE_DELIVER_TO . ' ' . implode(', ', array_filter([
                (string)($order->delivery['street_address'] ?? ''),
                (string)($order->delivery['city'] ?? ''),
                (string)($order->delivery['state'] ?? ''),
                (string)($order->delivery['postcode'] ?? ''),
            ], static fn($v) => trim($v) !== ''));
        }
        if ($this->currency_comment !== '') {
            $parts[] = $this->currency_comment;
        }
        $parts[] = self::cfg('STORE_NAME');
        $note = html_entity_decode(strip_tags(implode('; ', array_filter($parts, static fn($v) => trim($v) !== ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $note = trim((string)preg_replace('/\s+/u', ' ', mb_scrub($note, 'UTF-8')));
        return mb_substr($note, 0, 500, 'UTF-8');
    }

    /** Square Address (camelCase keys) from a Zen Cart order address; empty values are left out. */
    protected function buildAddress(array $a): ?Address
    {
        $str = static fn($v): string => is_scalar($v) ? trim((string)$v) : '';
        $country = (isset($a['country']) && is_array($a['country'])) ? strtoupper($str($a['country']['iso_code_2'] ?? '')) : '';
        $state = $str($a['state_code'] ?? '');
        if ($state === '' && isset($a['country']['id']) && function_exists('zen_get_zone_code')) {
            $state = $str(zen_get_zone_code((int)$a['country']['id'], (int)($a['zone_id'] ?? 0), $str($a['state'] ?? '')));
        }
        $values = array_filter([
            'firstName' => $str($a['firstname'] ?? ''),
            'lastName' => $str($a['lastname'] ?? ''),
            'addressLine1' => $str($a['street_address'] ?? ''),
            'addressLine2' => $str($a['suburb'] ?? ''),
            'locality' => $str($a['city'] ?? ''),
            'administrativeDistrictLevel1' => $state,
            'postalCode' => $str($a['postcode'] ?? ''),
            'country' => preg_match('/^[A-Z]{2}$/', $country) ? $country : '',
        ], static fn($v) => $v !== '');
        if (empty($values['addressLine1']) && empty($values['postalCode'])) {
            return null;
        }
        return new Address($values);
    }

    /** Record the Square payment for the new order (table row + admin-only order-history note). */
    public function after_order_create($zf_order_id): void
    {
        $this->recordOrderPayment((int)$zf_order_id);
    }

    public function after_process(): void
    {
        global $insert_id;

        if ($this->orderRecorded === false && !empty($insert_id)) {
            $this->recordOrderPayment((int)$insert_id);
        }
        unset($_SESSION['square_webPay']);
    }

    protected function recordOrderPayment(int $orders_id): void
    {
        if ($orders_id <= 0 || $this->transaction_id === '' || $this->orderRecorded === true) {
            return;
        }
        $this->orderRecorded = true;

        zen_db_perform(TABLE_SQUARE_PAYMENTS, [
            'order_id' => $orders_id,
            'location_id' => $this->location_id,
            'payment_id' => $this->transaction_id,
            'sq_order' => ($this->auth_code !== '') ? $this->auth_code : 'null',
            'action' => $this->payment_status,
            'created_at' => 'now()',
        ]);

        $comments = sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_HISTORY_PAYMENT, $this->transaction_id, $this->payment_status, $this->charged_text)
            . ($this->currency_comment !== '' ? ' ' . $this->currency_comment : '')
            . "\n" . $this->transaction_date . ($this->auth_code !== '' ? "\nSquare Order ID: " . $this->auth_code : '');
        // status -1: the order already has $this->order_status; notify -1: hidden (admin-only) history note
        zen_update_orders_history($orders_id, $comments, null, -1, -1);
    }

    public function get_error(): array
    {
        return [
            'title' => MODULE_PAYMENT_SQ_WEBPAY_TEXT_ERROR,
            'error' => self::e(stripslashes(urldecode((string)($_GET['error'] ?? '')))),
        ];
    }

    public function clear_payment(): void
    {
        unset($_SESSION['square_webPay']);
    }

    /** Send the customer back to the payment page with a message (does not return). */
    protected function failCheckout(string $message): never
    {
        global $messageStack;

        unset($_SESSION['square_webPay']);
        $messageStack->add_session('checkout_payment', $message, 'error');
        zen_redirect(zen_href_link(FILENAME_CHECKOUT_PAYMENT, '', 'SSL', true, false));
        exit();
    }

    // =========================================================================
    // Square location
    // =========================================================================

    /**
     * The configured location ("Name:[ID]:CUR"), or the first ACTIVE card-processing location of the
     * account when none is configured.  Cached for the request (and, on the storefront, the session).
     *
     * @return array{id: string, name: string, currency: string}|null
     */
    public function getLocationDetails(): ?array
    {
        if ($this->location !== null) {
            return ($this->location === []) ? null : $this->location;
        }
        $this->location = [];

        $data = trim(self::cfg('MODULE_PAYMENT_SQ_WEBPAY_LOCATION'));
        $id = '';
        $name = '';
        $currency = '';
        if ($data !== '' && preg_match('/^(.*):\[([A-Za-z0-9_-]+)\]:([A-Z]{3})?$/s', $data, $m)) {
            $name = $m[1];
            $id = $m[2];
            $currency = $m[3] ?? '';
        } elseif ($data !== '' && preg_match('/^[A-Za-z0-9_-]{4,64}$/', $data)) {
            $id = $data; // a bare location ID
        }
        if ($id !== '' && $currency !== '') {
            $this->location = ['id' => $id, 'name' => $name, 'currency' => $currency];
            return $this->location;
        }

        $cache_key = hash('sha256', $this->token . '|' . $data . '|' . ($this->sandbox ? 's' : 'p'));
        $cached = $_SESSION['square_webPay_location'] ?? null;
        if (IS_ADMIN_FLAG !== true && is_array($cached) && ($cached['key'] ?? '') === $cache_key && (time() - (int)($cached['time'] ?? 0)) < 3600 && !empty($cached['location']['id'])) {
            $this->location = $cached['location'];
            return $this->location;
        }

        foreach ($this->listLocations() as $loc) {
            if (($id !== '' && $loc['id'] === $id && $loc['currency'] !== '') || ($id === '' && $loc['status'] === 'ACTIVE' && $loc['card_processing'] && $loc['currency'] !== '')) {
                $this->location = ['id' => $loc['id'], 'name' => $loc['name'], 'currency' => $loc['currency']];
                break;
            }
        }
        if ($this->location === [] && $id !== '') {
            $this->logTransactionData('location', null, null, true, 'Configured location ' . $id . ' was not found in the Square account (or has no currency).');
        }
        if ($this->location !== [] && IS_ADMIN_FLAG !== true) {
            $_SESSION['square_webPay_location'] = ['key' => $cache_key, 'time' => time(), 'location' => $this->location];
        }
        return ($this->location === []) ? null : $this->location;
    }

    /**
     * All locations of the account.
     *
     * @return list<array{id: string, name: string, currency: string, status: string, card_processing: bool}>
     */
    protected function listLocations(): array
    {
        $client = $this->getClient();
        if ($client === null) {
            return [];
        }
        try {
            $locations = $client->locations->list()->getLocations() ?? [];
        } catch (\Throwable $e) {
            $this->logException('locations', $e, null);
            return [];
        }
        $list = [];
        foreach ($locations as $loc) {
            $list[] = [
                'id' => (string)($loc->getId() ?? ''),
                'name' => (string)($loc->getName() ?? ''),
                'currency' => (string)($loc->getCurrency() ?? ''),
                'status' => (string)($loc->getStatus() ?? ''),
                'card_processing' => in_array('CREDIT_CARD_PROCESSING', $loc->getCapabilities() ?? [], true),
            ];
        }
        return $list;
    }

    /** Options for the admin location selector. */
    public function getLocationsPulldownArray(): array
    {
        $list = [];
        foreach ($this->listLocations() as $loc) {
            if ($loc['id'] === '' || $loc['status'] !== 'ACTIVE') {
                continue;
            }
            $list[] = [
                'id' => str_replace(':[', ' [', $loc['name']) . ':[' . $loc['id'] . ']:' . $loc['currency'],
                'text' => $loc['name'] . ': ' . $loc['currency'] . ($loc['card_processing'] ? '' : ' (no card processing)'),
            ];
        }
        return $list;
    }

    // =========================================================================
    // OAuth / access token
    // =========================================================================

    public function hasAccessToken(): bool
    {
        return $this->token !== '';
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    /** True when the stored expiry is earlier than now + $margin. No expiry stored = personal access token = never expires. */
    protected function isTokenExpired(string $margin = '+5 minutes'): bool
    {
        $expiry = $this->getTokenExpiry();
        if ($expiry === false) {
            return false;
        }
        return $expiry === null || $expiry < new \DateTimeImmutable($margin);
    }

    /** @return \DateTimeImmutable|null|false false = no expiry stored, null = unparsable */
    protected function getTokenExpiry(): \DateTimeImmutable|null|false
    {
        $raw = trim(self::cfg('MODULE_PAYMENT_SQ_WEBPAY_TOKEN_EXPIRES_AT'));
        if ($raw === '') {
            return false;
        }
        try {
            return new \DateTimeImmutable($raw); // e.g. '2027-01-16T10:00:00Z'
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Refresh the OAuth access token when it is more than ~7 days old (Square: tokens last 30 days,
     * renew every 7 days or less).  Called by the token refresh and, once a day per admin session, from admin.
     *
     * @return string 'not configured' | 'no token' | 'not expiring' | 'not expired' | 'refreshed' | 'not refreshed' | 'failure'
     */
    public function token_refresh_check(): string
    {
        if (!$this->configured) {
            return 'not configured';
        }
        if ($this->token === '') {
            return 'no token';
        }
        $expiry = $this->getTokenExpiry();
        if ($expiry === false) {
            return 'not expiring';
        }
        if ($expiry !== null && $expiry > new \DateTimeImmutable('+23 days')) {
            return 'not expired';
        }
        if ($this->renewOAuthToken()) {
            return 'refreshed';
        }
        if ($expiry === null || $expiry <= new \DateTimeImmutable('now')) {
            $this->disableDueToInvalidAccessToken();
            return 'failure';
        }
        return 'not refreshed';
    }

    /** Once a day per admin session; failures are logged, never shown as fatal errors. */
    protected function adminTokenRefreshCheck(): void
    {
        if (isset($_SESSION['sqwebpay_refresh_checked']) && (time() - (int)$_SESSION['sqwebpay_refresh_checked']) < 86400) {
            return;
        }
        $_SESSION['sqwebpay_refresh_checked'] = time();
        try {
            $this->token_refresh_check();
        } catch (\Throwable $e) {
            $this->logException('oauth-refresh', $e, null);
        }
    }

    /**
     * The token expired and could not be refreshed: alert the store owner.  The storefront already hides
     * the module (expired token); stored tokens are left untouched so a temporary Square problem can recover.
     */
    protected function disableDueToInvalidAccessToken(): void
    {
        $expired = self::cfg('MODULE_PAYMENT_SQ_WEBPAY_TOKEN_EXPIRES_AT', '(unknown)');
        $msg = "This is an alert from your Zen Cart store.\n\nYour Square WebPay access token has expired and could not be refreshed automatically. Please log in to your store Admin, go to Modules > Payment > Square WebPay and click the button to (re)authorise your Square account.\n\nSquare card payments are unavailable on the storefront until a valid token is stored.\n\nThe token expired on " . $expired;
        if (function_exists('zen_mail')) {
            zen_mail(self::cfg('STORE_NAME'), self::cfg('STORE_OWNER_EMAIL_ADDRESS'), 'Square WebPay Problem: Critical', $msg, self::cfg('STORE_NAME'), self::cfg('EMAIL_FROM'), ['EMAIL_MESSAGE_HTML' => nl2br(self::e($msg))], 'payment_module_error');
        }
        trigger_error('Square WebPay: access token expired on ' . $expired . ' and could not be refreshed; re-authorise the module in Admin.', E_USER_WARNING);
    }

    /** Renew the access token with the stored refresh token (ObtainToken, grant_type=refresh_token). */
    protected function renewOAuthToken(): bool
    {
        $refresh_token = self::cfg('MODULE_PAYMENT_SQ_WEBPAY_REFRESH_TOKEN');
        $secret = self::cfg('MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_SECRET');
        if ($refresh_token === '' || in_array($secret, ['', 'sq0csp-'], true)) {
            $this->logTransactionData('oauth-refresh', null, null, true, 'Token refresh not possible: no refresh token or no application secret stored.');
            return false;
        }
        $client = $this->getClient(false);
        if ($client === null) {
            return false;
        }
        try {
            $response = $client->oAuth->obtainToken(new ObtainTokenRequest([
                'clientId' => self::cfg('MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_ID'),
                'clientSecret' => $secret,
                'grantType' => 'refresh_token',
                'refreshToken' => $refresh_token,
            ]));
        } catch (\Throwable $e) {
            $this->logException('oauth-refresh', $e, null); // the request (secret, refresh token) is never logged
            return false;
        }
        if (!$this->saveAccessToken($response)) {
            $this->logTransactionData('oauth-refresh', null, null, true, 'ObtainToken returned no access token.');
            return false;
        }
        $this->logTransactionData('oauth-refresh', ['expires_at' => $response->getExpiresAt(), 'merchant_id' => $response->getMerchantId()], null, false, 'Access token refreshed.');
        return true;
    }

    /**
     * OAuth callback: exchange the authorization code for tokens (ObtainToken, grant_type=authorization_code).
     * Only works once after consumeOAuthState() accepted the state on this object.  The check is here and not left to
     * the caller, because squareWebPay_handler.php of 1.0.x may still be in the store: it passes on any code, so
     * anybody could connect the store to their own Square account.
     */
    public function exchangeForToken(string $code): bool
    {
        $verified = $this->oauthStateVerified;
        $this->oauthStateVerified = false;
        if (!$verified) {
            $this->logTransactionData('oauth-code', null, null, true, 'Authorization code refused: the request did not come with a valid OAuth state.' . (is_file(self::cfg('DIR_FS_CATALOG') . 'squareWebPay_handler.php') ? ' Delete the old file squareWebPay_handler.php from the store folder.' : ''));
            return false;
        }
        if (!preg_match('/^[A-Za-z0-9_\-]{8,512}$/', $code)) {
            $this->logTransactionData('oauth-code', null, null, true, 'Malformed authorization code received.');
            return false;
        }
        $client = $this->getClient(false);
        if ($client === null) {
            return false;
        }
        try {
            $response = $client->oAuth->obtainToken(new ObtainTokenRequest([
                'clientId' => self::cfg('MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_ID'),
                'clientSecret' => self::cfg('MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_SECRET'),
                'grantType' => 'authorization_code',
                'code' => $code,
            ]));
        } catch (\Throwable $e) {
            $this->logException('oauth-code', $e, null);
            return false;
        }
        if (!$this->saveAccessToken($response)) {
            $this->logTransactionData('oauth-code', null, null, true, 'ObtainToken returned no access token.');
            return false;
        }
        $this->logTransactionData('oauth-code', ['expires_at' => $response->getExpiresAt(), 'merchant_id' => $response->getMerchantId()], null, false, 'Access token obtained.');
        return true;
    }

    /** Store a new token (escaped); the refresh token is only replaced when Square returns one. */
    protected function saveAccessToken(object $response): bool
    {
        $access_token = (string)($response->getAccessToken() ?? '');
        if ($access_token === '') {
            return false;
        }
        $this->setConfigValue($this->sandbox ? 'MODULE_PAYMENT_SQ_WEBPAY_SANDBOX_TOKEN' : 'MODULE_PAYMENT_SQ_WEBPAY_ACCESS_TOKEN', $access_token);
        $this->setConfigValue('MODULE_PAYMENT_SQ_WEBPAY_TOKEN_EXPIRES_AT', (string)($response->getExpiresAt() ?? ''));
        $refresh_token = (string)($response->getRefreshToken() ?? '');
        if ($refresh_token !== '') {
            $this->setConfigValue('MODULE_PAYMENT_SQ_WEBPAY_REFRESH_TOKEN', $refresh_token);
        }
        $this->token = $access_token;
        unset($this->clients['token']);
        return true;
    }

    /** Square authorize URL for the given (raw) state value. */
    protected function getAuthorizeURL(string $state): string
    {
        $base = $this->sandbox ? 'https://connect.squareupsandbox.com/oauth2/authorize' : 'https://connect.squareup.com/oauth2/authorize';
        $params = [
            'client_id' => self::cfg('MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_ID'),
            'scope' => self::OAUTH_SCOPES,
            'state' => $state,
        ];
        if (!$this->sandbox) {
            $params['session'] = 'false';
        }
        return $base . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Admin: create a one-time OAuth state (only its hash is stored, valid for 15 minutes) and send the
     * admin to Square.  Requires the admin's securityToken in the link.
     */
    protected function startOAuthAuthorization(): void
    {
        global $messageStack;

        $session_token = (string)($_SESSION['securityToken'] ?? '');
        if ($session_token === '' || !hash_equals($session_token, (string)($_GET['securityToken'] ?? '')) || !$this->configured) {
            $messageStack->add_session(MODULE_PAYMENT_SQ_WEBPAY_TEXT_OAUTH_START_FAILED, 'error');
            zen_redirect(zen_href_link(FILENAME_MODULES, 'set=payment&module=' . $this->code, 'SSL'));
            exit();
        }
        $state = self::OAUTH_STATE_PREFIX . bin2hex(random_bytes(32));
        $this->setConfigValue('MODULE_PAYMENT_SQ_WEBPAY_OAUTH_STATE', hash('sha256', $state) . '|' . (time() + 900));
        // not zen_redirect(): it would rewrite the external URL's query string
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('Location: ' . $this->getAuthorizeURL($state), true, 302);
        exit();
    }

    /** OAuth callback: verify (and, on success or expiry, consume) the state created by startOAuthAuthorization(). */
    public function consumeOAuthState(string $state): bool
    {
        global $db;

        $this->oauthStateVerified = false;
        $result = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'MODULE_PAYMENT_SQ_WEBPAY_OAUTH_STATE' LIMIT 1");
        $stored = $result->EOF ? '' : (string)$result->fields['configuration_value'];
        [$hash, $expires] = array_pad(explode('|', $stored, 2), 2, '');
        if ($hash === '' || !ctype_digit($expires)) {
            return false;
        }
        if (time() > (int)$expires) {
            $this->setConfigValue('MODULE_PAYMENT_SQ_WEBPAY_OAUTH_STATE', '');
            return false;
        }
        // a wrong state does not clear the stored one (a forged request must not break the admin's flow)
        if ($state === '' || !hash_equals($hash, hash('sha256', $state))) {
            return false;
        }
        $this->setConfigValue('MODULE_PAYMENT_SQ_WEBPAY_OAUTH_STATE', '');
        $this->oauthStateVerified = true;
        return true;
    }

    // =========================================================================
    // Admin: module list
    // =========================================================================

    protected function buildAdminTitleAndDescription(): void
    {
        $alert = static fn(string $text): string => ' <span class="alert">' . $text . '</span>';

        $this->description .= '<br><small>Square PHP SDK ' . self::SDK_VERSION . '</small>';
        if (!self::sdkAvailable()) {
            $this->title .= $alert(MODULE_PAYMENT_SQ_WEBPAY_ALERT_SDK_MISSING);
            $this->description .= '<br><br>' . MODULE_PAYMENT_SQ_WEBPAY_TEXT_SDK_MISSING;
        }
        $old_files = self::oldFilesLeft();
        if ($old_files !== []) {
            $this->title .= $alert(MODULE_PAYMENT_SQ_WEBPAY_ALERT_OLD_FILES);
            $this->description .= '<br><br>' . sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_OLD_FILES, implode('<br>', array_map(self::e(...), $old_files)));
            if (in_array('squareWebPay_handler.php', $old_files, true)) {
                $this->description .= '<br>' . MODULE_PAYMENT_SQ_WEBPAY_TEXT_OLD_HANDLER;
            }
        }
        if (!$this->configured) {
            $this->title .= $alert(MODULE_PAYMENT_SQ_WEBPAY_ALERT_NOT_CONFIGURED);
        }
        if ($this->envMismatch) {
            $this->title .= $alert(MODULE_PAYMENT_SQ_WEBPAY_ALERT_ENV_MISMATCH);
            $this->description .= '<br><br>' . MODULE_PAYMENT_SQ_WEBPAY_TEXT_ENV_MISMATCH;
        }
        if ($this->sandbox) {
            $this->title .= $alert(MODULE_PAYMENT_SQ_WEBPAY_ALERT_SANDBOX);
        }
        $this->description .= '<br><br>' . MODULE_PAYMENT_SQ_WEBPAY_TEXT_DESCRIPTION;

        if (!$this->configured || !function_exists('zen_href_link')) {
            return;
        }
        // the admin's zen_href_link() already returns the URL HTML-encoded ('&amp;'): decode it, then escape it once
        $authorize_link = str_replace('&amp;', '&', zen_href_link(FILENAME_MODULES, 'set=payment&module=' . $this->code . '&sqwebpay_oauth=1&securityToken=' . urlencode((string)($_SESSION['securityToken'] ?? '')), 'SSL'));
        $redirect_url = self::redirectUrl();

        if ($this->token === '') {
            $this->title .= $alert(MODULE_PAYMENT_SQ_WEBPAY_ALERT_TOKEN_NEEDED);
            $this->description .= '<br><br>' . sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_NEED_ACCESS_TOKEN, self::e($redirect_url), self::e($authorize_link));
            // the success page of the plugin sets a localStorage flag; when admin and storefront share an origin this tab reloads
            $this->description .= '<script>(function(){if(!document.getElementById("sqwebpay-authorize")){return;}'
                . 'window.addEventListener("storage",function(e){if(e.key==="sqwebpay-oauth"){window.location.reload();}});})();</script>';
            return;
        }
        $expiry = $this->getTokenExpiry();
        if ($expiry !== false && $this->isTokenExpired('now')) {
            $this->title .= $alert(MODULE_PAYMENT_SQ_WEBPAY_ALERT_TOKEN_EXPIRED);
        }
        if ($expiry !== false) {
            $this->description .= '<br><br>' . sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_TOKEN_STATUS, self::e(self::cfg('MODULE_PAYMENT_SQ_WEBPAY_TOKEN_EXPIRES_AT')), self::e(self::refreshScript()), self::e(self::webCronUrl()));
        }
        $this->description .= '<br><br>' . sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_REAUTHORIZE, self::e($redirect_url), self::e($authorize_link));
    }

    // =========================================================================
    // Admin: orders page (notification, refund, capture, void)
    // =========================================================================

    public function admin_notification($zf_order_id): string
    {
        $oID = (int)$zf_order_id;
        $record = $this->getSquareRecord($oID);
        if ($record === null) {
            return '';
        }
        $payment = $this->retrievePaymentForRecord($record);

        $output = '';
        require __DIR__ . '/square_webPay_support/square_webPay_admin_notification.php';
        return $output;
    }

    /** The square_payments row of an order, or null. */
    protected function getSquareRecord(int $oID): ?array
    {
        global $db, $sniffer;

        if ($oID <= 0 || (isset($sniffer) && is_object($sniffer) && !$sniffer->table_exists(TABLE_SQUARE_PAYMENTS))) {
            return null;
        }
        $result = $db->Execute("SELECT * FROM " . TABLE_SQUARE_PAYMENTS . " WHERE order_id = " . $oID . " ORDER BY id DESC LIMIT 1");
        return $result->EOF ? null : $result->fields;
    }

    /** Live Square Payment for a square_payments row (GetPayment; legacy rows without payment_id via the Square order). */
    protected function retrievePaymentForRecord(array $record): ?object
    {
        $payment_id = trim((string)($record['payment_id'] ?? ''));
        $client = $this->getClient();
        if ($client === null) {
            return null;
        }
        try {
            if ($payment_id === '' && !empty($record['sq_order'])) {
                $request = ['orderIds' => [(string)$record['sq_order']]];
                if (!empty($record['location_id'])) {
                    $request['locationId'] = (string)$record['location_id'];
                }
                $orders = $client->orders->batchGet(new BatchGetOrdersRequest($request))->getOrders() ?? [];
                $tenders = ($orders[0] ?? null)?->getTenders() ?? [];
                $payment_id = (string)(($tenders[0] ?? null)?->getPaymentId() ?? '');
            }
            if ($payment_id === '') {
                return null;
            }
            return $client->payments->get(new GetPaymentsRequest(['paymentId' => $payment_id]))->getPayment();
        } catch (\Throwable $e) {
            $this->logException('admin-lookup', $e, null);
            return null;
        }
    }

    /** Payment amounts in minor units: [currency, total, refunded, refundable]. */
    public static function paymentAmounts(object $payment): array
    {
        $total = $payment->getTotalMoney() ?? $payment->getAmountMoney();
        $currency = (string)($total?->getCurrency() ?? '');
        $paid = (int)($total?->getAmount() ?? 0);
        $refunded = (int)($payment->getRefundedMoney()?->getAmount() ?? 0);
        return [$currency, $paid, $refunded, max(0, $paid - $refunded)];
    }

    /** Admin actions must come from the POSTed order-page forms (Zen Cart validates the securityToken on POST only). */
    protected function adminRequirePost(): bool
    {
        global $messageStack;

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $messageStack->add_session(MODULE_PAYMENT_SQ_WEBPAY_TEXT_POST_REQUIRED, 'error');
            return false;
        }
        return true;
    }

    /**
     * Plain text of an admin form field.  Zen Cart's admin sanitizer has already HTML-encoded POSTed values,
     * so decode first, then remove any tags; escape again only where the text is written into HTML.
     */
    protected static function adminPostedText(string $field): string
    {
        $value = $_POST[$field] ?? '';
        if (!is_string($value)) {
            return '';
        }
        // exact inverse of the sanitizer's htmlspecialchars() (decoding twice would turn a typed '&lt;' into '<')
        $text = strip_tags(htmlspecialchars_decode($value, ENT_QUOTES));
        return trim((string)preg_replace('/[ \t]+/u', ' ', mb_scrub($text, 'UTF-8')));
    }

    /** Look up the live payment for an order and check its status; adds an admin message on failure. */
    protected function adminLoadPayment(int $oID, string $required_status): ?object
    {
        global $messageStack;

        $record = $this->getSquareRecord($oID);
        $payment = ($record !== null) ? $this->retrievePaymentForRecord($record) : null;
        if ($payment === null) {
            $messageStack->add_session(MODULE_PAYMENT_SQ_WEBPAY_TEXT_LOOKUP_FAILED, 'error');
            return null;
        }
        $status = (string)($payment->getStatus() ?? '');
        if ($status !== $required_status) {
            $messageStack->add_session(sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_WRONG_STATE, self::e($status)), 'error');
            return null;
        }
        return $payment;
    }

    protected function adminReportException(string $context, \Throwable $e, ?object $request): void
    {
        global $messageStack;

        $this->logException($context, $e, $request);
        $errors = self::errorsFromException($e);
        $detail = ($errors !== []) ? self::errorsToText($errors) : 'communication error';
        $messageStack->add_session(MODULE_PAYMENT_SQ_WEBPAY_TEXT_UPDATE_FAILED . ' [' . self::e($detail) . ']', 'error');
    }

    /** Refund all or part of a completed payment. Called by admin/orders.php (action=doRefund). */
    public function _doRefund($oID): bool
    {
        global $messageStack;

        $oID = (int)$oID;
        if (!$this->adminRequirePost()) {
            return false;
        }
        if (($_POST['refconfirm'] ?? '') !== 'on') {
            $messageStack->add_session(MODULE_PAYMENT_SQ_WEBPAY_TEXT_REFUND_CONFIRM_ERROR, 'error');
            return false;
        }
        $payment = $this->adminLoadPayment($oID, 'COMPLETED');
        if ($payment === null) {
            return false;
        }
        [$currency, , , $refundable] = self::paymentAmounts($payment);
        $amount = self::parseAdminAmount((string)($_POST['refamt'] ?? ''), self::currencyDecimals($currency));
        if ($currency === '' || $amount === null || $amount <= 0) {
            $messageStack->add_session(MODULE_PAYMENT_SQ_WEBPAY_TEXT_INVALID_REFUND_AMOUNT, 'error');
            return false;
        }
        if ($amount > $refundable) {
            $messageStack->add_session(sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_REFUND_TOO_LARGE, self::formatMinor($refundable, $currency)), 'error');
            return false;
        }
        $note = self::adminPostedText('refnote');
        // one key per rendered refund form: a double-click or a re-POST of the same form is not refunded twice
        $idempotency_key = (string)($_POST['refidem'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/', $idempotency_key)) {
            $idempotency_key = bin2hex(random_bytes(16));
        }
        $earlier_refunds = $payment->getRefundIds() ?? [];

        $request = new RefundPaymentRequest([
            'idempotencyKey' => $idempotency_key,
            'amountMoney' => new Money(['amount' => $amount, 'currency' => $currency]),
            'paymentId' => (string)$payment->getId(),
            'reason' => mb_substr($note !== '' ? $note : MODULE_PAYMENT_SQ_WEBPAY_ENTRY_REFUND_DEFAULT_MESSAGE, 0, 192, 'UTF-8'),
        ]);
        try {
            $refund = $this->getClient()?->refunds->refundPayment($request)->getRefund();
        } catch (\Throwable $e) {
            $this->adminReportException('refund', $e, $request);
            return false;
        }
        if ($refund === null) {
            $messageStack->add_session(MODULE_PAYMENT_SQ_WEBPAY_TEXT_UPDATE_FAILED, 'error');
            return false;
        }
        $refund_money = $refund->getAmountMoney();
        $amount_text = self::formatMinor((int)($refund_money?->getAmount() ?? $amount), (string)($refund_money?->getCurrency() ?? $currency));
        if (in_array((string)$refund->getId(), $earlier_refunds, true)) {
            // Square answered a repeated submission of the same form with the refund it already made
            $messageStack->add_session(sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_REFUND_DUPLICATE, self::e($refund->getId())), 'warning');
            return false;
        }

        // order-history comments entered in the admin are stored HTML-escaped (as Zen Cart does for its own comments field)
        $comments = 'REFUNDED: ' . $amount_text . ' (Refund ID: ' . (string)$refund->getId() . ', status ' . (string)$refund->getStatus() . ')' . ($note !== '' ? "\n" . self::e($note) : '');
        $refunded_status = (int)self::cfg('MODULE_PAYMENT_SQ_WEBPAY_REFUNDED_ORDER_STATUS_ID', '0');
        $new_status = ($amount === $refundable && $refunded_status > 0) ? $refunded_status : -1; // status change on a full refund only
        zen_update_orders_history($oID, $comments, null, $new_status, 0);

        $this->logTransactionData('refund', ['refund_id' => $refund->getId(), 'status' => $refund->getStatus(), 'amount' => $amount_text], null, false, 'Refund for order ' . $oID);
        $messageStack->add_session(MODULE_PAYMENT_SQ_WEBPAY_TEXT_REFUND_INITIATED . self::e($amount_text), 'success');
        return true;
    }

    /** Capture a previously authorised payment. Called by admin/orders.php (action=doCapture). */
    public function _doCapt($oID, $captureType = 'Complete', $order_amt = 0, $order_currency = ''): bool
    {
        global $messageStack;

        $oID = (int)$oID;
        if (!$this->adminRequirePost()) {
            return false;
        }
        if (($_POST['captconfirm'] ?? '') !== 'on') {
            $messageStack->add_session(MODULE_PAYMENT_SQ_WEBPAY_TEXT_CAPTURE_CONFIRM_ERROR, 'error');
            return false;
        }
        $payment = $this->adminLoadPayment($oID, 'APPROVED');
        if ($payment === null) {
            return false;
        }
        $payment_id = (string)$payment->getId();
        $note = self::adminPostedText('captnote');

        $request = new CompletePaymentRequest(['paymentId' => $payment_id]);
        try {
            $completed = $this->getClient()?->payments->complete($request)->getPayment();
        } catch (\Throwable $e) {
            $this->adminReportException('capture', $e, $request);
            return false;
        }
        if ($completed === null || (string)$completed->getStatus() !== 'COMPLETED') {
            $this->logTransactionData('capture', ($completed !== null) ? $this->paymentSummary($completed) : null, $request, true, 'Capture did not complete the payment.');
            $messageStack->add_session(MODULE_PAYMENT_SQ_WEBPAY_TEXT_UPDATE_FAILED, 'error');
            return false;
        }

        $this->updateRecordAction($oID, 'COMPLETED');
        [$currency, $paid] = self::paymentAmounts($completed);
        $comments = 'FUNDS COLLECTED: ' . self::formatMinor($paid, $currency) . '. Payment ID: ' . $payment_id . "\nTime: " . date('Y-m-d H:i:s') . ($note !== '' ? "\n" . self::e($note) : '');
        $paid_status = (int)self::cfg('MODULE_PAYMENT_SQ_WEBPAY_ORDER_STATUS_ID', '0');
        zen_update_orders_history($oID, $comments, null, ($paid_status > 0) ? $paid_status : -1, 0);

        $this->logTransactionData('capture', $this->paymentSummary($completed), null, false, 'Capture for order ' . $oID);
        $messageStack->add_session(sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_CAPT_INITIATED, self::e($payment_id)), 'success');
        return true;
    }

    /** Void (cancel) a previously authorised payment. Called by admin/orders.php (action=doVoid). */
    public function _doVoid($oID, string $note = ''): bool
    {
        global $messageStack;

        $oID = (int)$oID;
        if (!$this->adminRequirePost()) {
            return false;
        }
        if (($_POST['voidconfirm'] ?? '') !== 'on') {
            $messageStack->add_session(MODULE_PAYMENT_SQ_WEBPAY_TEXT_VOID_CONFIRM_ERROR, 'error');
            return false;
        }
        $payment = $this->adminLoadPayment($oID, 'APPROVED');
        if ($payment === null) {
            return false;
        }
        $payment_id = (string)$payment->getId();
        $void_note = trim(self::adminPostedText('voidnote') . ' ' . trim(strip_tags($note)));

        $request = new CancelPaymentsRequest(['paymentId' => $payment_id]);
        try {
            $cancelled = $this->getClient()?->payments->cancel($request)->getPayment();
        } catch (\Throwable $e) {
            $this->adminReportException('void', $e, $request);
            return false;
        }
        if ($cancelled === null || (string)$cancelled->getStatus() !== 'CANCELED') {
            $this->logTransactionData('void', ($cancelled !== null) ? $this->paymentSummary($cancelled) : null, $request, true, 'Void did not cancel the payment.');
            $messageStack->add_session(MODULE_PAYMENT_SQ_WEBPAY_TEXT_UPDATE_FAILED, 'error');
            return false;
        }

        $this->updateRecordAction($oID, 'CANCELED');
        $comments = 'VOIDED. Payment ID: ' . $payment_id . ($void_note !== '' ? "\n" . self::e($void_note) : '');
        $void_status = (int)self::cfg('MODULE_PAYMENT_SQ_WEBPAY_REFUNDED_ORDER_STATUS_ID', '0');
        zen_update_orders_history($oID, $comments, null, ($void_status > 0) ? $void_status : -1, 0);

        $this->logTransactionData('void', $this->paymentSummary($cancelled), null, false, 'Void for order ' . $oID);
        $messageStack->add_session(sprintf(MODULE_PAYMENT_SQ_WEBPAY_TEXT_VOID_INITIATED, self::e($payment_id)), 'success');
        return true;
    }

    protected function updateRecordAction(int $oID, string $action): void
    {
        global $db;

        $db->Execute("UPDATE " . TABLE_SQUARE_PAYMENTS . " SET action = '" . zen_db_input($action) . "' WHERE order_id = " . $oID);
    }

    // =========================================================================
    // Errors and logging
    // =========================================================================

    /** @return list<array{category: string, code: string, detail: string, field: string}> */
    protected static function errorsFromException(\Throwable $e): array
    {
        $errors = [];
        if ($e instanceof SquareApiException) {
            foreach ($e->getErrors() as $error) {
                $errors[] = [
                    'category' => (string)$error->getCategory(),
                    'code' => (string)$error->getCode(),
                    'detail' => (string)($error->getDetail() ?? ''),
                    'field' => (string)($error->getField() ?? ''),
                ];
            }
        }
        return $errors;
    }

    protected static function errorsToText(array $errors): string
    {
        return implode('; ', array_map(static fn(array $e): string => trim($e['code'] . ': ' . $e['detail'] . ($e['field'] !== '' ? ' (' . $e['field'] . ')' : '')), $errors));
    }

    protected function logException(string $context, \Throwable $e, ?object $request): void
    {
        if ($e instanceof SquareApiException) {
            $this->logTransactionData($context, self::errorsFromException($e), $request, true, 'Square API error, HTTP ' . $e->getStatusCode());
            return;
        }
        // the message of SDK transport exceptions never contains the request body or headers
        $previous = $e->getPrevious();
        $this->logTransactionData($context, null, $request, true, get_class($e) . ': ' . $e->getMessage() . ($previous !== null ? ' [' . get_class($previous) . ': ' . $previous->getMessage() . ']' : ''));
    }

    /** Non-sensitive summary of a Square Payment for logs. */
    protected function paymentSummary(object $payment): array
    {
        $card = $payment->getCardDetails();
        return [
            'id' => $payment->getId(),
            'status' => $payment->getStatus(),
            'order_id' => $payment->getOrderId(),
            'location_id' => $payment->getLocationId(),
            'amount' => $payment->getTotalMoney()?->getAmount(),
            'currency' => $payment->getTotalMoney()?->getCurrency(),
            'card_status' => $card?->getStatus(),
            'card_brand' => $card?->getCard()?->getCardBrand(),
            'avs_status' => $card?->getAvsStatus(),
            'cvv_status' => $card?->getCvvStatus(),
        ];
    }

    /**
     * Turn any response/payload into a redacted array.  Secrets, tokens and personal data are replaced
     * with '***' so that log files and alert e-mails never contain them.
     */
    public static function redactForLog(mixed $data): mixed
    {
        if (is_object($data)) {
            $json = json_encode($data, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            $data = ($json === false) ? ['object' => get_class($data)] : json_decode($json, true);
        }
        if (!is_array($data)) {
            return $data;
        }
        $sensitive = [
            'clientsecret', 'refreshtoken', 'accesstoken', 'token', 'codeverifier', 'authorization', 'idtoken',
            'sourceid', 'verificationtoken', 'buyeremailaddress', 'buyerphonenumber', 'billingaddress', 'shippingaddress',
            'email', 'emailaddress', 'phone', 'phonenumber', 'addresslines', 'givenname', 'familyname', 'note',
        ];
        foreach ($data as $key => $value) {
            $normalized = strtolower(str_replace(['_', '-'], '', (string)$key));
            if (in_array($normalized, $sensitive, true)) {
                $data[$key] = '***';
            } elseif (is_array($value) || is_object($value)) {
                $data[$key] = self::redactForLog($value);
            }
        }
        return $data;
    }

    /**
     * Log (and optionally e-mail) a transaction according to MODULE_PAYMENT_SQ_WEBPAY_LOGGING.
     * OAuth requests are never passed in here; payloads are always redacted.
     */
    protected function logTransactionData(string $context, array|object|null $response, array|object|null $payload, bool $error = false, string $message = ''): void
    {
        $mode = self::cfg('MODULE_PAYMENT_SQ_WEBPAY_LOGGING', 'Log on Failures');
        $do_log = str_contains($mode, 'Log Always') || ($error && str_contains($mode, 'Log on Failures'));
        $do_mail = str_contains($mode, 'Email Always') || ($error && str_contains($mode, 'Email on Failures'));
        if (!$do_log && !$do_mail) {
            return;
        }
        $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;
        $text = date('Y-m-d H:i:s') . ' [' . $context . '] ' . ($error ? 'FAILURE' : 'SUCCESS') . ' (' . (IS_ADMIN_FLAG === true ? 'admin' : 'storefront') . ")\n";
        if ($message !== '') {
            $text .= $message . "\n";
        }
        if ($response !== null) {
            $text .= 'Result: ' . json_encode(self::redactForLog($response), $flags) . "\n";
        }
        if ($payload !== null) {
            $text .= 'Sent to Square: ' . json_encode(self::redactForLog($payload), $flags) . "\n";
        }
        $text .= str_repeat('=', 40) . "\n";

        if ($do_log && $this->logDir !== '' && is_dir($this->logDir) && is_writable($this->logDir)) {
            file_put_contents($this->logDir . '/SquareWebPay_' . date('Y-m-d') . '.log', $text, FILE_APPEND | LOCK_EX);
        }
        if ($do_mail && function_exists('zen_mail')) {
            zen_mail(self::cfg('STORE_NAME'), self::cfg('STORE_OWNER_EMAIL_ADDRESS'), 'Square WebPay alert (' . $context . ') ' . date('Y-m-d H:i:s'), $text, self::cfg('STORE_OWNER'), self::cfg('STORE_OWNER_EMAIL_ADDRESS'), ['EMAIL_MESSAGE_HTML' => nl2br(self::e($text))], 'debug');
        }
    }

    /** E-mail the store owner about merchant-side problems when the log mode includes e-mails ($always: in any log mode). */
    protected function sendOwnerAlert(string $context, string $message, bool $always = false): void
    {
        if (!function_exists('zen_mail') || (!$always && !str_contains(self::cfg('MODULE_PAYMENT_SQ_WEBPAY_LOGGING', 'Log on Failures'), 'Email'))) {
            return;
        }
        zen_mail(self::cfg('STORE_NAME'), self::cfg('STORE_OWNER_EMAIL_ADDRESS'), 'Square WebPay problem (' . $context . ')', $message, self::cfg('STORE_OWNER'), self::cfg('STORE_OWNER_EMAIL_ADDRESS'), ['EMAIL_MESSAGE_HTML' => nl2br(self::e($message))], 'payment_module_error');
    }

    // =========================================================================
    // Install / upgrade / remove
    // =========================================================================

    public function check(): int
    {
        global $db;

        if ($this->_check === null) {
            $result = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'MODULE_PAYMENT_SQ_WEBPAY_STATUS' LIMIT 1");
            $this->_check = $result->EOF ? 0 : 1;
        }
        return $this->_check;
    }

    /**
     * The module's settings: key => [title, default value, description, sort order, set_function, use_function].
     * Used by install() (missing keys) and upgrade() (titles, descriptions and functions of existing keys).
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: int, 4: ?string, 5: ?string}>
     */
    protected function configDefinitions(): array
    {
        $uk = ((int)self::cfg('STORE_COUNTRY', '0') === 222);
        return [
            'MODULE_PAYMENT_SQ_WEBPAY_STATUS' => ['Enable Square WebPay Module', 'True', 'Do you want to accept Square payments?', 0, "zen_cfg_select_option(array('True', 'False'), ", null],
            'MODULE_PAYMENT_SQ_WEBPAY_VERSION' => ['Installed Version', $this->moduleVersion, 'Square WebPay module version (read only).', 0, 'zen_cfg_read_only(', null],
            'MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_ID' => ['Application ID', '', 'Enter the Application ID from your app in the Square Developer Console (production IDs start with sq0idp-, sandbox IDs with sandbox-sq0idb-).', 0, null, null],
            'MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_SECRET' => ['Application Secret (OAuth)', '', 'Enter the Application Secret from the OAuth page of your app in the Square Developer Console.', 0, 'zen_cfg_sqwebpay_secret_input(', 'zen_cfg_password_display'],
            'MODULE_PAYMENT_SQ_WEBPAY_TRANSACTION_TYPE' => ['Transaction Type', 'purchase', 'Should payments be [authorize]d only, or be completed [purchase]s?<br>NOTE: If you use [authorize] you must capture each payment from the order page within 7 days, otherwise Square cancels it automatically.', 0, "zen_cfg_select_option(array('authorize', 'purchase'), ", null],
            'MODULE_PAYMENT_SQ_WEBPAY_LOCATION' => ['<hr>Location ID', '', 'Select the Square location that sales are attributed to. Its currency is the currency that is charged; order totals in other currencies are converted with your store\'s exchange rate. Leave empty to use the first active card-processing location.', 0, 'zen_cfg_pull_down_squareWebPay_locations(', null],
            'MODULE_PAYMENT_SQ_WEBPAY_SORT_ORDER' => ['<hr>Sort order of display.', '0', 'Sort order of displaying payment options to the customer. Lowest is displayed first.', 0, null, null],
            'MODULE_PAYMENT_SQ_WEBPAY_ZONE' => ['Payment Zone', '0', 'If a zone is selected, only enable this payment method for that zone.', 2, 'zen_cfg_pull_down_zone_classes(', 'zen_get_zone_class_title'],
            'MODULE_PAYMENT_SQ_WEBPAY_ORDER_STATUS_ID' => ['Set Order Status', '2', 'Set the status of paid (captured) orders made with this payment module to this value.', 0, 'zen_cfg_pull_down_order_statuses(', 'zen_get_order_status_name'],
            'MODULE_PAYMENT_SQ_WEBPAY_PENDING_STATUS_ID' => ['Set Authorised (not captured) Order Status', (string)(int)self::cfg('DEFAULT_ORDERS_STATUS_ID', '1'), 'When the Transaction Type is [authorize], set the status of new orders to this value until the payment is captured.', 0, 'zen_cfg_pull_down_order_statuses(', 'zen_get_order_status_name'],
            'MODULE_PAYMENT_SQ_WEBPAY_REFUNDED_ORDER_STATUS_ID' => ['Set Refunded/Voided Order Status', '1', 'Set the status of fully refunded or voided orders to this value.', 0, 'zen_cfg_pull_down_order_statuses(', 'zen_get_order_status_name'],
            'MODULE_PAYMENT_SQ_WEBPAY_LOGGING' => ['Log Mode', 'Log on Failures', 'Log and/or e-mail transaction details? Logs are written to the store logs folder (SquareWebPay_YYYY-MM-DD.log); secrets and personal data are masked. A payment whose outcome is unknown (e.g. a timeout) is always e-mailed to the store owner.', 0, "zen_cfg_select_option(array('Off', 'Log Always', 'Log on Failures', 'Log Always and Email on Failures', 'Log on Failures and Email on Failures', 'Email Always', 'Email on Failures'), ", null],
            'MODULE_PAYMENT_SQ_WEBPAY_LOCALE' => ['Card Form Language/Locale', $uk ? 'en-GB' : 'en', 'Language of the Square card form: a 2-letter language code (en, fr, es, ja ...) optionally followed by a region (en-GB, fr-CA).', 0, null, null],
            'MODULE_PAYMENT_SQ_WEBPAY_CRON_KEY' => ['Token Refresh Key (web cron)', bin2hex(random_bytes(16)), 'Only needed if you cannot run the token refresh from the command line: request index.php?main_page=square_webpay&amp;cron=THIS_KEY once a day over https. Keep it secret.', 0, 'zen_cfg_read_only(', null],
            'MODULE_PAYMENT_SQ_WEBPAY_ACCESS_TOKEN' => ['Live Merchant Token', '', 'Access token for Live transactions (set automatically by the OAuth authorisation). If you paste a personal access token here instead, also clear the Square Token Expiry below.', 0, 'zen_cfg_sqwebpay_secret_input(', 'zen_cfg_password_display'],
            'MODULE_PAYMENT_SQ_WEBPAY_TOKEN_EXPIRES_AT' => ['Square Token Expiry', '', 'Set automatically by the OAuth authorisation and the token refresh. Empty = the stored token does not expire (personal access token) and is never refreshed.', 0, 'zen_cfg_sqwebpay_token_expiry(', null],
            'MODULE_PAYMENT_SQ_WEBPAY_REFRESH_TOKEN' => ['Square Refresh Token (read only)', '', 'Set automatically. DO NOT EDIT.', 0, 'zen_cfg_sqwebpay_masked_readonly(', 'zen_cfg_password_display'],
            'MODULE_PAYMENT_SQ_WEBPAY_SANDBOX_TOKEN' => ['Sandbox Merchant Token', '', 'Sandbox access token (from the Square Developer Console, or set by OAuth in sandbox mode). Developer use only.', 0, 'zen_cfg_sqwebpay_secret_input(', 'zen_cfg_password_display'],
            'MODULE_PAYMENT_SQ_WEBPAY_TESTING_MODE' => ['Sandbox/Live Mode', 'Live', 'Use [Live] for real transactions<br>Use [Sandbox] for developer testing (requires a sandbox Application ID).', 0, "zen_cfg_select_option(array('Live', 'Sandbox'), ", null],
            'MODULE_PAYMENT_SQ_WEBPAY_OAUTH_STATE' => ['OAuth state (internal)', '', 'Internal use. DO NOT EDIT.', 0, 'zen_cfg_read_only(', null],
        ];
    }

    /** Install the configuration keys (missing ones only) and the square_payments table. */
    public function install(): void
    {
        global $db;

        foreach ($this->configDefinitions() as $key => [$title, $value, $description, $sort_order, $set_function, $use_function]) {
            $this->addConfigKey($key, $title, $value, $description, $sort_order, $set_function, $use_function);
        }

        // obsolete 1.0.x key
        $db->Execute("DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'MODULE_PAYMENT_SQ_WEBPAY_REFRESH_EXPIRES_AT'");

        $this->tableCheckup();
        $this->_check = null;
    }

    /**
     * Admin, installed: bring a 1.0.x installation (no stored version) or any other version up to date, once.
     * An exact string match is used, not version_compare(): version_compare() ranks a longer pre-release
     * string of the same version above the release, which would leave such an installation un-upgraded.
     */
    protected function upgrade(): void
    {
        global $db;

        if (self::$upgradeDone || self::cfg('MODULE_PAYMENT_SQ_WEBPAY_VERSION') === $this->moduleVersion) {
            return;
        }
        self::$upgradeDone = true;
        $this->install(); // adds the keys that are new in this version and creates/repairs the table

        // titles, descriptions and set/use functions of the existing keys (values are kept)
        foreach ($this->configDefinitions() as $key => [$title, , $description, , $set_function, $use_function]) {
            $db->Execute(
                "UPDATE " . TABLE_CONFIGURATION . "
                    SET configuration_title = '" . zen_db_input($title) . "',
                        configuration_description = '" . zen_db_input($description) . "',
                        set_function = " . ($set_function === null ? 'NULL' : "'" . zen_db_input($set_function) . "'") . ",
                        use_function = " . ($use_function === null ? 'NULL' : "'" . zen_db_input($use_function) . "'") . "
                  WHERE configuration_key = '" . zen_db_input($key) . "'"
            );
        }
        // 1.0.x shipped a fake sandbox token and 'sq0idp-' / 'sq0csp-' placeholders as defaults
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '' WHERE configuration_key = 'MODULE_PAYMENT_SQ_WEBPAY_SANDBOX_TOKEN' AND configuration_value = '" . self::LEGACY_PLACEHOLDER_TOKEN . "'");
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '' WHERE configuration_key = 'MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_ID' AND configuration_value = 'sq0idp-'");
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '' WHERE configuration_key = 'MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_SECRET' AND configuration_value = 'sq0csp-'");

        $this->setConfigValue('MODULE_PAYMENT_SQ_WEBPAY_VERSION', $this->moduleVersion);
    }

    protected function addConfigKey(string $key, string $title, string $value, string $description, int $sort_order, ?string $set_function = null, ?string $use_function = null): void
    {
        global $db;

        $exists = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1");
        if (!$exists->EOF) {
            return;
        }
        $data = [
            'configuration_title' => $title,
            'configuration_key' => $key,
            'configuration_value' => $value,
            'configuration_description' => $description,
            'configuration_group_id' => 6,
            'sort_order' => $sort_order,
            'date_added' => 'now()',
        ];
        if ($set_function !== null) {
            $data['set_function'] = $set_function;
        }
        if ($use_function !== null) {
            $data['use_function'] = $use_function;
        }
        zen_db_perform(TABLE_CONFIGURATION, $data);
    }

    protected function setConfigValue(string $key, string $value): void
    {
        global $db;

        $sql = "UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = :configValue, last_modified = now() WHERE configuration_key = :configKey LIMIT 1";
        $sql = $db->bindVars($sql, ':configKey', $key, 'stringIgnoreNull');
        $sql = $db->bindVars($sql, ':configValue', $value, 'stringIgnoreNull');
        $db->Execute($sql);
    }

    public function remove(): void
    {
        global $db;

        // the square_payments table is kept: it links existing orders to their Square payments
        $db->Execute("DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_key LIKE 'MODULE\_PAYMENT\_SQ\_WEBPAY\_%'");
        $this->_check = null;
    }

    public function keys(): array
    {
        $keys = [
            'MODULE_PAYMENT_SQ_WEBPAY_STATUS',
            'MODULE_PAYMENT_SQ_WEBPAY_VERSION',
            'MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_ID',
            'MODULE_PAYMENT_SQ_WEBPAY_APPLICATION_SECRET',
            'MODULE_PAYMENT_SQ_WEBPAY_TRANSACTION_TYPE',
            'MODULE_PAYMENT_SQ_WEBPAY_LOCATION',
            'MODULE_PAYMENT_SQ_WEBPAY_SORT_ORDER',
            'MODULE_PAYMENT_SQ_WEBPAY_ZONE',
            'MODULE_PAYMENT_SQ_WEBPAY_ORDER_STATUS_ID',
            'MODULE_PAYMENT_SQ_WEBPAY_PENDING_STATUS_ID',
            'MODULE_PAYMENT_SQ_WEBPAY_REFUNDED_ORDER_STATUS_ID',
            'MODULE_PAYMENT_SQ_WEBPAY_LOGGING',
            'MODULE_PAYMENT_SQ_WEBPAY_LOCALE',
            'MODULE_PAYMENT_SQ_WEBPAY_CRON_KEY',
        ];
        if (isset($_GET['sandbox']) || $this->sandbox) {
            // developer use only
            $keys = array_merge($keys, [
                'MODULE_PAYMENT_SQ_WEBPAY_ACCESS_TOKEN',
                'MODULE_PAYMENT_SQ_WEBPAY_TOKEN_EXPIRES_AT',
                'MODULE_PAYMENT_SQ_WEBPAY_REFRESH_TOKEN',
                'MODULE_PAYMENT_SQ_WEBPAY_TESTING_MODE',
                'MODULE_PAYMENT_SQ_WEBPAY_SANDBOX_TOKEN',
            ]);
        }
        return $keys;
    }

    public function help(): array
    {
        return [
            'body' => '<p>Square WebPay ' . self::e($this->moduleVersion) . ' for Zen Cart 2.2.1 and newer 2.2.x (PHP 8.2 - 8.5).</p>'
                . '<p>1. Create an application in the Square Developer Console and enter its Application ID and Application Secret.<br>'
                . '2. Set the OAuth Redirect URL of the application to <code>' . self::e(self::redirectUrl()) . '</code>, then click the authorise link in the module description.<br>'
                . '3. Choose the Square location, then schedule the daily token refresh (see README.md).</p>',
        ];
    }

    /** Create/repair the square_payments table (kept on remove() because it links orders to Square payments). */
    protected function tableCheckup(): void
    {
        global $db, $sniffer;

        if (!$sniffer->table_exists(TABLE_SQUARE_PAYMENTS)) {
            $db->Execute(
                "CREATE TABLE IF NOT EXISTS " . TABLE_SQUARE_PAYMENTS . " (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    order_id INT UNSIGNED NOT NULL,
                    location_id VARCHAR(40) NOT NULL DEFAULT '',
                    payment_id VARCHAR(255) DEFAULT NULL,
                    sq_order VARCHAR(255) DEFAULT NULL,
                    action VARCHAR(40) DEFAULT NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    KEY idx_order_id (order_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
            return;
        }
        if (!$sniffer->field_exists(TABLE_SQUARE_PAYMENTS, 'payment_id')) {
            $db->Execute("ALTER TABLE " . TABLE_SQUARE_PAYMENTS . " ADD payment_id VARCHAR(255) DEFAULT NULL AFTER location_id");
        }
        if (!$sniffer->field_exists(TABLE_SQUARE_PAYMENTS, 'sq_order')) {
            $db->Execute("ALTER TABLE " . TABLE_SQUARE_PAYMENTS . " ADD sq_order VARCHAR(255) DEFAULT NULL AFTER payment_id");
        }
        if (!$sniffer->field_exists(TABLE_SQUARE_PAYMENTS, 'action')) {
            $db->Execute("ALTER TABLE " . TABLE_SQUARE_PAYMENTS . " ADD action VARCHAR(40) DEFAULT NULL");
        }
        if (!$sniffer->field_exists(TABLE_SQUARE_PAYMENTS, 'created_at')) {
            $db->Execute("ALTER TABLE " . TABLE_SQUARE_PAYMENTS . " ADD created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
        } else {
            // 1.0.x created the column with ON UPDATE CURRENT_TIMESTAMP, so every capture/void overwrote it
            $column = $db->Execute("SHOW COLUMNS FROM " . TABLE_SQUARE_PAYMENTS . " LIKE 'created_at'");
            if (!$column->EOF && stripos((string)($column->fields['Extra'] ?? ''), 'on update') !== false) {
                $db->Execute("ALTER TABLE " . TABLE_SQUARE_PAYMENTS . " MODIFY created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
            }
        }
        if (!$sniffer->indexExists(TABLE_SQUARE_PAYMENTS, 'idx_order_id')) {
            $db->Execute("ALTER TABLE " . TABLE_SQUARE_PAYMENTS . " ADD INDEX idx_order_id (order_id)");
        }
    }
}

// -----
// Admin configuration helpers (used by the set_function of the module's keys).
//
if (!function_exists('zen_cfg_pull_down_squareWebPay_locations')) {
    /** Location selector. Falls back to a text field (keeping the saved value) when Square can't be reached. */
    function zen_cfg_pull_down_squareWebPay_locations($location, $key = '')
    {
        $name = ($key !== '') ? 'configuration[' . $key . ']' : 'configuration_value';
        // modules.php passes the stored value with double quotes HTML-encoded
        $location = htmlspecialchars_decode((string)$location, ENT_COMPAT);
        $module = new square_webPay();
        $pulldown = $module->getLocationsPulldownArray();
        if ($pulldown === []) {
            return zen_draw_input_field($name, $location, 'class="form-control"')
                . '<br><small>Square locations could not be listed (authorise the module first). Format: Name:[LOCATION_ID]:CURRENCY</small>';
        }
        $options = [['id' => '', 'text' => '-- first active card-processing location --']];
        $known = false;
        foreach ($pulldown as $option) {
            $known = $known || ($option['id'] === $location);
            $options[] = $option;
        }
        if ($location !== '' && !$known) {
            $options[] = ['id' => $location, 'text' => $location . ' (saved value, not found in Square)'];
        }
        return zen_draw_pull_down_menu($name, $options, $location, 'class="form-control"');
    }
}

if (!function_exists('zen_cfg_sqwebpay_secret_input')) {
    /** Masked input for secrets/tokens (zen_cfg_password_input limits values to 40 characters; Square's are longer). */
    function zen_cfg_sqwebpay_secret_input($value, $key = '')
    {
        $name = ($key !== '') ? 'configuration[' . $key . ']' : 'configuration_value';
        $value = htmlspecialchars_decode((string)$value, ENT_COMPAT);
        return '<input type="password" name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '" maxlength="255" autocomplete="off" spellcheck="false" class="form-control">';
    }
}

if (!function_exists('zen_cfg_sqwebpay_token_expiry')) {
    /**
     * Token expiry: shown read-only and kept on save, with a checkbox to clear it (needed when a personal
     * access token, which never expires, replaces an OAuth token).  The checkbox comes after the hidden
     * field, so when ticked its empty value is the one PHP keeps.
     */
    function zen_cfg_sqwebpay_token_expiry($value, $key = '')
    {
        $name = htmlspecialchars(($key !== '') ? 'configuration[' . $key . ']' : 'configuration_value', ENT_QUOTES, 'UTF-8');
        $value = htmlspecialchars_decode((string)$value, ENT_COMPAT);
        $html = ($value === '' ? '(none: the stored token does not expire)' : htmlspecialchars($value, ENT_QUOTES, 'UTF-8'))
            . '<input type="hidden" name="' . $name . '" value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '">';
        if ($value !== '') {
            $html .= '<br><label><input type="checkbox" name="' . $name . '" value=""> Clear it (only when the token above is a personal access token, not an OAuth token)</label>';
        }
        return $html;
    }
}

if (!function_exists('zen_cfg_sqwebpay_masked_readonly')) {
    /** Read-only, masked display that keeps the stored value on save. */
    function zen_cfg_sqwebpay_masked_readonly($value, $key = '')
    {
        $name = ($key !== '') ? 'configuration[' . $key . ']' : 'configuration_value';
        $value = htmlspecialchars_decode((string)$value, ENT_COMPAT);
        return ($value === '' ? '(empty)' : str_repeat('*', 16)) . '<input type="hidden" name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '">';
    }
}
