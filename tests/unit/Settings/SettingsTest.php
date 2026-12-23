<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpResend\Settings;

use PHPUnit\Framework\Attributes\CoversClass;
use TheFrosty\Tests\WpResend\TestCase;
use TheFrosty\WpResend\Settings\Settings;

/**
 * Class SettingsTest
 * @package TheFrosty\Tests\WpResend\Settings
 */
#[CoversClass(Settings::class)]
final class SettingsTest extends TestCase
{

    /**
     * The API key and the sender's address are required; the name isn't.
     */
    public function testIsComplete(): void
    {
        $this->assertFalse(Settings::isComplete());

        $this->saveSettings();
        $this->assertTrue(Settings::isComplete());

        $this->saveSettings([Settings::SETTING_FROM_NAME => '']);
        $this->assertTrue(Settings::isComplete());

        $this->saveSettings([Settings::SETTING_API_KEY => '']);
        $this->assertFalse(Settings::isComplete());

        $this->saveSettings([Settings::SETTING_FROM_EMAIL => '']);
        $this->assertFalse(Settings::isComplete());
    }
}
