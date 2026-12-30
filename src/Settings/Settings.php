<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Settings;

use Dwnload\WpSettingsApi\Api\Options;
use Dwnload\WpSettingsApi\Api\PluginSettings;
use Dwnload\WpSettingsApi\Api\SettingField;
use Dwnload\WpSettingsApi\Api\SettingSection;
use Dwnload\WpSettingsApi\Settings\FieldManager;
use Dwnload\WpSettingsApi\Settings\FieldTypes;
use Dwnload\WpSettingsApi\Settings\SectionManager;
use Dwnload\WpSettingsApi\SettingsApiFactory;
use Dwnload\WpSettingsApi\WpSettingsApi;
use TheFrosty\WpResend\Webhook\Endpoint;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use function add_query_arg;
use function admin_url;
use function array_unshift;
use function current_user_can;
use function esc_html;
use function esc_html__;
use function esc_url;
use function get_current_screen;
use function in_array;
use function sprintf;
use function wp_admin_notice;

/**
 * Class Settings
 * The settings page: Settings → Resend.
 * Read the settings with Options::getSecret() (API key) and Options::getOption().
 * @package TheFrosty\WpResend\Settings
 */
final class Settings extends AbstractHookProvider
{

    public const string MENU_SLUG = self::DOMAIN . '-settings';
    public const string SECTION = self::PREFIX . 'settings';
    public const string SETTING_API_KEY = 'api_key';
    public const string SETTING_FROM_EMAIL = 'from_email';
    public const string SETTING_FROM_NAME = 'from_name';
    public const string SETTING_MONTHLY_LIMIT = 'monthly_limit';
    public const string SETTING_WEBHOOK_SECRET = 'webhook_secret';
    private const string API_KEYS_URL = 'https://resend.com/api-keys';
    private const string DOMAIN = 'wp-resend';
    private const string DOMAINS_URL = 'https://resend.com/domains';
    private const string PREFIX = 'wp_resend_';
    private const string WEBHOOKS_URL = 'https://resend.com/webhooks';

    /**
     * Create the PluginSettings object.
     * @param string $version
     * @return PluginSettings
     */
    public static function factory(string $version): PluginSettings
    {
        return SettingsApiFactory::create([
            'domain' => self::DOMAIN,
            'file' => __FILE__,
            'menu-slug' => self::MENU_SLUG,
            'menu-title' => 'Resend',
            'page-title' => 'Resend Settings',
            'prefix' => self::PREFIX,
            'version' => $version,
        ]);
    }

    /**
     * Get the settings page's URL.
     * @return string
     */
    public static function getUrl(): string
    {
        return add_query_arg('page', self::MENU_SLUG, admin_url('options-general.php'));
    }

    /**
     * Whether there's enough to send with: an API key and a sender address.
     * @return bool
     */
    public static function isComplete(): bool
    {
        return !empty(Options::getSecret(self::SETTING_API_KEY, self::SECTION)) &&
            !empty(Options::getOption(self::SETTING_FROM_EMAIL, self::SECTION));
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction(WpSettingsApi::HOOK_INIT, [$this, 'init'], 10, 3);
        $this->addAction('admin_notices', [$this, 'adminNotice']);
        $this->addFilter('plugin_action_links_' . $this->getPlugin()->getBasename(), [$this, 'addSettingsLink']);
    }

