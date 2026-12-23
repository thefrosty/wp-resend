<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpResend\Mail;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Http\Message\ResponseInterface;
use TheFrosty\WpResend\Exceptions\ApiException;
use TheFrosty\WpResend\Exceptions\MissingIdException;
use TheFrosty\WpResend\Mail\ClientFactory;
use TheFrosty\WpResend\Mail\HttpClient;
use TheFrosty\WpResend\Mail\Mailer;
use TheFrosty\WpResend\Mail\WpMail;
use TheFrosty\WpResend\Settings\Settings;
use Throwable;
use WP_Http;
use function add_action;
use function add_filter;
use function base64_encode;
use function file_put_contents;
use function str_repeat;
use function tests_retrieve_phpmailer_instance;
use function unlink;
use function wp_mail;
use function wp_tempnam;

/**
 * Class WpMailTest
 * @package TheFrosty\Tests\WpResend\Mail
 */
#[CoversClass(ApiException::class)]
#[CoversClass(ClientFactory::class)]
#[CoversClass(HttpClient::class)]
#[CoversClass(Mailer::class)]
#[CoversClass(MissingIdException::class)]
#[CoversClass(WpMail::class)]
#[UsesClass(Settings::class)]
final class WpMailTest extends MailTestCase
{

    private const string TO = 'to@example.com';

    /**
     * Ways the API can fail, and the reason and code wp_mail_failed should give.
     * @return array<string, array{0: Response|Throwable, 1: string, 2: int}>
     */
    public static function failureProvider(): array
    {
        $json = ['Content-Type' => 'application/json'];

        return [
            'rejected' => [
                new Response(
                    WP_Http::FORBIDDEN,
                    $json,
                    '{"statusCode":403,"name":"validation_error","message":"The domain is not verified."}'
                ),
                'The domain is not verified.',
                WP_Http::FORBIDDEN,
            ],
            'rejected with a malformed code' => [
                new Response(WP_Http::BAD_REQUEST, $json, '{"code":"invalid","message":"Invalid email."}'),
                'Invalid email.',
                0,
            ],
            'timeout' => [
                new ConnectException('Operation timed out', new Request('POST', 'https://api.resend.com/emails')),
                'Operation timed out',
                0,
            ],
            'not JSON' => [
                new Response(WP_Http::BAD_GATEWAY, ['Content-Type' => 'text/html'], '<h1>Bad Gateway</h1>'),
                'Bad Gateway',
                0,
            ],
            'no ID' => [new Response(WP_Http::OK, $json, '{}'), 'Resend did not return an email ID.', 0],
        ];
    }

    /**
     * Until the settings are complete, WordPress sends as usual.
     */
    public function testIncompleteSettingsUseWordPress(): void
    {
        $this->saveSettings([Settings::SETTING_API_KEY => '']);

        $this->assertTrue(wp_mail(self::TO, 'Subject', 'Message'));
        $this->assertSame([], $this->getRequests());
        $this->assertSame('Subject', tests_retrieve_phpmailer_instance()->get_sent()->subject);
    }

    /**
     * A plain text email is sent as text, not HTML.
     */
    public function testPlainText(): void
    {
        $this->saveSettings();
        $this->queue($this->sent());

        $this->assertTrue(wp_mail(self::TO, 'Subject', "Reset: <https://example.org/?a=1&b=2>\nBye"));
        $this->assertSame(
            [
                'from' => 'Example Site <site@example.org>',
                'to' => [self::TO],
                'subject' => 'Subject',
                'text' => "Reset: <https://example.org/?a=1&b=2>\nBye",
            ],
            $this->getParameters()
        );
        $this->assertSame(1, $this->succeeded);
        $this->assertSame([], $this->failed);

        $request = $this->getRequests()[0];
        $this->assertSame('https://api.resend.com/emails', (string)$request->getUri());
        $this->assertSame('Bearer re_test_key', $request->getHeaderLine('Authorization'));
    }

