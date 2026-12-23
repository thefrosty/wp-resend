<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpResend\Mail;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\WpResend\Exceptions\ApiException;
use TheFrosty\WpResend\Mail\ClientFactory;
use TheFrosty\WpResend\Mail\Mailer;
use TheFrosty\WpResend\Mail\TestEmail;
use TheFrosty\WpResend\Mail\WpMail;
use TheFrosty\WpResend\Settings\Settings;
use WP_Error;
use WP_Http;
use function add_filter;
use function has_action;
use function remove_all_actions;
use function update_option;

/**
 * Class TestEmailTest
 * @package TheFrosty\Tests\WpResend\Mail
 */
#[CoversClass(TestEmail::class)]
#[UsesClass(ApiException::class)]
#[UsesClass(ClientFactory::class)]
#[UsesClass(Settings::class)]
#[UsesClass(Mailer::class)]
#[UsesClass(WpMail::class)]
final class TestEmailTest extends MailTestCase
{

    private const string TO = 'to@example.com';

    /**
     * It's sent through the API, with a readable site name.
     */
    public function testSend(): void
    {
        update_option('blogname', "Austin's & Co");
        $this->saveSettings();
        $this->queue($this->sent());

        $this->assertTrue(TestEmail::send(self::TO));
        $parameters = $this->getParameters();
        $this->assertSame([self::TO], $parameters['to']);
        $this->assertSame("Test email from Austin's & Co", $parameters['subject']);
    }

    /**
     * The API's reason is returned, and the listener is removed.
     */
    public function testFailure(): void
    {
        remove_all_actions('wp_mail_failed');
        $this->saveSettings();
        $this->queue($this->json(['message' => 'API key is invalid'], WP_Http::UNAUTHORIZED));

        $error = TestEmail::send(self::TO);
        $this->assertInstanceOf(WP_Error::class, $error);
        $this->assertSame('API key is invalid', $error->get_error_message());
        $this->assertFalse(has_action('wp_mail_failed'));
    }

    /**
     * Another plugin can stop wp_mail() without a reason.
     */
    public function testFailureWithoutReason(): void
    {
        $this->saveSettings();
        add_filter('pre_wp_mail', '__return_false');

        $error = TestEmail::send(self::TO);
        $this->assertInstanceOf(WP_Error::class, $error);
        $this->assertSame(TestEmail::ERROR_FAILED, $error->get_error_code());
    }

    /**
     * Nothing is sent without a valid address and complete settings.
     */
    public function testInvalid(): void
    {
        $this->assertSame(TestEmail::ERROR_INVALID_EMAIL, TestEmail::send('nobody')->get_error_code());
        $this->assertSame(TestEmail::ERROR_INCOMPLETE, TestEmail::send(self::TO)->get_error_code());
        $this->assertSame([], $this->getRequests());
    }
}
