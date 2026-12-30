<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpResend\Settings;

use Dwnload\WpSettingsApi\Api\PluginSettings;
use Dwnload\WpSettingsApi\Settings\FieldManager;
use Dwnload\WpSettingsApi\Settings\FieldTypes;
use Dwnload\WpSettingsApi\Settings\SectionManager;
use Dwnload\WpSettingsApi\WpSettingsApi;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\Tests\WpResend\TestCase;
use TheFrosty\WpResend\Settings\Settings;
use TheFrosty\WpResend\Webhook\Endpoint;
use function apply_filters;
use function array_map;
use function array_values;
use function do_action;
use function get_echo;
use function remove_all_actions;
use function remove_all_filters;
use function set_current_screen;
use function wp_set_current_user;

/**
 * Class SettingsTest
 * @package TheFrosty\Tests\WpResend\Settings
 */
#[CoversClass(Settings::class)]
#[UsesClass(Endpoint::class)]
final class SettingsTest extends TestCase
{

    private const string SCREEN = 'settings_page_' . Settings::MENU_SLUG;

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        remove_all_actions('admin_notices');
        remove_all_filters('plugin_action_links_' . $this->plugin->getBasename());
        $settings = new Settings();
        $settings->setPlugin($this->plugin);
        $settings->addHooks();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        set_current_screen('front');
        parent::tearDown();
    }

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

    /**
     * Every plugin that uses the settings library fires the same hook. Theirs doesn't get our section.
     */
    public function testSectionIsOnlyOnItsOwnPage(): void
    {
        $slug = 'other-plugin-settings';
        $api = new WpSettingsApi(new PluginSettings(['menu-slug' => $slug]));
        do_action(WpSettingsApi::HOOK_INIT, new SectionManager($api), new FieldManager(), $api);

        $this->assertSame([], SectionManager::getSection($slug));
    }

    /**
     * The fields are in the option the mailer reads, and the key is a secret.
     */
    public function testFields(): void
    {
        $api = new WpSettingsApi(Settings::factory('1.0.0'));
        do_action(
            WpSettingsApi::HOOK_INIT,
            new SectionManager($api),
            new FieldManager(),
            $api
        );

        $types = [];
        foreach (array_values((array)FieldManager::getFields()[Settings::SECTION]) as $field) {
            $types[$field->getName()] = $field->getType();
        }
        $this->assertSame(
            [
                Settings::SETTING_API_KEY => FieldTypes::FIELD_TYPE_SECRET,
                Settings::SETTING_FROM_EMAIL => FieldTypes::FIELD_TYPE_EMAIL,
                Settings::SETTING_FROM_NAME => FieldTypes::FIELD_TYPE_TEXT,
                Settings::SETTING_MONTHLY_LIMIT => FieldTypes::FIELD_TYPE_NUMBER,
                Settings::SETTING_WEBHOOK_SECRET => FieldTypes::FIELD_TYPE_SECRET,
            ],
            $types
        );
    }

    /**
     * The notice is only on two pages, for people who can fix it, until it's fixed.
     */
    public function testAdminNotice(): void
    {
        $notices = static fn(array $screens): array => array_map(
            static function (string $screen): bool {
                set_current_screen($screen);

                return get_echo('do_action', ['admin_notices']) !== '';
            },
            $screens
        );
        $screens = ['plugins', self::SCREEN, 'dashboard'];

        $this->assertSame([true, true, false], $notices($screens));

        $this->saveSettings();
        $this->assertSame([false, false, false], $notices($screens));

        $this->saveSettings([Settings::SETTING_API_KEY => '']);
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
        $this->assertSame([false, false, false], $notices($screens));
    }

    /**
     * The Plugins page links to the settings, first.
     */
    public function testSettingsLink(): void
    {
        $links = apply_filters('plugin_action_links_' . $this->plugin->getBasename(), ['deactivate' => 'Deactivate']);
        $this->assertCount(2, $links);
        $this->assertStringContainsString('options-general.php?page=' . Settings::MENU_SLUG, $links[0]);
    }
}
