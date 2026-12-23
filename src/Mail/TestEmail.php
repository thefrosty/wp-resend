<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Mail;

use TheFrosty\WpResend\Settings\Settings;
use WP_Error;
use function __;
use function add_action;
use function get_bloginfo;
use function home_url;
use function is_email;
use function remove_action;
use function sprintf;
use function wp_mail;
use function wp_specialchars_decode;
use const ENT_QUOTES;

/**
 * Class TestEmail
 * Sends a test email with wp_mail(), the way every other email is sent.
 * @package TheFrosty\WpResend\Mail
 */
final class TestEmail
{

    public const string ERROR_FAILED = 'wp_resend_failed';
    public const string ERROR_INCOMPLETE = 'wp_resend_incomplete';
    public const string ERROR_INVALID_EMAIL = 'wp_resend_invalid_email';

    /**
     * Send a test email.
     * @param string $to
     * @return true|WP_Error The reason when it wasn't sent.
     */
    public static function send(string $to): true|WP_Error
    {
        if (!is_email($to)) {
            return new WP_Error(self::ERROR_INVALID_EMAIL, __('Enter a valid email address.', 'wp-resend'));
        }

        // Without this, WordPress would send it, which says nothing about Resend.
        if (!Settings::isComplete()) {
            return new WP_Error(self::ERROR_INCOMPLETE, __('Save an API key and a sender address first.', 'wp-resend'));
        }

        $error = new WP_Error(self::ERROR_FAILED, __('The email was not sent.', 'wp-resend'));
        $listener = static function (WP_Error $failure) use (&$error): void {
            $error = $failure;
        };

        add_action('wp_mail_failed', $listener);
        $sent = wp_mail(
            $to,
            sprintf(
                /* translators: %s: the site's name. */
                __('Test email from %s', 'wp-resend'),
                wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)
            ),
            sprintf(
                /* translators: %s: the site's URL. */
                __('It works: %s sends its email through Resend.', 'wp-resend'),
                home_url()
            )
        );
        remove_action('wp_mail_failed', $listener);

        return $sent ? true : $error;
    }
}
