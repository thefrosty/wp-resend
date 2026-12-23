<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpResend\Mail;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use TheFrosty\Tests\WpResend\TestCase;
use TheFrosty\WpResend\Mail\ClientFactory;
use TheFrosty\WpResend\Mail\WpMail;
use Throwable;
use WP_Error;
use WP_Http;
use function add_action;
use function array_column;
use function json_decode;
use function json_encode;
use function remove_all_actions;
use function reset_phpmailer_instance;
use const JSON_THROW_ON_ERROR;

/**
 * Class MailTestCase
 * Sends with the real SDK, through a mocked HTTP client.
 * @package TheFrosty\Tests\WpResend\Mail
 */
abstract class MailTestCase extends TestCase
{

    /** @var WP_Error[] $failed */
    protected array $failed = [];

    protected int $succeeded = 0;

    /** @var array<int, array{request: RequestInterface}> $history */
    private array $history = [];

    private MockHandler $responses;

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        reset_phpmailer_instance();
        $this->responses = new MockHandler();
        $stack = HandlerStack::create($this->responses);
        $stack->push(Middleware::history($this->history));

        remove_all_actions('phpmailer_init');
        new WpMail(new ClientFactory(new Client(['handler' => $stack])))->addHooks();
        add_action('wp_mail_failed', function (WP_Error $error): void {
            $this->failed[] = $error;
        });
        add_action('wp_mail_succeeded', function (): void {
            $this->succeeded++;
        });
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        reset_phpmailer_instance();
        parent::tearDown();
    }

    /**
     * Queue API responses, or exceptions.
     * @param Response|Throwable ...$responses
     */
    protected function queue(Response|Throwable ...$responses): void
    {
        $this->responses->append(...$responses);
    }

    /**
     * Get a JSON response.
     * @param array<string, mixed> $body
     * @param int $status
     * @return Response
     */
    protected function json(array $body, int $status = WP_Http::OK): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    /**
     * Get a "sent" response.
     * @return Response
     */
    protected function sent(): Response
    {
        return $this->json(['id' => 'f3b1c2d4']);
    }

    /**
     * Get the requests that were made.
     * @return RequestInterface[]
     */
    protected function getRequests(): array
    {
        return array_column($this->history, 'request');
    }

    /**
     * Get the parameters of the only request.
     * @return array<string, mixed>
     */
    protected function getParameters(): array
    {
        $requests = $this->getRequests();
        $this->assertCount(1, $requests);

        return json_decode((string)$requests[0]->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }
}
