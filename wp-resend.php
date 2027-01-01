<?php
/**
 * Plugin Name: WP Resend
 * Description: Send all WordPress email through Resend, using the official Resend PHP SDK.
 * Author: Austin Passy
 * Author URI: https://austin.passy.co/
 * Version: 1.2.2
 * Requires at least: 7.0
 * Tested up to: 7.2.0
 * Requires PHP: 8.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Plugin URI: https://github.com/thefrosty/wp-resend
 * Update URI: https://github.com/thefrosty/wp-resend
 */

namespace TheFrosty\WpResend;

defined('ABSPATH') || exit;

use Dwnload\WpSettingsApi\WpSettingsApi;
use TheFrosty\WpResend\Quota\Quota;
use TheFrosty\WpResend\Settings\Settings;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginAutoUpdates;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginUpdateCheck;
use WP_CLI;
use function defined;

$quota = new Quota();

PluginFactory::create('wp-resend', __FILE__)
    ->add(new Admin\QuotaStats($quota))
    ->add(new Admin\TestEmailForm())
    ->add(new Mail\WpMail())
    ->add($quota)
    ->add(new Settings())
    ->add(new WpSettingsApi(Settings::factory('1.2.2')))
    ->add(new Webhook\Endpoint())
    // Composer owns updates, not WordPress.
    ->add(new DisablePluginAutoUpdates())
    ->add(new DisablePluginUpdateCheck())
    ->initialize();

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command(Cli\TestCommand::COMMAND, new Cli\TestCommand());
}
