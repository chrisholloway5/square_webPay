<?php
/**
 *  Square WebPay: install, upgrade and uninstall steps for Zen Cart's Plugin Manager.
 *
 *  - Install takes over the settings, tokens and square_payments table of a 1.0.x or 2.0 module that was copied
 *    into the store's own folders, then deletes the files of those releases (released_files.txt).  A changed
 *    file, an unknown file and a file that can't be deleted stay where they are and are named in a message;
 *    they never stop the installation: Zen Cart uses the plugin's copy of a module when both exist.
 *  - Uninstall deletes the settings and tokens, takes the module out of Zen Cart's list of installed payment
 *    modules, and keeps the square_payments table.
 *
 *  copyright 2026 Progressive Robot
 *  Code is licensed under the MIT license.
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    private const MODULE_FILE = 'square_webPay.php';
    /** OAuth callback of the older releases, in the store's root folder. */
    private const OLD_HANDLER = 'squareWebPay_handler.php';
    /** Folders of the older releases that held nothing but this module. */
    private const OLD_FOLDERS = ['includes/modules/payment/square_webPay', 'includes/modules/payment/square_webPay_support'];
    /** File names shown per message; the rest is counted. */
    private const MAX_NAMES = 10;

    protected function executeInstall()
    {
        if (!$this->canInstall()) {
            return false;
        }
        $had_settings = $this->hasSettings();
        $this->upgradeSettings();
        $this->removeOldFiles();

        if ($had_settings) {
            $this->say(SQ_WEBPAY_INSTALL_TAKEN_OVER, 'success');
        } else {
            $this->say(SQ_WEBPAY_INSTALL_NEXT_FRESH, 'success');
        }
        if ($had_settings && class_exists('square_webPay', false) && method_exists('square_webPay', 'refreshScript')) {
            $this->say(sprintf(SQ_WEBPAY_INSTALL_NEW_ADDRESSES, $this->e(square_webPay::refreshScript()), $this->e(square_webPay::redirectUrl())), 'caution');
        }
        return true;
    }

    protected function executeUpgrade($oldVersion)
    {
        if (!$this->canInstall()) {
            return false;
        }
        $this->upgradeSettings();
        $this->removeOldFiles();
        return true;
    }

    protected function executeUninstall()
    {
        // the module's constructor then treats it as "not installed" for the rest of this request
        defined('SQ_WEBPAY_UNINSTALLING') || define('SQ_WEBPAY_UNINSTALLING', true);

        $this->executeInstallerSql("DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_key LIKE 'MODULE\_PAYMENT\_SQ\_WEBPAY\_%'");

        // Zen Cart rebuilds this list itself after an uninstall; this does not depend on it
        $installed = $this->getConfigurationKeyDetails('MODULE_PAYMENT_INSTALLED');
        if (is_array($installed)) {
            $modules = explode(';', (string)$installed['configuration_value']);
            if (in_array(self::MODULE_FILE, $modules, true)) {
                $modules = implode(';', array_diff($modules, [self::MODULE_FILE]));
                $this->executeInstallerSql("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '" . $this->dbConn->prepare_input($modules) . "', last_modified = now() WHERE configuration_key = 'MODULE_PAYMENT_INSTALLED' LIMIT 1");
            }
        }
        $this->say(sprintf(SQ_WEBPAY_UNINSTALLED, $this->e(DB_PREFIX . 'square_payments')), 'caution');
        return true;
    }

    /** Requirements; on failure nothing has been changed and the Plugin Manager shows the reason. */
    private function canInstall(): bool
    {
        $error = '';
        $zc_version = preg_replace('/[^0-9.].*$/', '', (string)zen_get_zcversion());
        $missing = array_filter(
            ['catalog/includes/modules/payment/' . self::MODULE_FILE, 'catalog/includes/modules/payment/square_webPay/autoload.php', 'catalog/includes/languages/english/modules/payment/lang.' . self::MODULE_FILE],
            fn(string $file): bool => !is_file($this->pluginDir . '/' . $file)
        );
        if (version_compare($zc_version, '2.2.1', '<')) {
            $error = sprintf(SQ_WEBPAY_INSTALL_ERROR_VERSION, $this->e($zc_version));
        } elseif ($missing !== []) {
            $error = sprintf(SQ_WEBPAY_INSTALL_ERROR_FILES, $this->e(implode(', ', $missing)));
        }
        if ($error === '') {
            return true;
        }
        $this->errorContainer->addError(0, $error, true);
        return false;
    }

    private function hasSettings(): bool
    {
        return (bool)$this->getConfigurationKeyDetails('MODULE_PAYMENT_SQ_WEBPAY_STATUS', true);
    }

    /**
     * Bring existing settings and the square_payments table to this version (values are kept).  The payment module
     * does the work, once per version.
     */
    private function upgradeSettings(): void
    {
        if (!$this->hasSettings()) {
            return;
        }
        if (!class_exists('square_webPay', false)) {
            foreach (require $this->pluginDir . '/catalog/includes/languages/english/modules/payment/lang.' . self::MODULE_FILE as $key => $text) {
                defined($key) || define($key, $text);
            }
            require_once $this->pluginDir . '/catalog/includes/modules/payment/' . self::MODULE_FILE;
        }
        // an older copy of the class may have been loaded before this page ran: the module then upgrades its
        // settings on the next visit to Modules > Payment
        if (method_exists('square_webPay', 'refreshScript')) {
            new square_webPay(true);
        }
    }

    /** Delete the files of 1.0.4 and 2.0 from the store's own folders, and say what was left. */
    private function removeOldFiles(): void
    {
        $root = rtrim(DIR_FS_CATALOG, '/') . '/';
        $real_root = realpath($root);
        $released = [];
        foreach (file(__DIR__ . '/released_files.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (preg_match('~^([0-9a-f]{32}) ((?!/)(?!.*\.\.).+)$~', $line, $m)) {
                $released[$m[2]][] = $m[1];
            }
        }
        if ($real_root === false || $released === []) {
            return;
        }

        // The payment module and its texts go last.  Zen Cart skips a payment module when one of them is missing, so
        // from here until it marks the plugin as enabled (right after this method), a customer who confirms a Square
        // payment would get an order without a payment.
        $last = [];
        foreach (['includes/languages/english/modules/payment/lang.', 'includes/languages/english/modules/payment/', 'includes/modules/payment/'] as $prefix) {
            $last[$prefix . self::MODULE_FILE] = $released[$prefix . self::MODULE_FILE] ?? [];
        }
        $results = ['removed' => [], 'modified' => [], 'not_deleted' => []];
        foreach ($released as $file => $checksums) {
            if (!isset($last[$file]) && is_file($root . $file)) {
                $results[$this->removeOldFile($root, $real_root, $file, $checksums)][] = $file;
            }
        }
        clearstatcache();

        $unknown = [];
        foreach (self::OLD_FOLDERS as $folder) {
            if (is_dir($root . $folder) && !is_link($root . $folder)) {
                $this->removeEmptyFolders($root . $folder);
                $unknown = array_merge($unknown, array_diff($this->listFiles($root, $folder), $results['modified'], $results['not_deleted']));
            }
        }
        // 2.0 brought this folder; with One Page Checkout it holds other files and stays
        $checkout_one = $root . 'includes/modules/pages/checkout_one';
        if ($results['removed'] !== [] && is_dir($checkout_one) && !is_link($checkout_one)) {
            @rmdir($checkout_one); // only succeeds when it is empty
        }
        foreach ($last as $file => $checksums) {
            if (is_file($root . $file)) {
                $results[$this->removeOldFile($root, $real_root, $file, $checksums)][] = $file;
            }
        }
        clearstatcache();

        if ($results['removed'] !== []) {
            $this->say(sprintf(SQ_WEBPAY_INSTALL_FILES_REMOVED, count($results['removed'])), 'success');
        }
        if (is_file($root . self::OLD_HANDLER)) {
            $this->say(SQ_WEBPAY_INSTALL_HANDLER_LEFT, 'error');
        }
        $this->sayFiles(SQ_WEBPAY_INSTALL_FILES_MODIFIED, $results['modified']);
        $this->sayFiles(SQ_WEBPAY_INSTALL_FILES_NOT_DELETED, $results['not_deleted']);
        $this->sayFiles(SQ_WEBPAY_INSTALL_FILES_UNKNOWN, $unknown);

        $translated = [];
        $pattern = $root . 'includes/languages/*/modules/payment/';
        foreach (array_merge(glob($pattern . 'lang.' . self::MODULE_FILE) ?: [], glob($pattern . self::MODULE_FILE) ?: []) as $path) {
            if (!str_starts_with($path, $root . 'includes/languages/english/')) {
                $translated[] = substr($path, strlen($root));
            }
        }
        $this->sayFiles(SQ_WEBPAY_INSTALL_FILES_TRANSLATED, $translated);
    }

    /**
     * Delete one file of an older release, if nobody changed it.
     *
     * @param list<string> $checksums
     * @return string 'removed', 'modified' or 'not_deleted'
     */
    private function removeOldFile(string $root, string $real_root, string $file, array $checksums): string
    {
        $path = $root . $file;
        $real_dir = realpath(dirname($path));
        if ($real_dir === false || !str_starts_with($real_dir . '/', $real_root . '/')) {
            return 'not_deleted'; // the folder is a link to somewhere else
        }
        $content = @file_get_contents($path);
        if ($content === false) {
            return 'not_deleted';
        }
        if (!in_array(md5(str_replace("\r", '', $content)), $checksums, true)) {
            return 'modified';
        }
        if (!@unlink($path)) {
            return 'not_deleted';
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
        return 'removed';
    }

    /** Remove empty folders below (and including) $dir; folders with files in them stay. */
    private function removeEmptyFolders(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && is_dir($dir . '/' . $entry) && !is_link($dir . '/' . $entry)) {
                $this->removeEmptyFolders($dir . '/' . $entry);
            }
        }
        if (array_diff(scandir($dir) ?: ['?'], ['.', '..']) === []) {
            @rmdir($dir);
        }
    }

    /** @return list<string> files below $folder, relative to $root */
    private function listFiles(string $root, string $folder): array
    {
        $files = [];
        foreach (is_dir($root . $folder) ? (scandir($root . $folder) ?: []) : [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $folder . '/' . $entry;
            if (is_dir($root . $path) && !is_link($root . $path)) {
                $files = array_merge($files, $this->listFiles($root, $path));
            } else {
                $files[] = $path;
            }
        }
        return $files;
    }

    /** @param list<string> $files */
    private function sayFiles(string $text, array $files): void
    {
        if ($files === []) {
            return;
        }
        $files = array_values($files);
        $shown = array_map(fn(string $file): string => '<code>' . $this->e($file) . '</code>', array_slice($files, 0, self::MAX_NAMES));
        if (count($files) > self::MAX_NAMES) {
            $shown[] = sprintf(SQ_WEBPAY_INSTALL_FILES_MORE, count($files) - self::MAX_NAMES);
        }
        $this->say($text . '<br>' . implode('<br>', $shown), 'warning');
        zen_record_admin_activity(strip_tags($text) . ' ' . implode(', ', array_slice($files, 0, 100)), 'warning');
    }

    /** Message on the next admin page.  The plugin's error container is not used: any entry there fails the install. */
    private function say(string $html, string $type): void
    {
        global $messageStack;

        if (is_object($messageStack)) {
            $messageStack->add_session($html, $type);
        }
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
