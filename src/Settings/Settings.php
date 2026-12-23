<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Settings;

use Dwnload\WpSettingsApi\Api\Options;

/**
 * Class Settings
 * Read them with Options::getSecret() (API key) and Options::getOption().
 * @package TheFrosty\WpResend\Settings
 */
final class Settings
{

    public const string SECTION = 'wp_resend_settings';
    public const string SETTING_API_KEY = 'api_key';
    public const string SETTING_FROM_EMAIL = 'from_email';
    public const string SETTING_FROM_NAME = 'from_name';

    /**
     * Whether there's enough to send with: an API key and a sender address.
     * @return bool
     */
    public static function isComplete(): bool
    {
        return !empty(Options::getSecret(self::SETTING_API_KEY, self::SECTION)) &&
            !empty(Options::getOption(self::SETTING_FROM_EMAIL, self::SECTION));
    }
}
