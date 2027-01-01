<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Webhook;

use Dwnload\WpSettingsApi\Api\Options;
use Resend\Exceptions\WebhookSignatureVerificationException;
use Resend\WebhookSignature;
use TheFrosty\WpResend\Settings\Settings;
use TheFrosty\WpUtilities\Api\TransientsTrait;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use WP_Error;
use WP_Http;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use function do_action;
use function is_array;
use function is_string;
use function md5;
use function preg_match;
use function register_rest_route;
use function rest_url;
use const DAY_IN_SECONDS;

/**
 * Class Endpoint
 * Receives Resend's webhooks, which say what happened to an email after it was sent: delivered, bounced, marked as spam
 * and so on. Passes each one on with an action, once its signature is checked.
 * @link https://resend.com/docs/webhooks/introduction
 * @package TheFrosty\WpResend\Webhook
 */
final class Endpoint extends AbstractHookProvider
{

    use TransientsTrait;

    public const string ACTION_EVENT = 'wp_resend_event';
    public const string EVENT_BOUNCED = 'email.bounced';
    public const string EVENT_COMPLAINED = 'email.complained';
    public const string ROUTE = '/webhook';
    public const string ROUTE_NAMESPACE = 'wp-resend/v1';

    private const string HEADER_ID = 'svix-id';
    private const string HEADER_SIGNATURE = 'svix-signature';
    private const array HEADERS = [self::HEADER_ID, self::HEADER_SIGNATURE, 'svix-timestamp'];

    /** One or more signatures, separated by spaces: "v1,…". */
    private const string SIGNATURES_PATTERN = '/^[^ ,]+,[^ ,]+( [^ ,]+,[^ ,]+)*$/';

    private const string TRANSIENT_PREFIX = 'wp_resend_event_';

    /**
     * Get the address to add in Resend.
     * @return string
     */
    public static function getUrl(): string
    {
        return rest_url(self::ROUTE_NAMESPACE . self::ROUTE);
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('rest_api_init', [$this, 'registerRoute']);
    }

    /**
     * Register the route. It isn't there without a signing secret.
     */
    protected function registerRoute(): void
    {
        if (self::getSecret() === '') {
            return;
        }

        register_rest_route(self::ROUTE_NAMESPACE, self::ROUTE, [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => fn(WP_REST_Request $request): WP_REST_Response => $this->receive($request),
            'permission_callback' => fn(WP_REST_Request $request): bool|WP_Error => $this->verify($request),
        ]);
    }

    /**
     * Get the webhook's signing secret.
     * @return string
     */
    private static function getSecret(): string
    {
        return (string)Options::getSecret(Settings::SETTING_WEBHOOK_SECRET, Settings::SECTION);
    }

    /**
     * Whether the request comes from Resend, and is recent.
     * @param WP_REST_Request $request
     * @return bool|WP_Error
     */
    private function verify(WP_REST_Request $request): bool|WP_Error
    {
        $headers = [];
        foreach (self::HEADERS as $name) {
            $headers[$name] = (string)$request->get_header($name);
        }

        $error = 'Invalid signature';
        // The SDK expects each signature to have a version, and fails on one that doesn't.
        if (preg_match(self::SIGNATURES_PATTERN, $headers[self::HEADER_SIGNATURE]) === 1) {
            try {
                return WebhookSignature::verify($request->get_body(), $headers, self::getSecret());
            } catch (WebhookSignatureVerificationException $exception) {
                $error = $exception->getMessage();
            }
        }

        return new WP_Error('wp_resend_invalid_signature', $error, ['status' => WP_Http::UNAUTHORIZED]);
    }

    /**
     * Pass an event on. Resend can send the same one more than once.
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    private function receive(WP_REST_Request $request): WP_REST_Response
    {
        $event = $request->get_json_params();
        $type = is_array($event) ? $event['type'] ?? null : null;
        $transient = self::TRANSIENT_PREFIX . md5((string)$request->get_header(self::HEADER_ID));
        if (is_string($type) && $this->getTransient($transient) === false) {
            $this->setTransient($transient, $type, DAY_IN_SECONDS);

            /**
             * Fires for each of Resend's events, once.
             * @link https://resend.com/docs/webhooks/event-types
             * @param string $type The event, such as EVENT_BOUNCED.
             * @param array<string, mixed> $data What it's about. "to" has the recipients.
             */
            do_action(self::ACTION_EVENT, $type, is_array($event['data'] ?? null) ? $event['data'] : []);
        }

        return new WP_REST_Response(null, WP_Http::NO_CONTENT);
    }
}