    /**
     * An HTML email, with and without a text version from another plugin.
     */
    public function testHtml(): void
    {
        $this->saveSettings();
        $this->queue($this->sent());
        add_action('phpmailer_init', static function (PHPMailer $phpmailer): void {
            $phpmailer->AltBody = 'Hello';
        });

        $this->assertTrue(wp_mail(self::TO, 'Subject', '<p>Hello</p>', 'Content-Type: text/html; charset=UTF-8'));
        $parameters = $this->getParameters();
        $this->assertSame('<p>Hello</p>', $parameters['html']);
        $this->assertSame('Hello', $parameters['text']);
    }

    /**
     * Without a text version, it's left to Resend.
     */
    public function testHtmlOnly(): void
    {
        $this->saveSettings();
        $this->queue($this->sent());

        $this->assertTrue(wp_mail(self::TO, 'Subject', '<p>Hello</p>', 'Content-Type: text/html'));
        $parameters = $this->getParameters();
        $this->assertSame('<p>Hello</p>', $parameters['html']);
        $this->assertArrayNotHasKey('text', $parameters);
    }

    /**
     * Each response is passed on, accepted or not, and reading its body doesn't stop the email.
     */
    public function testResponseAction(): void
    {
        $this->saveSettings();
        $this->queue(
            $this->sent()->withHeader('x-resend-daily-quota', '7'),
            $this->json(['message' => 'Too many emails.'], WP_Http::TOO_MANY_REQUESTS)
        );
        $responses = [];
        add_action(HttpClient::ACTION_RESPONSE, static function (ResponseInterface $response) use (&$responses): void {
            $responses[] = [
                $response->getStatusCode(),
                $response->getHeaderLine('x-resend-daily-quota'),
                $response->getBody()->getContents(),
            ];
        });

        $this->assertTrue(wp_mail(self::TO, 'Subject', 'Message'));
        $this->assertFalse(wp_mail(self::TO, 'Subject', 'Message'));
        $this->assertSame(
            [
                [WP_Http::OK, '7', '{"id":"f3b1c2d4"}'],
                [WP_Http::TOO_MANY_REQUESTS, '', '{"message":"Too many emails."}'],
            ],
            $responses
        );
        $this->assertSame('Too many emails.', $this->failed[0]->get_error_message());
    }

    /**
     * Recipients and custom headers are sent; "From" and the encoding headers aren't.
     */
    public function testHeaders(): void
    {
        $this->saveSettings();
        $this->queue($this->sent());

        $sent = wp_mail([self::TO, 'two@example.com'], 'Subject', 'Message', [
            'From: Visitor <visitor@example.net>',
            'Cc: Copy <cc@example.com>, cc2@example.com',
            'Bcc: bcc@example.com',
            'Reply-To: Visitor <visitor@example.net>',
            'Content-Transfer-Encoding: 8bit',
            'List-Unsubscribe: <https://example.org/unsubscribe>',
        ]);

        $this->assertTrue($sent);
        $parameters = $this->getParameters();
        $this->assertSame('Example Site <site@example.org>', $parameters['from']);
        $this->assertSame([self::TO, 'two@example.com'], $parameters['to']);
        $this->assertSame(['cc@example.com', 'cc2@example.com'], $parameters['cc']);
        $this->assertSame(['bcc@example.com'], $parameters['bcc']);
        $this->assertSame(['visitor@example.net'], $parameters['reply_to']);
        $this->assertSame(['List-Unsubscribe' => '<https://example.org/unsubscribe>'], $parameters['headers']);
    }

