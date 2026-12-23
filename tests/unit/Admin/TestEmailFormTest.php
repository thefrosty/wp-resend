<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpResend\Admin;

use Dwnload\WpSettingsApi\ActionHookName;
use Dwnload\WpSettingsApi\Api\PluginSettings;
use Dwnload\WpSettingsApi\WpSettingsApi;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\Tests\WpResend\Mail\MailTestCase;
use TheFrosty\WpResend\Admin\TestEmailForm;
use TheFrosty\WpResend\Exceptions\ApiException;
use TheFrosty\WpResend\Mail\ClientFactory;
use TheFrosty\WpResend\Mail\Mailer;
use TheFrosty\WpResend\Mail\TestEmail;
use TheFrosty\WpResend\Mail\WpMail;
use TheFrosty\WpResend\Settings\Settings;
use TheFrosty\WpUtilities\Exceptions\TerminationException;
use WP_Http;
use WPDieException;
use function add_filter;
use function do_action;
use function get_echo;
use function get_transient;
use function remove_all_actions;
use function wp_create_nonce;
use function wp_set_current_user;

/**
 * Class TestEmailFormTest
 * @package TheFrosty\Tests\WpResend\Admin
 */
#[CoversClass(TestEmailForm::class)]
#[UsesClass(ApiException::class)]
#[UsesClass(ClientFactory::class)]
#[UsesClass(Mailer::class)]
#[UsesClass(Settings::class)]
#[UsesClass(TestEmail::class)]
#[UsesClass(WpMail::class)]
final class TestEmailFormTest extends MailTestCase
{

    private const string HOOK = 'admin_post_' . TestEmailForm::ACTION;

    private string $location = '';

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        remove_all_actions(self::HOOK);
        remove_all_actions(ActionHookName::AFTER_SETTINGS_SECTIONS_FORM);
        $form = new TestEmailForm();
        $form->setPlugin($this->plugin);
        $form->addHooks();
        // Keep the location, and don't send a header.
        add_filter('wp_redirect', function (string $location): bool {
            $this->location = $location;

            return false;
        });
        $GLOBALS['wp_settings_errors'] = [];
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        $_POST = [];
        $_REQUEST = [];
        $GLOBALS['wp_settings_errors'] = [];
        parent::tearDown();
    }

    /**
     * It's only on this plugin's settings page.
     */
    public function testRender(): void
    {
        $this->logIn('administrator');
        $render = static fn(PluginSettings $settings): string => get_echo(
            'do_action',
            [ActionHookName::AFTER_SETTINGS_SECTIONS_FORM, new WpSettingsApi($settings)]
        );

        $html = $render(Settings::factory('1.0.0'));
        $this->assertStringContainsString('value="' . TestEmailForm::ACTION . '"', $html);
        $this->assertStringContainsString('admin-post.php', $html);
        $this->assertStringContainsString('_wpnonce', $html);
        $this->assertSame('', $render(new PluginSettings(['menu-slug' => 'other-settings'])));
    }

    /**
     * The result is shown on the settings page.
     */
    public function testSend(): void
    {
        $this->logIn('administrator');
        $this->saveSettings();
        $this->queue($this->sent());

        $this->submit('to@example.com');
        $this->assertSame(['to@example.com'], $this->getParameters()['to']);
        $this->assertStringContainsString('page=' . Settings::MENU_SLUG, $this->location);
        $this->assertStringContainsString('settings-updated=true', $this->location);
        $this->assertResult('success', 'Test email sent to to@example.com.');
    }

    /**
     * The API's reason is shown, escaped.
     */
    public function testFailure(): void
    {
        $this->logIn('administrator');
        $this->saveSettings();
        $this->queue($this->json(['message' => '<b>Invalid</b>'], WP_Http::FORBIDDEN));

        $this->submit('to@example.com');
        $this->assertResult('error', '&lt;b&gt;Invalid&lt;/b&gt;');
    }

    /**
     * A malformed address doesn't cause an error.
     */
    public function testMalformedAddress(): void
    {
        $this->logIn('administrator');
        $this->submit(['to@example.com']);
        $this->assertResult('error', 'Enter a valid email address.');
    }

    /**
     * A valid nonce isn't enough without the capability.
     */
    public function testCapability(): void
    {
        $this->logIn('editor');
        $this->saveSettings();

        $this->expectException(WPDieException::class);
        $this->post('to@example.com', wp_create_nonce(TestEmailForm::ACTION));
    }

    /**
     * The nonce is required.
     */
    public function testNonce(): void
    {
        $this->logIn('administrator');
        $this->saveSettings();

        $this->expectException(WPDieException::class);
        $this->post('to@example.com', 'invalid');
    }

    /**
     * Check the result that's shown on the settings page.
     */
    private function assertResult(string $type, string $message): void
    {
        $errors = get_transient(WpSettingsApi::SETTINGS_ERRORS_TRANSIENT);
        $this->assertCount(1, $errors);
        $this->assertSame($type, $errors[0]['type']);
        $this->assertSame($message, $errors[0]['message']);
    }

    /**
     * Log in as a new user.
     */
    private function logIn(string $role): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => $role]));
    }

    /**
     * Submit the form with a valid nonce, up to where the script would exit.
     */
    private function submit(mixed $email): void
    {
        try {
            $this->post($email, wp_create_nonce(TestEmailForm::ACTION));
            $this->fail('It should exit after the redirect.');
        } catch (TerminationException) {
            $this->assertNotSame('', $this->location);
        }
    }

    /**
     * Post the form.
     */
    private function post(mixed $email, string $nonce): void
    {
        $_POST = [TestEmailForm::FIELD_EMAIL => $email, '_wpnonce' => $nonce];
        $_REQUEST = $_POST;
        do_action(self::HOOK);
    }
}
