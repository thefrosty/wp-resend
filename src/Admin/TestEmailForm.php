<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Admin;

use Dwnload\WpSettingsApi\ActionHookName;
use Dwnload\WpSettingsApi\WpSettingsApi;
use TheFrosty\WpResend\Mail\TestEmail;
use TheFrosty\WpResend\Settings\Settings;
use TheFrosty\WpUtilities\Api\TransientsTrait;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use WP_Http;
use function __;
use function add_query_arg;
use function add_settings_error;
use function admin_url;
use function check_admin_referer;
use function current_user_can;
use function esc_attr;
use function esc_html;
use function esc_html__;
use function esc_url;
use function get_settings_errors;
use function is_string;
use function is_wp_error;
use function printf;
use function sanitize_email;
use function sprintf;
use function submit_button;
use function TheFrosty\WpUtilities\exitOrThrow;
use function TheFrosty\WpUtilities\getRequest;
use function wp_die;
use function wp_get_current_user;
use function wp_nonce_field;
use function wp_safe_redirect;
use function wp_unslash;

/**
 * Class TestEmailForm
 * The "Send a test email" form, below the settings.
 * @package TheFrosty\WpResend\Admin
 */
final class TestEmailForm extends AbstractHookProvider
{

    use TransientsTrait;

    public const string ACTION = 'wp_resend_test_email';
    public const string FIELD_EMAIL = 'email';

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction(ActionHookName::AFTER_SETTINGS_SECTIONS_FORM, [$this, 'render']);
        $this->addAction('admin_post_' . self::ACTION, [$this, 'handle']);
    }

    /**
     * Render the form.
     * @param WpSettingsApi $wp_settings_api
     */
    protected function render(WpSettingsApi $wp_settings_api): void
    {
        if (!$wp_settings_api->isCurrentMenuSlug(Settings::MENU_SLUG)) {
            return;
        }

        printf(
            '<form action="%1$s" method="post"><h2>%2$s</h2>' .
            '<input type="hidden" name="action" value="%3$s">' .
            '<p><label for="%3$s">%4$s</label><br>' .
            '<input type="email" class="regular-text" id="%3$s" name="%5$s" value="%6$s" required></p>',
            esc_url(admin_url('admin-post.php')),
            esc_html__('Send a test email', 'wp-resend'),
            esc_attr(self::ACTION),
            esc_html__('Save your settings first, then send to:', 'wp-resend'),
            esc_attr(self::FIELD_EMAIL),
            esc_attr(wp_get_current_user()->user_email)
        );
        wp_nonce_field(self::ACTION);
        submit_button(__('Send Test Email', 'wp-resend'), 'secondary');
        echo '</form>';
    }

    /**
     * Send the test email, and go back to the settings page with the result.
     */
    protected function handle(): never
    {
        check_admin_referer(self::ACTION);

        if (!current_user_can(WpSettingsApi::CAPABILITY)) {
            wp_die(
                esc_html__('You are not allowed to send a test email.', 'wp-resend'),
                '',
                ['response' => WP_Http::FORBIDDEN]
            );
        }

        $email = getRequest()->request->all()[self::FIELD_EMAIL] ?? '';
        $email = is_string($email) ? sanitize_email(wp_unslash($email)) : '';
        $result = TestEmail::send($email);

        add_settings_error(
            self::ACTION,
            self::ACTION,
            is_wp_error($result) ?
                // The reason can come from the API, and settings errors aren't escaped.
                esc_html($result->get_error_message()) :
                sprintf(
                    /* translators: %s: an email address. */
                    esc_html__('Test email sent to %s.', 'wp-resend'),
                    esc_html($email)
                ),
            is_wp_error($result) ? 'error' : 'success'
        );
        $this->setTransient(
            WpSettingsApi::SETTINGS_ERRORS_TRANSIENT,
            get_settings_errors(),
            WpSettingsApi::SETTINGS_ERRORS_EXPIRATION
        );

        // WordPress only shows the saved errors with this argument.
        wp_safe_redirect(add_query_arg('settings-updated', 'true', Settings::getUrl()));
        exitOrThrow();
    }
}
