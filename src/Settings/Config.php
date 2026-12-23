<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Settings;

use Dwnload\WpSettingsApi\Api\Options;
use function is_scalar;
use function trim;

/**
 * Class Config
 * Reads the plugin's settings. The option and its keys are the ones CloudCatch's "Send Emails with Resend" uses, so
 * switching from it keeps the API key and sender.
 * @package TheFrosty\WpResend\Settings
 */
final class Config
{

    public const string API_KEY = 'api_key';
    public const string FROM_EMAIL = 'from_email';
    public const string FROM_NAME = 'from_name';
    public const string SECTION = 'resend_settings';

    /**
     * Get the Resend API key.
     * @return string Empty when it isn't set, or can't be decrypted.
     */
    public static function getApiKey(): string
    {
        return trim((string)Options::getSecret(self::API_KEY, self::SECTION));
    }

    /**
     * Get the sender's email address.
     * @return string Empty when it isn't set.
     */
    public static function getFromEmail(): string
    {
        return self::getString(self::FROM_EMAIL);
    }

    /**
     * Get the sender's name.
     * @return string Empty when it isn't set.
     */
    public static function getFromName(): string
    {
        return self::getString(self::FROM_NAME);
    }

    /**
     * Whether there's enough to send with: an API key and a sender address.
     * @return bool
     */
    public static function isComplete(): bool
    {
        return self::getApiKey() !== '' && self::getFromEmail() !== '';
    }

    /**
     * Get a setting as a string.
     * @param string $key
     * @return string
     */
    private static function getString(string $key): string
    {
        $value = Options::getOption($key, self::SECTION);

        return is_scalar($value) ? trim((string)$value) : '';
    }
}