    /**
     * WordPress' filters change the sender.
     */
    public function testSenderFilters(): void
    {
        $this->saveSettings([Settings::SETTING_FROM_NAME => '']);
        $this->queue($this->sent(), $this->sent());

        wp_mail(self::TO, 'Subject', 'Message');
        $this->assertSame('site@example.org', $this->getParameters()['from']);

        add_filter('wp_mail_from', static fn(): string => 'shop@example.org');
        add_filter('wp_mail_from_name', static fn(): string => 'Shop');
        wp_mail(self::TO, 'Subject', 'Message');
        $this->assertStringContainsString(
            '"from":"Shop <shop@example.org>"',
            (string)$this->getRequests()[1]->getBody()
        );
    }

    /**
     * Files, files with another name, and attachments that are made in memory.
     */
    public function testAttachments(): void
    {
        $this->saveSettings();
        $this->queue($this->sent());
        $file = wp_tempnam('invoice.txt');
        // Long enough for PHPMailer to split it over several lines.
        $contents = str_repeat('From a file', 50);
        file_put_contents($file, $contents);
        add_action('phpmailer_init', static function (PHPMailer $phpmailer): void {
            $phpmailer->addStringAttachment('From memory', 'memory.csv');
            $phpmailer->addStringEmbeddedImage('Image', 'logo-id', 'logo.png');
        });

        $this->assertTrue(wp_mail(self::TO, 'Subject', 'Message', '', ['Invoice.txt' => $file]));
        unlink($file);
        // The file's path ends in ".tmp", so its type is left to Resend.
        $this->assertSame(
            [
                [
                    'content' => base64_encode($contents),
                    'filename' => 'Invoice.txt',
                ],
                [
                    'content' => base64_encode('From memory'),
                    'filename' => 'memory.csv',
                    'content_type' => 'text/csv',
                ],
                [
                    'content' => base64_encode('Image'),
                    'filename' => 'logo.png',
                    'content_type' => 'image/png',
                    'content_id' => 'logo-id',
                ],
            ],
            $this->getParameters()['attachments']
        );
    }

    /**
     * A failure is reported as one, with the reason.
     */
    #[DataProvider('failureProvider')]
    public function testFailure(Response|Throwable $response, string $reason, int $code): void
    {
        $this->saveSettings();
        $this->queue($response);

        $this->assertFalse(wp_mail(self::TO, 'Subject', 'Message'));
        $this->assertSame(0, $this->succeeded);
        $this->assertCount(1, $this->failed);
        $this->assertStringContainsString($reason, $this->failed[0]->get_error_message());
        $this->assertSame($code, $this->failed[0]->get_error_data()['phpmailer_exception_code']);
    }

    /**
     * A file can disappear between wp_mail() adding it and sending. Nothing is sent without it.
     */
    public function testUnreadableAttachment(): void
    {
        $this->saveSettings();
        $file = wp_tempnam('invoice.txt');
        add_action('phpmailer_init', static function () use ($file): void {
            unlink($file);
        });

        $this->assertFalse(wp_mail(self::TO, 'Subject', 'Message', '', $file));
        $this->assertSame([], $this->getRequests());
        $this->assertStringContainsString($file, $this->failed[0]->get_error_message());
    }

    /**
     * WordPress reuses its mailer, so nothing from one email can reach the next.
     */
    public function testEmailsDoNotLeakIntoEachOther(): void
    {
        $this->saveSettings();
        $this->queue($this->sent(), $this->sent());

        wp_mail(self::TO, 'First', '<p>1</p>', ['Content-Type: text/html', 'Cc: cc@example.com', 'X-Test: 1']);
        wp_mail('other@example.com', 'Second', '2');

        $this->assertSame(
            '{"from":"Example Site <site@example.org>","to":["other@example.com"],"subject":"Second","text":"2"}',
            (string)$this->getRequests()[1]->getBody()
        );
    }

    /**
     * The default client has timeouts. The SDK's own has none.
     */
    public function testDefaultClient(): void
    {
        $this->assertGreaterThan(0, ClientFactory::TIMEOUT);
        $this->assertNotNull(new ClientFactory()->create(self::API_KEY)->emails);
    }
}
