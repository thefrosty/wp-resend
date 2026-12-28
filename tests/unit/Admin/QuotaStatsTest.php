<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpResend\Admin;

use Dwnload\WpSettingsApi\ActionHookName;
use Dwnload\WpSettingsApi\Api\PluginSettings;
use Dwnload\WpSettingsApi\WpSettingsApi;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\Tests\WpResend\TestCase;
use TheFrosty\WpResend\Admin\QuotaStats;
use TheFrosty\WpResend\Quota\Period;
use TheFrosty\WpResend\Quota\Quota;
use TheFrosty\WpResend\Settings\Settings;
use function do_action;
use function get_echo;
use function remove_all_actions;
use function set_current_screen;
use function wp_set_current_user;

/**
 * Class QuotaStatsTest
 * @package TheFrosty\Tests\WpResend\Admin
 */
#[CoversClass(QuotaStats::class)]
#[UsesClass(Period::class)]
#[UsesClass(Quota::class)]
#[UsesClass(Settings::class)]
final class QuotaStatsTest extends TestCase
{

    private Quota $quota;

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        require_once ABSPATH . 'wp-admin/includes/dashboard.php';
        remove_all_actions(ActionHookName::AFTER_SETTINGS_SECTIONS_FORM);
        remove_all_actions('wp_dashboard_setup');
        $this->quota = new Quota();
        $stats = new QuotaStats($this->quota);
        $stats->setPlugin($this->plugin);
        $stats->addHooks();
        $this->saveSettings();
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        unset($GLOBALS['wp_meta_boxes']);
        set_current_screen('front');
        parent::tearDown();
    }

    /**
     * It's below our settings, and not on another plugin's page.
     */
    public function testSettingsPage(): void
    {
        $this->assertStringContainsString('Nothing to show yet.', $this->getSettingsPage());

        $this->quota->record(12, 340);
        $html = $this->getSettingsPage();
        $this->assertStringContainsString('12 of 100 sent (12%).', $html);
        $this->assertStringContainsString('Starts again at', $html);
        $this->assertStringContainsString('340 of 3,000 sent (11%).', $html);
        $this->assertStringNotContainsString('<strong>', $html);

        $this->assertSame('', $this->getSettingsPage('another-page'));

        $this->saveSettings([Settings::SETTING_API_KEY => '']);
        $this->assertSame('', $this->getSettingsPage());
    }

    /**
     * It says when a limit is close or reached.
     */
    public function testWarnings(): void
    {
        $this->quota->record(80, 3000);
        $html = $this->getSettingsPage();
        $this->assertStringContainsString('Close to the limit.', $html);
        $this->assertStringContainsString('Limit reached.', $html);
    }

    /**
     * A paid plan has no "Today".
     */
    public function testPaidPlan(): void
    {
        $this->quota->record(null, 4000);
        $html = $this->getSettingsPage();
        $this->assertStringNotContainsString('Today', $html);
        $this->assertStringContainsString('4,000 sent. Add your plan’s limit', $html);
    }

    /**
     * Only those who can change the settings see it on the dashboard.
     */
    public function testDashboardWidget(): void
    {
        foreach (['editor' => false, 'administrator' => true] as $role => $is_visible) {
            $GLOBALS['wp_meta_boxes'] = [];
            wp_set_current_user(self::factory()->user->create(['role' => $role]));
            set_current_screen('dashboard');
            do_action('wp_dashboard_setup');
            $this->assertSame(
                $is_visible,
                isset($GLOBALS['wp_meta_boxes']['dashboard']['normal']['core'][QuotaStats::WIDGET_ID])
            );
        }
    }

    /**
     * Render what's below a page's settings.
     * @param string $menu_slug
     * @return string
     */
    private function getSettingsPage(string $menu_slug = Settings::MENU_SLUG): string
    {
        $settings = $menu_slug === Settings::MENU_SLUG ? Settings::factory('1.0.0') : new PluginSettings([
            'menu-slug' => $menu_slug,
        ]);

        return get_echo('do_action', [ActionHookName::AFTER_SETTINGS_SECTIONS_FORM, new WpSettingsApi($settings)]);
    }
}
