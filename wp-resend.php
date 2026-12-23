<?php
/**
 * Plugin Name: WP Resend
 * Description: Send all WordPress email through Resend, using the official Resend PHP SDK.
 * Author: Austin Passy
 * Author URI: https://austin.passy.co/
 * Version: 1.0.0
 * Requires at least: 6.8
 * Tested up to: 7.2.0
 * Requires PHP: 8.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Plugin URI: https://github.com/thefrosty/wp-resend
 * GitHub Plugin URI: https://github.com/thefrosty/wp-resend
 * Update URI: https://github.com/thefrosty/wp-resend
 * Primary Branch: main
 * Release Asset: true
 */

namespace TheFrosty\WpResend;

defined('ABSPATH') || exit;

use Dwnload\WpSettingsApi\WpSettingsApi;
use TheFrosty\WpResend\Settings\Settings;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use TheFrosty\WpUtilities\Utils\Composer;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginAutoUpdates;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginUpdateCheck;
use TheFrosty\WpUtilities\WpAdmin\GitHubUpdateChecker;
use WP_CLI;
use function add_action;
use function class_exists;
use function defined;
use function esc_html__;
use function is_readable;
use function method_exists;
use function wp_admin_notice;

// Resend's own plugin and the SDK both declare a global `Resend` class, so loading the SDK here would be fatal.
if (class_exists('Resend', false) && !method_exists('Resend', 'client')) {
    add_action('admin_notices', static function (): void {
        wp_admin_notice(
            esc_html__(
                'WP Resend is not running, because the "Resend" plugin is also active. Deactivate one.',
                'wp-resend'
            ),
            ['type' => 'error']
        );
    });

    return;
}

if (is_readable(__DIR__ . '/vendor/autoload.php')) {
    include_once __DIR__ . '/vendor/autoload.php';
}

$plugin = PluginFactory::create('wp-resend', __FILE__);
$plugin
    ->add(new Admin\TestEmailForm())
    ->add(new Mail\WpMail())
    ->add(new Settings())
    ->add(new WpSettingsApi(Settings::factory('1.0.0')))
    // Installed with the site's Composer (no bundled vendor/): Composer owns updates, not WordPress.
    ->addIfCondition(DisablePluginUpdateCheck::class, Composer::isComposerInstall($plugin))
    ->addIfCondition(DisablePluginAutoUpdates::class, Composer::isComposerInstall($plugin))
    ->addOnHook(GitHubUpdateChecker::class, 'plugins_loaded', admin_only: true, args: ['thefrosty/wp-resend'])
    ->initialize();

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command(Cli\TestCommand::COMMAND, new Cli\TestCommand());
}
