<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Mail;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use function do_action;

/**
 * Class HttpClient
 * Passes on each of Resend's responses. The SDK only returns their body, but their headers have the account's quota
 * use.
 * @package TheFrosty\WpResend\Mail
 */
final readonly class HttpClient implements ClientInterface
{

    public const string ACTION_RESPONSE = 'wp_resend_response';

    /**
     * HttpClient constructor.
     * @param ClientInterface $client The client that makes the requests.
     */
    public function __construct(private ClientInterface $client)
    {
    }

    /**
     * Send a request.
     * @param RequestInterface $request
     * @return ResponseInterface
     * @throws \Psr\Http\Client\ClientExceptionInterface When there's no response.
     */
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $response = $this->client->sendRequest($request);

        /**
         * Fires after Resend answers, whether it accepted the email or not.
         * @link https://resend.com/docs/api-reference/rate-limit
         * @param ResponseInterface $response
         */
        do_action(self::ACTION_RESPONSE, $response);

        // The SDK reads the body from where it is, so go back to the start in case a callback read it.
        if ($response->getBody()->isSeekable()) {
            $response->getBody()->rewind();
        }

        return $response;
    }
}
