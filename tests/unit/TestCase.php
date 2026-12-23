<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpResend;

use TheFrosty\WpResend\Settings\Settings;
use TheFrosty\WpUtilities\Plugin\Plugin;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use function dirname;
use function update_option;

/**
 * Class TestCase
 * @package TheFrosty\Tests\WpResend
 */
class TestCase extends \WP_UnitTestCase
{

    protected const string API_KEY = 're_test_key';
    protected const string FROM_EMAIL = 'site@example.org';
    protected const string FROM_NAME = 'Example Site';

    protected Plugin $plugin;

    /**
     * @internal Workaround to allow the tests to run on PHPUnit 10.
     * @link https://core.trac.wordpress.org/ticket/59486
     */
    public function expectDeprecated(): void
    {
    }

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->plugin = PluginFactory::create('wp-resend', dirname(__DIR__, 2) . '/wp-resend.php');
    }

    /**
     * Fix for PHPUnit >= 11. No #[Override]: the latest WordPress test suite no longer has this method.
     */
    protected function checkRequirements(): void
    {
    }

    /**
     * Save the plugin's settings.
     * @param array<string, mixed> $settings Merged over a complete configuration.
     */
    protected function saveSettings(array $settings = []): void
    {
        update_option(
            Settings::SECTION,
            $settings + [
                Settings::SETTING_API_KEY => self::API_KEY,
                Settings::SETTING_FROM_EMAIL => self::FROM_EMAIL,
                Settings::SETTING_FROM_NAME => self::FROM_NAME,
            ]
        );
    }
}
