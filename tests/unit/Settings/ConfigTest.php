<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpResend\Settings;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use TheFrosty\Tests\WpResend\TestCase;
use TheFrosty\WpResend\Settings\Config;
use function update_option;

/**
 * Class ConfigTest
 * @package TheFrosty\Tests\WpResend\Settings
 */
#[CoversClass(Config::class)]
final class ConfigTest extends TestCase
{

    /**
     * Settings that aren't enough to send with.
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function incompleteProvider(): array
    {
        return [
            'no key' => [[Config::API_KEY => '']],
            'blank key' => [[Config::API_KEY => ' ']],
            'no sender' => [[Config::FROM_EMAIL => '']],
            'malformed sender' => [[Config::FROM_EMAIL => ['site@example.org']]],
        ];
    }

    /**
     * Nothing is saved yet.
     */
    public function testDefaults(): void
    {
        $this->assertSame('', Config::getApiKey());
        $this->assertSame('', Config::getFromEmail());
        $this->assertSame('', Config::getFromName());
        $this->assertFalse(Config::isComplete());
    }

    /**
     * The option as CloudCatch's plugin saves it.
     */
    public function testReadsCloudCatchOption(): void
    {
        update_option('resend_settings', [
            'api_key' => ' re_123 ',
            'from_email' => 'shop@example.org',
            'from_name' => 'Shop',
        ]);

        $this->assertSame('re_123', Config::getApiKey());
        $this->assertSame('shop@example.org', Config::getFromEmail());
        $this->assertSame('Shop', Config::getFromName());
        $this->assertTrue(Config::isComplete());
    }

    /**
     * The sender's name is optional; the key and address aren't.
     * @param array<string, mixed> $settings
     */
    #[DataProvider('incompleteProvider')]
    public function testIncomplete(array $settings): void
    {
        $this->saveSettings($settings);
        $this->assertFalse(Config::isComplete());

        $this->saveSettings([Config::FROM_NAME => '']);
        $this->assertTrue(Config::isComplete());
    }
}
