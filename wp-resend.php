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
 * Update URI: https://github.com/thefrosty/wp-resend
 */

namespace TheFrosty\WpResend;

defined('ABSPATH') || exit;

use Dwnload\WpSettingsApi\WpSettingsApi;
use TheFrosty\WpResend\Settings\Settings;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginAutoUpdates;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginUpdateCheck;
use WP_CLI;
use function add_action;
use function class_exists;
use function defined;
use function esc_html__;
use function wp_admin_notice;

// There's no bundled vendor/: the site's own Composer has to autoload the dependencies.
if (!class_exists(PluginFactory::class)) {
    add_action('admin_notices', static function (): void {
        wp_admin_notice(
            esc_html__('WP Resend is not running. Install it with Composer: thefrosty/wp-resend.', 'wp-resend'),
            ['type' => 'error']
        );
    });

    return;
}

PluginFactory::create('wp-resend', __FILE__)
    ->add(new Admin\TestEmailForm())
    ->add(new Mail\WpMail())
    ->add(new Settings())
    ->add(new WpSettingsApi(Settings::factory('1.0.0')))
    // Composer owns updates, not WordPress.
    ->add(new DisablePluginAutoUpdates())
    ->add(new DisablePluginUpdateCheck())
    ->initialize();

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command(Cli\TestCommand::COMMAND, new Cli\TestCommand());
}
