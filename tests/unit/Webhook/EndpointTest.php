<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpResend\Webhook;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\Tests\WpResend\TestCase;
use TheFrosty\WpResend\Settings\Settings;
use TheFrosty\WpResend\Webhook\Endpoint;
use WP_Http;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use function add_action;
use function base64_encode;
use function hash_hmac;
use function json_encode;
use function remove_all_actions;
use function rest_do_request;
use function rest_get_server;
use function time;
use const HOUR_IN_SECONDS;
use const JSON_THROW_ON_ERROR;

/**
 * Class EndpointTest
 * @package TheFrosty\Tests\WpResend\Webhook
 */
#[CoversClass(Endpoint::class)]
#[UsesClass(Settings::class)]
final class EndpointTest extends TestCase
{

    private const string KEY = 'a signing key';
    private const array BOUNCE = [
        'type' => Endpoint::EVENT_BOUNCED,
        'created_at' => '2026-11-22T23:41:12.126Z',
        'data' => [
            'to' => ['old@example.com'],
            'bounce' => ['type' => 'Permanent', 'subType' => 'Suppressed'],
        ],
    ];

    /** @var array<int, array{string, array<string, mixed>}> $events */
    private array $events = [];

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        remove_all_actions('rest_api_init');
        new Endpoint()->addHooks();
        $this->saveSettings([Settings::SETTING_WEBHOOK_SECRET => 'whsec_' . base64_encode(self::KEY)]);
        $this->resetServer();
        add_action(Endpoint::ACTION_EVENT, function (string $type, array $data): void {
            $this->events[] = [$type, $data];
        }, 10, 2);
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        unset($GLOBALS['wp_rest_server']);
        parent::tearDown();
    }

    /**
     * An event is passed on once, also when Resend sends it again.
     */
    public function testReceive(): void
    {
        $this->assertSame(WP_Http::NO_CONTENT, $this->send(self::BOUNCE)->get_status());
        $this->assertSame(WP_Http::NO_CONTENT, $this->send(self::BOUNCE)->get_status());
        $this->assertSame([[Endpoint::EVENT_BOUNCED, self::BOUNCE['data']]], $this->events);

        $this->send(['type' => Endpoint::EVENT_COMPLAINED], 'msg_2');
        $this->assertCount(2, $this->events);
        $this->assertSame([Endpoint::EVENT_COMPLAINED, []], $this->events[1]);
    }

    /**
     * Something that isn't an event is ignored.
     */
    public function testNotAnEvent(): void
    {
        $this->assertSame(WP_Http::NO_CONTENT, $this->send(['type' => ['an array']])->get_status());
        $this->assertSame([], $this->events);
    }

    /**
     * Only Resend can send events: they need the right signature, over what was sent, and not long ago.
     */
    public function testSignature(): void
    {
        $body = json_encode(self::BOUNCE, JSON_THROW_ON_ERROR);
        $now = (string)time();
        $old = (string)(time() - HOUR_IN_SECONDS);
        $requests = [
            'no headers' => [$body, []],
            'wrong signature' => [$body, $this->getHeaders($now, 'something else')],
            'too old' => [$body, $this->getHeaders($old, $body)],
            'no version' => [$body, ['svix-signature' => 'v1'] + $this->getHeaders($now, $body)],
        ];

        foreach ($requests as $name => [$content, $headers]) {
            $this->assertSame(WP_Http::UNAUTHORIZED, $this->request($content, $headers)->get_status(), $name);
        }
        $this->assertSame([], $this->events);
    }

    /**
     * Without a signing secret, there's no endpoint.
     */
    public function testNoSecret(): void
    {
        $this->saveSettings();
        $this->resetServer();

        $this->assertSame(WP_Http::NOT_FOUND, $this->send(self::BOUNCE)->get_status());
        $this->assertSame([], $this->events);
    }

    /**
     * Send an event with a valid signature.
     * @param array<string, mixed> $event
     * @param string $id
     * @return WP_REST_Response
     */
    private function send(array $event, string $id = 'msg_1'): WP_REST_Response
    {
        $body = json_encode($event, JSON_THROW_ON_ERROR);

        return $this->request($body, $this->getHeaders((string)time(), $body, $id));
    }

    /**
     * Sign a body like Resend does.
     * @param string $timestamp
     * @param string $body
     * @param string $id
     * @return array<string, string>
     */
    private function getHeaders(string $timestamp, string $body, string $id = 'msg_1'): array
    {
        return [
            'svix-id' => $id,
            'svix-timestamp' => $timestamp,
            'svix-signature' => 'v1,' . base64_encode(hash_hmac('sha256', "$id.$timestamp.$body", self::KEY, true)),
        ];
    }

    /**
     * Post to the endpoint.
     * @param string $body
     * @param array<string, string> $headers
     * @return WP_REST_Response
     */
    private function request(string $body, array $headers): WP_REST_Response
    {
        $request = new WP_REST_Request(WP_REST_Server::CREATABLE, '/' . Endpoint::ROUTE_NAMESPACE . Endpoint::ROUTE);
        $request->set_headers($headers + ['content-type' => 'application/json']);
        $request->set_body($body);

        return rest_do_request($request);
    }

    /**
     * Register the routes again.
     */
    private function resetServer(): void
    {
        unset($GLOBALS['wp_rest_server']);
        rest_get_server();
    }
}
