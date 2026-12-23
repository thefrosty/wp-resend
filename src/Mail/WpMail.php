<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Mail;

use Dwnload\WpSettingsApi\Api\Options;
use PHPMailer\PHPMailer\PHPMailer;
use TheFrosty\WpResend\Settings\Settings;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use function add_action;
use const PHP_INT_MAX;

/**
 * Class WpMail
 * Makes wp_mail() send through Resend, once the settings are complete. Until then WordPress sends as usual.
 * @package TheFrosty\WpResend\Mail
 */
final class WpMail extends AbstractHookProvider
{

    /**
     * WpMail constructor.
     * @param ClientFactory $client_factory
     */
    public function __construct(private readonly ClientFactory $client_factory = new ClientFactory())
    {
    }

    /**
     * Add class hooks.
     * Not addAction(): it doesn't pass arguments by reference. Last, so other plugins' changes to the email are sent.
     */
    public function addHooks(): void
    {
        add_action('phpmailer_init', [$this, 'replaceMailer'], PHP_INT_MAX);
    }

    /**
     * Replace WordPress' mailer with ours.
     * @param PHPMailer $phpmailer
     */
    public function replaceMailer(PHPMailer &$phpmailer): void
    {
        if (!Settings::isComplete()) {
            return;
        }

        $phpmailer = new Mailer(
            $phpmailer,
            $this->client_factory->create((string)Options::getSecret(Settings::SETTING_API_KEY, Settings::SECTION)),
            (string)Options::getOption(Settings::SETTING_FROM_EMAIL, Settings::SECTION),
            (string)Options::getOption(Settings::SETTING_FROM_NAME, Settings::SECTION)
        );
    }
}
