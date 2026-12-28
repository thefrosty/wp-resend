<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Admin;

use DateTimeImmutable;
use Dwnload\WpSettingsApi\ActionHookName;
use Dwnload\WpSettingsApi\WpSettingsApi;
use TheFrosty\WpResend\Quota\Period;
use TheFrosty\WpResend\Quota\Quota;
use TheFrosty\WpResend\Settings\Settings;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use function __;
use function current_user_can;
use function esc_attr;
use function esc_html;
use function esc_html__;
use function esc_url;
use function get_option;
use function number_format_i18n;
use function printf;
use function sprintf;
use function wp_add_dashboard_widget;
use function wp_date;

/**
 * Class QuotaStats
 * "Emails sent": how much of Resend's limits is used, on the dashboard and below the settings.
 * @package TheFrosty\WpResend\Admin
 */
final class QuotaStats extends AbstractHookProvider
{

    public const string WIDGET_ID = 'wp_resend_quota';
    private const string USAGE_URL = 'https://resend.com/settings/usage';

    /**
     * QuotaStats constructor.
     * @param Quota $quota
     */
    public function __construct(private readonly Quota $quota)
    {
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        // Above the test email form.
        $this->addAction(ActionHookName::AFTER_SETTINGS_SECTIONS_FORM, [$this, 'renderOnSettingsPage'], 5);
        $this->addAction('wp_dashboard_setup', [$this, 'addDashboardWidget']);
    }

    /**
     * Render the counts.
     */
    public function render(): void
    {
        $reported = $this->quota->getReported();
        if ($reported === null) {
            printf(
                '<p>%s</p>',
                esc_html__('Nothing to show yet. The counts appear once this site sends an email.', 'wp-resend')
            );

            return;
        }

        foreach (Period::cases() as $period) {
            $this->renderPeriod($period);
        }

        printf(
            '<p class="description">%s</p><p><a href="%s" target="_blank" rel="noopener">%s</a></p>',
            esc_html(sprintf(
                /* translators: %s: a date and time. */
                __('Resend’s own count, from the last email on %s. It has everything the account sent.', 'wp-resend'),
                self::formatDate($reported, get_option('date_format') . ' ' . get_option('time_format'))
            )),
            esc_url(self::USAGE_URL),
            esc_html__('See the usage in Resend (opens in a new tab)', 'wp-resend')
        );
    }

    /**
     * Add the dashboard widget, for those who can change the settings.
     */
    protected function addDashboardWidget(): void
    {
        if (current_user_can(WpSettingsApi::CAPABILITY) && Settings::isComplete()) {
            wp_add_dashboard_widget(self::WIDGET_ID, esc_html__('Emails sent', 'wp-resend'), $this->render(...));
        }
    }

    /**
     * Render the counts below the settings.
     * @param WpSettingsApi $wp_settings_api
     */
    protected function renderOnSettingsPage(WpSettingsApi $wp_settings_api): void
    {
        if ($wp_settings_api->isCurrentMenuSlug(Settings::MENU_SLUG) && Settings::isComplete()) {
            printf('<h2>%s</h2>', esc_html__('Emails sent', 'wp-resend'));
            $this->render();
        }
    }

    /**
     * Format a date in the site's time zone.
     * @param DateTimeImmutable $date
     * @param string $format
     * @return string
     */
    private static function formatDate(DateTimeImmutable $date, string $format): string
    {
        return (string)wp_date($format, $date->getTimestamp());
    }

    /**
     * Render a period's count, if the plan has one.
     * @param Period $period
     */
    private function renderPeriod(Period $period): void
    {
        $used = $this->quota->getUsed($period);
        if ($used === null) {
            return;
        }

        printf(
            '<h3>%s</h3>',
            $period === Period::Day ? esc_html__('Today', 'wp-resend') : esc_html__('This month', 'wp-resend')
        );
        $limit = $this->quota->getLimit($period);
        if ($limit === null) {
            printf(
                '<p>%s</p>',
                esc_html(sprintf(
                    /* translators: %s: a number of emails. */
                    __('%s sent. Add your plan’s limit in the settings to see how much is left.', 'wp-resend'),
                    number_format_i18n($used)
                ))
            );

            return;
        }

        $percent = (int)$this->quota->getPercent($period);
        printf(
            '<p>%1$s%2$s%3$s</p><progress style="width: 100%%; max-width: 25em" max="%4$s" value="%5$s" ' .
            'aria-hidden="true"></progress>',
            esc_html(sprintf(
                /* translators: 1: emails sent, 2: the limit, 3: a percentage. */
                __('%1$s of %2$s sent (%3$d%%).', 'wp-resend'),
                number_format_i18n($used),
                number_format_i18n($limit),
                $percent
            )),
            match (true) {
                $percent >= Quota::PERCENT => sprintf(
                    ' <strong>%s</strong>',
                    esc_html__('Limit reached.', 'wp-resend')
                ),
                $percent >= Quota::WARNING_PERCENT => sprintf(
                    ' <strong>%s</strong>',
                    esc_html__('Close to the limit.', 'wp-resend')
                ),
                default => '',
            },
            $period === Period::Day ? ' ' . esc_html(sprintf(
                /* translators: %s: a time. */
                __('Starts again at %s.', 'wp-resend'),
                self::formatDate(Quota::getNextDay(), (string)get_option('time_format'))
            )) : '',
            esc_attr((string)$limit),
            esc_attr((string)$used)
        );
    }
}