    /**
     * Register the section and its fields.
     * Not on HOOK_INIT_SLUG__S: up to version 4.4.0 of the library (and another plugin's copy can load first), it also
     * fires for other plugins, which adds our section to their settings pages.
     * @param SectionManager $section_manager
     * @param FieldManager $field_manager
     * @param WpSettingsApi $wp_settings_api
     */
    protected function init(
        SectionManager $section_manager,
        FieldManager $field_manager,
        WpSettingsApi $wp_settings_api
    ): void {
        if (!$wp_settings_api->isCurrentMenuSlug(self::MENU_SLUG)) {
            return;
        }

        $section_id = $section_manager->addSection(
            new SettingSection([
                SettingSection::SECTION_ID => self::SECTION,
                SettingSection::SECTION_TITLE => 'Resend',
            ])
        );

        $field_manager->addField(
            new SettingField([
                SettingField::NAME => self::SETTING_API_KEY,
                SettingField::LABEL => esc_html__('API Key', 'wp-resend'),
                SettingField::DESC => sprintf(
                    /* translators: %s: a link to the API keys page. */
                    esc_html__('Create one with "Sending access" at %s.', 'wp-resend'),
                    $this->getLink(self::API_KEYS_URL)
                ),
                SettingField::TYPE => FieldTypes::FIELD_TYPE_SECRET,
                SettingField::SECTION_ID => $section_id,
            ])
        );

        $field_manager->addField(
            new SettingField([
                SettingField::NAME => self::SETTING_FROM_EMAIL,
                SettingField::LABEL => esc_html__('From Email', 'wp-resend'),
                SettingField::DESC => sprintf(
                    /* translators: %s: a link to the domains page. */
                    esc_html__('All email is sent from this address. Its domain must be verified at %s.', 'wp-resend'),
                    $this->getLink(self::DOMAINS_URL)
                ),
                SettingField::TYPE => FieldTypes::FIELD_TYPE_EMAIL,
                SettingField::SECTION_ID => $section_id,
            ])
        );

        $field_manager->addField(
            new SettingField([
                SettingField::NAME => self::SETTING_FROM_NAME,
                SettingField::LABEL => esc_html__('From Name', 'wp-resend'),
                SettingField::DESC => esc_html__('Optional.', 'wp-resend'),
                SettingField::TYPE => FieldTypes::FIELD_TYPE_TEXT,
                SettingField::SECTION_ID => $section_id,
            ])
        );

        $field_manager->addField(
            new SettingField([
                SettingField::NAME => self::SETTING_MONTHLY_LIMIT,
                SettingField::LABEL => esc_html__('Monthly Limit', 'wp-resend'),
                SettingField::DESC => esc_html__(
                    'How many emails a month a paid plan has. The free plan’s limits are known.',
                    'wp-resend'
                ),
                SettingField::TYPE => FieldTypes::FIELD_TYPE_NUMBER,
                SettingField::SECTION_ID => $section_id,
            ])
        );

        $field_manager->addField(
            new SettingField([
                SettingField::NAME => self::SETTING_WEBHOOK_SECRET,
                SettingField::LABEL => esc_html__('Webhook Signing Secret', 'wp-resend'),
                SettingField::DESC => sprintf(
                    /* translators: 1: a link to the webhooks page, 2: this site's webhook address. */
                    esc_html__(
                        'Optional. Add a webhook at %1$s with the address %2$s to hear about bounces and spam reports.',
                        'wp-resend'
                    ),
                    $this->getLink(self::WEBHOOKS_URL),
                    sprintf('<code>%s</code>', esc_html(Endpoint::getUrl()))
                ),
                SettingField::TYPE => FieldTypes::FIELD_TYPE_SECRET,
                SettingField::SECTION_ID => $section_id,
            ])
        );
    }

    /**
     * Say so when email isn't sent through Resend yet, on the Plugins and settings pages.
     */
    protected function adminNotice(): void
    {
        if (
            !in_array(get_current_screen()?->id, ['plugins', 'settings_page_' . self::MENU_SLUG], true) ||
            !current_user_can(WpSettingsApi::CAPABILITY) ||
            self::isComplete()
        ) {
            return;
        }

        wp_admin_notice(
            sprintf(
                /* translators: %s: the settings page's URL. */
                __(
                    'Email is not sent through Resend yet. <a href="%s">Add an API key and a sender address</a>.',
                    'wp-resend'
                ),
                esc_url(self::getUrl())
            ),
            ['type' => 'warning']
        );
    }

    /**
     * Add a link to the settings page on the Plugins page.
     * @param array<int|string, string> $actions
     * @return array<int|string, string>
     */
    protected function addSettingsLink(array $actions): array
    {
        array_unshift(
            $actions,
            sprintf('<a href="%s">%s</a>', esc_url(self::getUrl()), esc_html__('Settings', 'wp-resend'))
        );

        return $actions;
    }

    /**
     * Get a link that opens in a new tab.
     * @param string $url
     * @return string
     */
    private function getLink(string $url): string
    {
        return sprintf('<a href="%1$s" target="_blank" rel="noopener">%1$s</a>', esc_url($url));
    }
}
