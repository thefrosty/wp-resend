<?php

declare(strict_types=1);

namespace TheFrosty\WpResend\Mail;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\RequestOptions;
use Psr\Http\Client\ClientInterface;
use Resend\Client;
use Resend\Transporters\HttpTransporter;
use Resend\ValueObjects\ApiKey;
use Resend\ValueObjects\Transporter\BaseUri;
use Resend\ValueObjects\Transporter\Headers;
use SensitiveParameter;

/**
 * Class ClientFactory
 * Creates Resend API clients. `Resend::client()` has no timeout, so a slow API could hang the page that sends an email.
 * @package TheFrosty\WpResend\Mail
 */
final readonly class ClientFactory
{

    public const string BASE_URI = 'api.resend.com';
    public const int CONNECT_TIMEOUT = 5;
    public const int TIMEOUT = 15;

    /**
     * ClientFactory constructor.
     * @param ClientInterface|null $http_client The HTTP client to use, instead of Guzzle with the timeouts above.
     */
    public function __construct(private ?ClientInterface $http_client = null)
    {
    }

    /**
     * Create a client.
     * @param string $api_key
     * @return Client
     */
    public function create(#[SensitiveParameter] string $api_key): Client
    {
        $http_client = $this->http_client ?? new GuzzleClient([
            RequestOptions::CONNECT_TIMEOUT => self::CONNECT_TIMEOUT,
            RequestOptions::TIMEOUT => self::TIMEOUT,
        ]);

        return new Client(
            new HttpTransporter(
                new HttpClient($http_client),
                BaseUri::from(self::BASE_URI),
                Headers::withAuthorization(ApiKey::from($api_key))
            )
        );
    }
}
